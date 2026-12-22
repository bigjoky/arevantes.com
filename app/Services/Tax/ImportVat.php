<?php

namespace App\Services\Tax;

use App\Models\Expense;
use App\Models\FiscalYear;
use App\Models\ImportVatReview;
use App\Models\TaxReturn;
use App\Models\User;
use App\Services\Accounting\AccountingPeriodManager;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Deductible VAT on imports liquidated by customs (art. 97.Uno.3.º and 99 LIVA). Record layouts DR303e24, DR303e24v200,
 * DR303e25 and DR303e26v101 caption boxes 32-33 "Importaciones de bienes corrientes" and 34-35 "Importaciones de bienes
 * de inversión". Base and quota are copied from the customs declaration (DUA) and never recalculated; the deduction
 * period and the deductible amount are the reviewer's explicit decision. Import VAT deferred to the 303 (box 77) is
 * out of scope: it depends on a census option that is not modelled.
 */
final class ImportVat
{
    /** Spanish import MRN: two-digit year, ES, fourteen alphanumerics (the last one a check character). */
    private const MRN = '/^(\d{2})ES[A-Z0-9]{14}$/D';

    /** Deduction boxes for current and investment imports. */
    public static function boxes(bool $investment): array
    {
        return $investment ? ['34', '35'] : ['32', '33'];
    }

    /** Reasons why the expense cannot carry an import VAT review; empty when the evidence allows one. */
    public function issues(Expense $expense): array
    {
        $issues = [];
        if ($expense->type !== 'invoice' || ! filled($expense->document_number) || ! filled($expense->issuer_legal_name)) {
            $issues[] = 'A complete supplier invoice identity is required for fiscal classification.';
        }
        if ($expense->tax_regime !== 'import') {
            $issues[] = 'Only expenses under the import regime carry import VAT.';
        }
        // Import VAT is liquidated by customs, never charged on the supplier invoice.
        if ((float) $expense->tax_amount !== 0.0) {
            $issues[] = 'An import expense must show no VAT charged by the supplier; import VAT comes from the customs declaration.';
        }

        return $issues;
    }

    public function evidence(Expense $expense): array
    {
        return ['version' => 'import-vat-v1', 'document' => $expense->only(['type', 'document_number', 'invoice_series',
            'issuer_legal_name', 'issuer_tax_id', 'issuer_country', 'expense_date', 'operation_date', 'currency_code', 'tax_regime',
            'subtotal', 'tax_amount', 'amount'])];
    }

    public function fingerprint(Expense $expense): string
    {
        return hash('sha256', json_encode($this->evidence($expense), JSON_THROW_ON_ERROR));
    }

    /** Optimistic token: the evidence and the latest review the reviewer saw. */
    public function revision(Expense $expense): string
    {
        return hash('sha256', $this->fingerprint($expense).':'.(ImportVatReview::where('expense_id', $expense->id)->max('id') ?? 0));
    }

    /** The latest review, only while the expense evidence is unchanged and still eligible. */
    public function current(Expense $expense): ?ImportVatReview
    {
        $review = ImportVatReview::where('expense_id', $expense->id)->orderByDesc('id')->first();

        return $review && $this->issues($expense) === [] && hash_equals($review->evidence_fingerprint, $this->fingerprint($expense))
            ? $review : null;
    }

    public function review(Expense $expense, array $data, User $user): ImportVatReview
    {
        abort_unless($user->hasRole('admin') && $user->can('manage-tax'), 403);

        return DB::transaction(function () use ($expense, $data, $user) {
            $expense = Expense::lockForUpdate()->findOrFail($expense->id);
            if (! hash_equals($this->revision($expense), (string) ($data['revision'] ?? ''))) {
                $this->fail('revision', 'The fiscal evidence or classification has changed. Reload before reviewing.');
            }
            if ($this->issues($expense) !== []) {
                $this->fail('customs_reference', $this->issues($expense)[0]);
            }
            $reference = strtoupper(preg_replace('/\s+/', '', (string) ($data['customs_reference'] ?? '')));
            if (! preg_match(self::MRN, $reference, $match)) {
                $this->fail('customs_reference', 'Enter the 18-character MRN of the Spanish customs declaration.');
            }
            $customsDate = $this->date($data['customs_date'] ?? null);
            if ($customsDate->format('y') !== $match[1]) {
                $this->fail('customs_date', 'The customs date must belong to the year stated in the MRN.');
            }
            foreach (['reason', 'source_reference'] as $field) {
                if (! filled($data[$field] ?? null)) {
                    $this->fail($field, 'This field is required to review import VAT.');
                }
            }
            if (! ($data['customs_document_confirmed'] ?? false)) {
                $this->fail('customs_document_confirmed', 'Confirm that the customs declaration has been checked.');
            }
            $base = $this->amount($data['taxable_base'] ?? null, 'taxable_base');
            $vat = $this->amount($data['import_vat'] ?? null, 'import_vat');
            if (! $base->isPositive() || ! $vat->isPositive()) {
                $this->fail('import_vat', 'The customs declaration must show a positive base and import VAT.');
            }
            $deductible = $this->amount($data['deductible_vat'] ?? null, 'deductible_vat');
            if ($deductible->isGreaterThan($vat)) {
                $this->fail('deductible_vat', 'The deductible VAT must be between zero and the import VAT.');
            }
            [$deductionYear, $deductionQuarter] = [(int) ($data['deduction_year'] ?? 0), (int) ($data['deduction_quarter'] ?? 0)];
            $periods = app(FiscalDeductionPeriod::class);
            $design = Model303Design::for($deductionYear, $deductionQuarter);
            if (! $design || ! $periods->supports($deductionYear, $deductionQuarter)
                || $deductionYear * 4 + $deductionQuarter < $customsDate->year * 4 + $customsDate->quarter) {
                $this->fail('deduction_quarter', 'The deduction period cannot precede the customs declaration.');
            }

            // One customs declaration is deducted once, whichever expense carries it; serialized per MRN.
            if (DB::getDriverName() === 'pgsql') {
                DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['import-vat:'.$reference]);
            }
            $others = Expense::whereKeyNot($expense->id)
                ->whereIn('id', ImportVatReview::where('customs_reference', $reference)->select('expense_id'))->get();
            if ($others->contains(fn ($other) => $this->current($other)?->customs_reference === $reference)) {
                $this->fail('customs_reference', 'This customs declaration is already reviewed on another expense.');
            }

            // Every affected fiscal year is locked at once in ascending order, as the other fiscal writers do.
            $date = $expense->expense_date->toDateString();
            $previous = ImportVatReview::where('expense_id', $expense->id)->orderByDesc('id')->first();
            $affected = array_values(array_filter([
                ['registered_on' => null, 'deduction_year' => $deductionYear, 'deduction_quarter' => $deductionQuarter],
                $previous ? ['registered_on' => null, 'deduction_year' => $previous->deduction_year, 'deduction_quarter' => $previous->deduction_quarter] : null,
            ]));
            $starts = [$date, $customsDate->toDateString(), ...array_map(fn ($period) => sprintf('%04d-%02d-01', $period['deduction_year'], $period['deduction_quarter'] * 3 - 2), $affected)];
            $ends = [$date, $customsDate->toDateString(), ...array_map(fn ($period) => date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $period['deduction_year'], $period['deduction_quarter'] * 3))), $affected)];
            $years = FiscalYear::whereDate('starts_on', '<=', max($ends))->whereDate('ends_on', '>=', min($starts))
                ->orderBy('starts_on')->lockForUpdate()->get();
            $open = fn (string $day) => $years->contains(fn ($year) => $year->status === 'open'
                && $year->starts_on->toDateString() <= $day && $year->ends_on->toDateString() >= $day);
            if (! $open($date)) {
                $this->fail('deduction_quarter', 'The expense date must belong to an open fiscal year.');
            }
            app(AccountingPeriodManager::class)->assertOpen($date);
            if (! $open($starts[2]) || ! $open($ends[2])) {
                $this->fail('deduction_quarter', 'The deduction period must belong to an open fiscal year.');
            }
            foreach ($affected as $period) {
                if ($periods->protectionIssues($period) !== []) {
                    $this->fail('deduction_quarter', 'The previous or selected deduction period is protected.');
                }
            }
            if (TaxReturn::where('tax_type', 'vat')->whereIn('status', ['prepared', 'filed'])
                ->whereDate('period_from', '<=', $date)->whereDate('period_to', '>=', $date)->exists()) {
                $this->fail('deduction_quarter', 'A prepared or filed tax return protects this expense.');
            }

            return ImportVatReview::create(['expense_id' => $expense->id, 'customs_reference' => $reference,
                'customs_date' => $customsDate->toDateString(), 'investment' => (bool) ($data['investment'] ?? false),
                'taxable_base' => (string) $base->toScale(2), 'import_vat' => (string) $vat->toScale(2),
                'deductible_vat' => (string) $deductible->toScale(2),
                'deduction_year' => $deductionYear, 'deduction_quarter' => $deductionQuarter, 'customs_document_confirmed' => true,
                'evidence_fingerprint' => $this->fingerprint($expense), 'evidence_snapshot' => $this->evidence($expense),
                'design_version' => $design['version'], 'created_by' => $user->id, 'author_name' => $user->name,
                'source_reference' => $data['source_reference'], 'reason' => $data['reason']]);
        });
    }

    /** 303 candidate rows for the current reviews deducted in the quarter. */
    public function forQuarter(int $year, int $quarter): array
    {
        $expenses = Expense::whereIn('id', ImportVatReview::where(['deduction_year' => $year, 'deduction_quarter' => $quarter])
            ->select('expense_id'))->get();
        $rows = [];
        foreach ($expenses as $expense) {
            $review = $this->current($expense);
            if (! $review || $review->deduction_year !== $year || $review->deduction_quarter !== $quarter) {
                continue;
            }
            $rows[] = ['source_type' => 'expense', 'source_id' => $expense->id, 'number' => $expense->document_number,
                'party' => $expense->issuer_legal_name, 'customs_reference' => $review->customs_reference,
                'customs_date' => $review->customs_date->toDateString(), 'investment' => $review->investment,
                'base' => (float) $review->taxable_base, 'vat' => (float) $review->import_vat,
                'deductible_vat' => (float) $review->deductible_vat, 'review_id' => $review->id];
        }

        return $rows;
    }

    /** IDs of expenses whose import VAT is currently reviewed, whatever the period. */
    public function reviewedExpenseIds(array $expenseIds): array
    {
        return Expense::whereIn('id', $expenseIds)->get()->filter(fn ($expense) => $this->current($expense) !== null)->modelKeys();
    }

    private function date(mixed $value): CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) {
            $this->fail('customs_date', 'Enter the customs declaration date.');
        }
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);
        if (! $date || $date->format('Y-m-d') !== $value || $date->gt(today())) {
            $this->fail('customs_date', 'Enter the customs declaration date.');
        }

        return $date;
    }

    private function amount(mixed $value, string $field): BigDecimal
    {
        if ((! is_string($value) && ! is_int($value) && ! is_float($value)) || ! preg_match('/^\d{1,12}(\.\d{1,2})?$/D', (string) $value)) {
            $this->fail($field, 'Enter an amount with at most two decimals.');
        }

        return BigDecimal::of((string) $value);
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => __($message)]);
    }
}
