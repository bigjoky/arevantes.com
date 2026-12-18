<?php

namespace App\Services\Finance;

use App\Models\CompanyProfile;
use App\Models\Expense;
use App\Models\FiscalYear;
use App\Models\TaxReturn;
use App\Services\Accounting\AccountingPeriodManager;
use App\Services\Accounting\ExpenseRegistration;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Single intake for received supplier invoices, current or past.
 *
 * Four dates with distinct meaning:
 *  - issue date (expedición): the supplier document date;
 *  - operation date (devengo): may precede or follow the issue date;
 *  - accounting date: journal entry date (PGC accrual; LIS art. 11.3 when later);
 *  - registration date: entry in the received-invoice book, equal to the declared
 *    receipt (LIVA art. 97/99, RIVA art. 64/69). The VAT deduction period is
 *    confirmed afterwards in the fiscal review, never before registration.
 *
 * Writers stay where the money lives: expenses by default, purchase documents
 * when the invoice is linked to a purchase order.
 */
final class ReceivedInvoiceIntake
{
    public const SOURCES = ['form', 'csv', 'legacy_expense', 'purchase_order', 'purchase_inbox', 'expense_claim'];

    public function __construct(private AccountingPeriodManager $periods) {}

    /**
     * Normalises and validates the four dates.
     *
     * Explicit mode (unified form, CSV v2): operation defaults to issue,
     * accounting is required and registration defaults to accounting.
     * Legacy mode (callers without the new fields): posting keeps using the
     * issue date and no registration date is invented.
     *
     * @return array{operation_date: ?string, accounting_date: string, registered_on: ?string, warnings: list<string>}
     */
    public function dates(array $input, bool $explicit): array
    {
        $issue = $this->date($input['issue_date'] ?? null, 'issue_date');
        if (! $issue) {
            $this->fail('issue_date', __('The invoice date is required.'));
        }
        $operation = $this->date($input['operation_date'] ?? null, 'operation_date') ?? ($explicit ? $issue : null);
        $accounting = $this->date($input['accounting_date'] ?? null, 'accounting_date');
        if ($explicit && ! $accounting) {
            $this->fail('accounting_date', __('The accounting date is required.'));
        }
        $accounting ??= $issue;
        $registered = $this->date($input['registered_on'] ?? null, 'registered_on') ?? ($explicit ? $accounting : null);

        if ($explicit && $issue->isAfter(today())) {
            $this->fail('issue_date', __('The invoice date cannot be in the future.'));
        }
        if ($accounting->lt($issue)) {
            $this->fail('accounting_date', __('The accounting date cannot precede the invoice date.'));
        }
        if ($registered && $registered->lt($issue)) {
            $this->fail('registered_on', __('The registration date cannot precede the invoice date.'));
        }
        if ($registered && $registered->isAfter(today())) {
            $this->fail('registered_on', __('The registration date cannot be in the future.'));
        }

        $warnings = [];
        if ($operation && $operation->gt($issue)) {
            $warnings[] = __('The operation date is later than the invoice date. Check that the invoice documents an advance payment.');
        }
        if ($accounting->year !== $issue->year) {
            $warnings[] = __('The invoice is posted in a fiscal year different from its issue year. Corporate tax: LIS art. 11.3 applies to expenses recorded in a later year.');
        }

        return [
            'operation_date' => $operation?->toDateString(),
            'accounting_date' => $accounting->toDateString(),
            'registered_on' => $registered?->toDateString(),
            'warnings' => $warnings,
        ];
    }

    /**
     * Guards every write. Call inside the registering transaction, after the
     * identity lock: fiscal years are locked in chronological order, then
     * monthly closures and prepared/filed VAT returns are checked.
     */
    public function assertWritable(string $issueDate, string $accountingDate, ?string $registeredOn, bool $confirmOtherYear): void
    {
        if (substr($accountingDate, 0, 4) !== substr($issueDate, 0, 4) && ! $confirmOtherYear) {
            $this->fail('confirm_other_year', __('The accounting date belongs to another fiscal year. Confirm it explicitly before continuing.'));
        }
        $dates = array_values(array_unique(array_filter([$accountingDate, $registeredOn])));
        sort($dates);
        $years = FiscalYear::where(function ($query) use ($dates) {
            foreach ($dates as $date) {
                $query->orWhere(fn ($q) => $q->whereDate('starts_on', '<=', $date)->whereDate('ends_on', '>=', $date));
            }
        })->orderBy('starts_on')->lockForUpdate()->get();
        foreach ($dates as $date) {
            $year = $years->first(fn (FiscalYear $year) => $year->starts_on->toDateString() <= $date && $year->ends_on->toDateString() >= $date);
            if (! $year || $year->status !== 'open') {
                $this->fail($date === $accountingDate ? 'accounting_date' : 'registered_on', __('The fiscal year for :date is not open.', ['date' => $date]));
            }
            $this->periods->assertOpen($date);
        }
        // The VAT book reads the registration date, or the issue date for
        // invoices without one; the 472 balance reads the accounting date.
        // The year lock serialises with settlement posting; do not lock returns.
        foreach (array_unique([$registeredOn ?? $issueDate, $accountingDate]) as $date) {
            if (TaxReturn::where('tax_type', 'vat')->whereIn('status', ['prepared', 'filed'])
                ->whereDate('period_from', '<=', $date)->whereDate('period_to', '>=', $date)->exists()) {
                $this->fail('accounting_date', __('A prepared or filed VAT return covers :date. Choose a later registration or accounting date.', ['date' => $date]));
            }
        }
    }

    /** Global identity: receiver + country + tax id + kind + number, regardless of year. */
    public function assertIdentityAvailable(?string $country, ?string $taxId, string $kind, ?string $number, ?int $receiver = null): void
    {
        if (! filled($taxId) || ! filled($number)) {
            return;
        }
        $country = strtoupper(trim($country ?? ''));
        $country = in_array($country, ['', 'SPAIN', 'ESPAÑA'], true) ? 'ES' : $country;
        $taxKey = strtoupper(str_replace([' ', '-', '.'], '', trim($taxId)));
        app(ReceivedInvoiceIdentity::class)->lockInput($country, $taxKey, $kind, $number, $receiver);
        $exists = DB::table('received_invoice_candidates')->where('receiver_company_id', $receiver ?? CompanyProfile::min('id'))
            ->where('issuer_country', $country)->where('issuer_tax_id', $taxKey)->where('document_kind', $kind)
            ->where('external_number', trim($number))->exists();
        if ($exists) {
            $this->fail('document_number', __('This supplier invoice is already registered in purchases or expenses.'));
        }
    }

    /**
     * Registers an already validated expense-side invoice through the ordinary
     * accounting workflow.
     *
     * @param  array<int, array<string, mixed>>  $taxLines
     * @param  array<int, array<string, mixed>>  $storedFiles
     */
    public function registerExpense(array $data, array $taxLines, array $storedFiles, int $userId, string $source, bool $explicit, bool $confirmOtherYear = false): Expense
    {
        if (! in_array($source, self::SOURCES, true)) {
            throw new \InvalidArgumentException('Unknown intake source.');
        }

        return DB::transaction(function () use ($data, $taxLines, $storedFiles, $userId, $source, $explicit, $confirmOtherYear) {
            $dates = $this->dates(['issue_date' => $data['expense_date'], ...$data], $explicit);
            if (in_array($data['type'] ?? null, ['invoice', 'simplified_invoice'], true)) {
                $this->assertIdentityAvailable($data['issuer_country'] ?? 'ES', $data['issuer_tax_id'] ?? null, 'invoice', $data['document_number'] ?? null);
            }
            $this->assertWritable(CarbonImmutable::parse($data['expense_date'])->toDateString(), $dates['accounting_date'], $dates['registered_on'], $confirmOtherYear);
            unset($data['confirm_other_year']);
            $data = [...$data, 'operation_date' => $dates['operation_date'], 'accounting_date' => $explicit ? $dates['accounting_date'] : null,
                'registered_on' => $dates['registered_on'], 'document_reference' => filled($data['document_reference'] ?? null) ? trim($data['document_reference']) : null,
                'intake_source' => $source];

            return app(ExpenseRegistration::class)->register($data, $taxLines, $storedFiles, $userId, $dates['accounting_date']);
        });
    }

    private function date(mixed $value, string $field): ?CarbonImmutable
    {
        if (! filled($value)) {
            return null;
        }
        try {
            return CarbonImmutable::parse((string) $value)->startOfDay();
        } catch (\Throwable) {
            $this->fail($field, __('The date is not valid.'));
        }
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
