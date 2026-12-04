<?php

namespace App\Services\Tax;

use App\Models\Expense;
use App\Models\FiscalYear;
use App\Models\SelfAssessedVatReview;
use App\Models\TaxReturn;
use App\Models\User;
use App\Services\Accounting\AccountingPeriodManager;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * VAT the company self-assesses on intra-EU acquisitions (303 boxes 10-11) and on other reverse-charge operations
 * (art. 84.Uno.2.º and 4.º LIVA, boxes 12-13), and its deduction. Record layouts DR303e24, DR303e24v200, DR303e25 and
 * DR303e26v101 caption the deductions: "operaciones interiores" 28-31, "importaciones" 32-35 and "adquisiciones
 * intracomunitarias de bienes y servicios corrientes" 36-37 / "de bienes de inversión" 38-39. Reverse charge other
 * than intra-EU acquisitions is neither an import nor an intra-EU acquisition, so it is deducted in 28-31
 * (criterion confirmed by the user on 04/12/2026).
 * Rate, accrual period and deductible amount are always the reviewer's explicit decision; nothing is inferred.
 */
final class SelfAssessedVat
{
    public const KINDS = ['intra_eu_goods', 'intra_eu_services', 'reverse_charge_domestic', 'reverse_charge_foreign_services'];

    /** EU member states (ISO 3166-1) and their VAT prefixes; Spain is the company's own territory. */
    public const EU_VAT_PREFIXES = ['AT' => 'AT', 'BE' => 'BE', 'BG' => 'BG', 'CY' => 'CY', 'CZ' => 'CZ', 'DE' => 'DE', 'DK' => 'DK',
        'EE' => 'EE', 'ES' => 'ES', 'FI' => 'FI', 'FR' => 'FR', 'GR' => 'EL', 'HR' => 'HR', 'HU' => 'HU', 'IE' => 'IE', 'IT' => 'IT',
        'LT' => 'LT', 'LU' => 'LU', 'LV' => 'LV', 'MT' => 'MT', 'NL' => 'NL', 'PL' => 'PL', 'PT' => 'PT', 'RO' => 'RO', 'SE' => 'SE',
        'SI' => 'SI', 'SK' => 'SK'];

    private const REGIME = ['intra_eu_goods' => 'intra_community', 'intra_eu_services' => 'intra_community',
        'reverse_charge_domestic' => 'reverse_charge', 'reverse_charge_foreign_services' => 'reverse_charge'];

    /** Accrued boxes and, for each kind, the deduction boxes for current and investment operations. */
    public static function boxes(string $kind, bool $investment): array
    {
        $intra = str_starts_with($kind, 'intra_eu_');

        return ['accrued' => $intra ? ['10', '11'] : ['12', '13'],
            'deduction' => match (true) {
                $intra && $investment => ['38', '39'],
                $intra => ['36', '37'],
                $investment => ['30', '31'],
                default => ['28', '29'],
            }];
    }

    /** Reasons why the expense cannot carry self-assessed VAT; empty when the evidence allows a review. */
    public function issues(Expense $expense): array
    {
        $issues = [];
        if ($expense->type !== 'invoice' || ! filled($expense->document_number) || ! filled($expense->issuer_legal_name)
            || ! filled($expense->issuer_tax_id)) {
            $issues[] = 'A complete supplier invoice identity is required for fiscal classification.';
        }
        if (! in_array($expense->tax_regime, ['intra_community', 'reverse_charge'], true)) {
            $issues[] = 'Only intra-community or reverse-charge expenses carry self-assessed VAT.';
        }
        // A foreign-currency base needs the conversion rule of art. 79.Once LIVA, which is not modelled.
        if ($expense->currency_code !== 'EUR') {
            $issues[] = 'Only EUR invoices are supported for self-assessed VAT.';
        }
        if ((float) $expense->tax_amount !== 0.0 || (float) $expense->subtotal <= 0) {
            $issues[] = 'A self-assessed invoice must show a positive base and no VAT charged by the supplier.';
        }

        return $issues;
    }

    public function evidence(Expense $expense): array
    {
        return ['version' => 'self-assessed-vat-v1', 'document' => $expense->only(['type', 'document_number', 'invoice_series',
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
        return hash('sha256', $this->fingerprint($expense).':'.(SelfAssessedVatReview::where('expense_id', $expense->id)->max('id') ?? 0));
    }

    /** The latest review, only while the expense evidence is unchanged and still eligible. */
    public function current(Expense $expense): ?SelfAssessedVatReview
    {
        $review = SelfAssessedVatReview::where('expense_id', $expense->id)->orderByDesc('id')->first();

        return $review && $this->issues($expense) === [] && hash_equals($review->evidence_fingerprint, $this->fingerprint($expense))
            ? $review : null;
    }

    public function review(Expense $expense, array $data, User $user): SelfAssessedVatReview
    {
        abort_unless($user->hasRole('admin') && $user->can('manage-tax'), 403);

        return DB::transaction(function () use ($expense, $data, $user) {
            $expense = Expense::lockForUpdate()->findOrFail($expense->id);
            if (! hash_equals($this->revision($expense), (string) ($data['revision'] ?? ''))) {
                $this->fail('revision', 'The fiscal evidence or classification has changed. Reload before reviewing.');
            }
            if ($this->issues($expense) !== []) {
                $this->fail('operation_kind', $this->issues($expense)[0]);
            }
            $kind = (string) ($data['operation_kind'] ?? '');
            if (! in_array($kind, self::KINDS, true) || self::REGIME[$kind] !== $expense->tax_regime) {
                $this->fail('operation_kind', 'The operation type does not match the tax regime of the expense.');
            }
            $investment = (bool) ($data['investment'] ?? false);
            $this->assertParty($expense, $kind, $investment, $data);
            foreach (['reason', 'source_reference'] as $field) {
                if (! filled($data[$field] ?? null)) {
                    $this->fail($field, 'This field is required to review self-assessed VAT.');
                }
            }
            if (! ($data['invoice_mention_confirmed'] ?? false)) {
                $this->fail('invoice_mention_confirmed', 'Confirm the exemption or reverse-charge mention on the invoice.');
            }

            [$accrualYear, $accrualQuarter] = [(int) ($data['accrual_year'] ?? 0), (int) ($data['accrual_quarter'] ?? 0)];
            [$deductionYear, $deductionQuarter] = [(int) ($data['deduction_year'] ?? 0), (int) ($data['deduction_quarter'] ?? 0)];
            $design = Model303Design::for($accrualYear, $accrualQuarter);
            if (! $design) {
                $this->fail('accrual_quarter', 'There is no official 303 design for this fiscal year and period.');
            }
            $periods = app(FiscalDeductionPeriod::class);
            if (! $periods->supports($deductionYear, $deductionQuarter)
                || $deductionYear * 4 + $deductionQuarter < $accrualYear * 4 + $accrualQuarter) {
                $this->fail('deduction_quarter', 'The deduction period cannot precede the accrual period.');
            }
            $rate = $this->amount($data['tax_rate'] ?? null, 'tax_rate');
            if (! collect($design['rates'])->contains(fn ($group) => BigDecimal::of((string) $group['rate'])->isEqualTo($rate))) {
                $this->fail('tax_rate', 'The rate does not exist in the official 303 design for the accrual period.');
            }
            $base = BigDecimal::of((string) $expense->subtotal)->toScale(2);
            $output = $base->multipliedBy($rate)->dividedBy(100, 2, RoundingMode::HALF_UP);
            $deductible = $this->amount($data['deductible_vat'] ?? null, 'deductible_vat');
            if ($deductible->isNegative() || $deductible->isGreaterThan($output)) {
                $this->fail('deductible_vat', 'The deductible VAT must be between zero and the self-assessed VAT.');
            }

            // Accrual may precede the invoice date (e.g. a service rendered in March and invoiced in April), so every
            // affected fiscal year is locked at once in ascending order, as the other fiscal writers do.
            $date = $expense->expense_date->toDateString();
            $previous = SelfAssessedVatReview::where('expense_id', $expense->id)->orderByDesc('id')->first();
            $affected = array_values(array_filter([
                ['registered_on' => null, 'deduction_year' => $accrualYear, 'deduction_quarter' => $accrualQuarter],
                ['registered_on' => null, 'deduction_year' => $deductionYear, 'deduction_quarter' => $deductionQuarter],
                $previous ? ['registered_on' => null, 'deduction_year' => $previous->accrual_year, 'deduction_quarter' => $previous->accrual_quarter] : null,
                $previous ? ['registered_on' => null, 'deduction_year' => $previous->deduction_year, 'deduction_quarter' => $previous->deduction_quarter] : null,
            ]));
            $starts = [$date, ...array_map(fn ($period) => sprintf('%04d-%02d-01', $period['deduction_year'], $period['deduction_quarter'] * 3 - 2), $affected)];
            $ends = [$date, ...array_map(fn ($period) => date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $period['deduction_year'], $period['deduction_quarter'] * 3))), $affected)];
            $years = FiscalYear::whereDate('starts_on', '<=', max($ends))->whereDate('ends_on', '>=', min($starts))
                ->orderBy('starts_on')->lockForUpdate()->get();
            $open = fn (string $day) => $years->contains(fn ($year) => $year->status === 'open'
                && $year->starts_on->toDateString() <= $day && $year->ends_on->toDateString() >= $day);
            if (! $open($date)) {
                $this->fail('accrual_quarter', 'The expense date must belong to an open fiscal year.');
            }
            app(AccountingPeriodManager::class)->assertOpen($date);
            foreach (array_slice($affected, 0, 2) as $index => $period) {
                if (! $open($starts[$index + 1]) || ! $open($ends[$index + 1])) {
                    $this->fail('accrual_quarter', 'The accrual and deduction periods must belong to open fiscal years.');
                }
            }
            foreach ($affected as $period) {
                if ($periods->protectionIssues($period) !== []) {
                    $this->fail('accrual_quarter', 'The previous or selected deduction period is protected.');
                }
            }
            if (TaxReturn::where('tax_type', 'vat')->whereIn('status', ['prepared', 'filed'])
                ->whereDate('period_from', '<=', $date)->whereDate('period_to', '>=', $date)->exists()) {
                $this->fail('accrual_quarter', 'A prepared or filed tax return protects this expense.');
            }

            return SelfAssessedVatReview::create(['expense_id' => $expense->id, 'operation_kind' => $kind, 'investment' => $investment,
                'legal_basis' => $data['legal_basis'] ?? null,
                'supplier_vat_number' => isset($data['supplier_vat_number']) ? strtoupper(preg_replace('/\s+/', '', $data['supplier_vat_number'])) : null,
                'invoice_mention_confirmed' => true, 'tax_rate' => (string) $rate->toScale(2), 'taxable_base' => (string) $base,
                'output_vat' => (string) $output, 'deductible_vat' => (string) $deductible->toScale(2),
                'accrual_year' => $accrualYear, 'accrual_quarter' => $accrualQuarter,
                'deduction_year' => $deductionYear, 'deduction_quarter' => $deductionQuarter,
                'evidence_fingerprint' => $this->fingerprint($expense), 'evidence_snapshot' => $this->evidence($expense),
                'design_version' => $design['version'], 'created_by' => $user->id, 'author_name' => $user->name,
                'source_reference' => $data['source_reference'], 'reason' => $data['reason']]);
        });
    }

    /** 303 candidate rows for the reviews that accrue or are deducted in the quarter, keyed by role. */
    public function forQuarter(int $year, int $quarter): array
    {
        $expenses = Expense::whereIn('id', SelfAssessedVatReview::where(fn ($query) => $query
            ->where(['accrual_year' => $year, 'accrual_quarter' => $quarter])
            ->orWhere(fn ($query) => $query->where(['deduction_year' => $year, 'deduction_quarter' => $quarter])))
            ->select('expense_id'))->get();
        $rows = [];
        foreach ($expenses as $expense) {
            $review = $this->current($expense);
            if (! $review) {
                continue;
            }
            $rows[] = ['source_type' => 'expense', 'source_id' => $expense->id, 'number' => $expense->document_number,
                'party' => $expense->issuer_legal_name, 'operation_kind' => $review->operation_kind, 'investment' => $review->investment,
                'rate' => (float) $review->tax_rate, 'base' => (float) $review->taxable_base, 'vat' => (float) $review->output_vat,
                'deductible_vat' => (float) $review->deductible_vat, 'review_id' => $review->id,
                'accrues' => $review->accrual_year === $year && $review->accrual_quarter === $quarter,
                'deducted' => $review->deduction_year === $year && $review->deduction_quarter === $quarter];
        }

        return $rows;
    }

    /** IDs of expenses whose self-assessed VAT is currently reviewed, whatever the period. */
    public function reviewedExpenseIds(array $expenseIds): array
    {
        return Expense::whereIn('id', $expenseIds)->get()->filter(fn ($expense) => $this->current($expense) !== null)->modelKeys();
    }

    private function assertParty(Expense $expense, string $kind, bool $investment, array $data): void
    {
        $country = strtoupper(trim((string) $expense->issuer_country));
        if (str_starts_with($kind, 'intra_eu_')) {
            if ($country === 'ES' || ! isset(self::EU_VAT_PREFIXES[$country])) {
                $this->fail('operation_kind', 'An intra-community acquisition requires a supplier from another EU member state.');
            }
            $vat = strtoupper(preg_replace('/\s+/', '', (string) ($data['supplier_vat_number'] ?? '')));
            if (! preg_match('/^'.self::EU_VAT_PREFIXES[$country].'[A-Z0-9]{2,13}$/D', $vat)) {
                $this->fail('supplier_vat_number', 'Enter the supplier VAT number with the prefix of its member state.');
            }
            if ($kind === 'intra_eu_services' && $investment) {
                $this->fail('investment', 'Boxes 38-39 are only for intra-community acquisitions of capital goods.');
            }

            return;
        }
        if ($kind === 'reverse_charge_domestic' && ($country !== 'ES' || ! filled($data['legal_basis'] ?? null))) {
            $this->fail('legal_basis', 'Domestic reverse charge requires a Spanish supplier and its legal basis.');
        }
        if ($kind === 'reverse_charge_foreign_services' && ($country === '' || isset(self::EU_VAT_PREFIXES[$country]))) {
            $this->fail('operation_kind', 'Services from a non-EU supplier require a supplier country outside the EU.');
        }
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
