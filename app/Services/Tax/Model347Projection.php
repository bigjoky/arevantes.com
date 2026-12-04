<?php

namespace App\Services\Tax;

use App\Models\Expense;
use App\Models\ImportVatReview;
use App\Models\PurchaseDocument;
use App\Models\SalesDocument;
use App\Models\SalesDocumentPayment;
use App\Models\SelfAssessedVatReview;
use Brick\Math\BigDecimal;

/**
 * The ERP's read-only 347 candidates for a fiscal year: one record per Spanish NIF, key and flag, VAT included, kept
 * only when the party's yearly total for the key exceeds 3,005.06 euros. Sales (key B) follow the issue date; purchases
 * (key A) follow the deduction period of their current fiscal review, as the user confirmed on 04/12/2026. Every
 * document left out says why: excluded by rule (intra-EU, imports, foreign parties, withholdings) or pending review.
 * Leases of business premises, property transfers, the cash-basis regime and keys C to G are not calculated.
 */
final class Model347Projection
{
    public const NOT_CALCULATED = ['lease_premises', 'property_transfers', 'cash_basis', 'keys_c_to_g', 'cash_from_other_years'];

    private array $parties = [];

    private array $excluded = [];

    private array $pending = [];

    public function make(int $year): array
    {
        $design = Model347Design::for($year);
        if (! $design) {
            return ['year' => $year, 'supported' => false, 'ready' => false, 'records' => []];
        }
        [$this->parties, $this->excluded, $this->pending] = [[], [], []];
        $this->issued($year);
        $this->expenses($year);
        $this->purchases($year);
        $records = $this->records();
        $this->cash($year, $records);

        return ['year' => $year, 'supported' => true, 'provisional' => $design['provisional'], 'version' => $design['version'],
            'year_complete' => today()->gt(sprintf('%04d-12-31', $year)), 'records' => array_values($records),
            'below_threshold' => $this->belowThreshold(), 'excluded' => $this->excluded, 'pending' => $this->pending,
            'not_calculated' => self::NOT_CALCULATED, 'ready' => false];
    }

    private function issued(int $year): void
    {
        $documents = SalesDocument::whereIn('type', ['invoice', 'credit_note'])->whereNotNull('locked_at')
            ->whereBetween('issue_date', ["{$year}-01-01", "{$year}-12-31"])->orderBy('issue_date')->orderBy('id')->get();
        foreach ($documents as $document) {
            $snapshot = $document->customer_snapshot ?? [];
            $source = ['source_type' => 'sales_document', 'source_id' => $document->id, 'number' => $document->number];
            $amount = BigDecimal::of((string) $document->amount)->abs();
            $amount = $document->type === 'credit_note' ? $amount->negated() : $amount;
            $country = strtoupper(trim((string) ($snapshot['country'] ?? '')));
            $taxId = Model347Design::spanishTaxId($snapshot['tax_id'] ?? $snapshot['document_number'] ?? null);
            $reason = match (true) {
                $country !== '' && $country !== 'ES' => ['excluded', 'foreign_customer'],
                $country === '' => ['pending', 'customer_country_missing'],
                $taxId === null => ['pending', 'tax_id_missing_or_invalid'],
                // Advances are declared when collected; the ERP cannot yet split them from the invoice.
                $document->collect_before_invoice || $document->is_acceptance_invoice => ['pending', 'advance_review'],
                default => null,
            };
            if ($reason) {
                $this->skip($reason, $source, $amount);

                continue;
            }
            $name = ($snapshot['company_name'] ?? '') ?: trim(($snapshot['last_name'] ?? '').' '.($snapshot['first_name'] ?? ''));
            $this->add($taxId, 'B', 'none', $name, Model347Design::provinceFromPostalCode($snapshot['postal_code'] ?? null),
                (int) $document->issue_date->quarter, $amount, $source);
        }
    }

    private function expenses(int $year): void
    {
        $range = ["{$year}-01-01", "{$year}-12-31"];
        $expenses = Expense::with(['supplier', 'fiscalClassification'])->where(fn ($query) => $query
            ->whereRaw('coalesce(registered_on, expense_date) between ? and ?', $range)
            ->orWhereHas('fiscalClassification', fn ($review) => $review->where('deduction_year', $year))
            ->orWhereIn('id', SelfAssessedVatReview::where('deduction_year', $year)->select('expense_id')))
            ->orderBy('id')->get();
        $review = app(ExpenseFiscalReview::class);
        $selfAssessed = app(SelfAssessedVat::class);
        foreach ($expenses as $expense) {
            $source = ['source_type' => 'expense', 'source_id' => $expense->id, 'number' => $expense->document_number ?: $expense->number];
            $amount = BigDecimal::of((string) $expense->subtotal)->plus(BigDecimal::of((string) $expense->tax_amount));
            $dated = ($expense->registered_on ?? $expense->expense_date)?->year === $year;
            $country = strtoupper(trim((string) ($expense->issuer_country ?? '')));
            $rule = match (true) {
                (float) $expense->withholding_amount !== 0.0 => 'withholding_190_180',
                $expense->tax_regime === 'import' || ImportVatReview::where('expense_id', $expense->id)->exists() => 'import',
                $expense->tax_regime === 'intra_community' => 'intra_community_349',
                $country !== '' && $country !== 'ES' => 'foreign_supplier',
                default => null,
            };
            if ($rule) {
                if ($dated) {
                    $this->skip(['excluded', $rule], $source, $amount);
                }

                continue;
            }
            $flag = 'none';
            if ($expense->tax_regime === 'reverse_charge') {
                $current = $selfAssessed->current($expense);
                $period = $current?->operation_kind === 'reverse_charge_domestic' ? [$current->deduction_year, $current->deduction_quarter] : null;
                $flag = 'reverse_charge';
            } elseif ($expense->tax_regime === 'standard') {
                $current = $review->isCurrent($expense) ? $expense->fiscalClassification : null;
                $period = $current ? [$current->deduction_year, $current->deduction_quarter] : null;
            } else {
                // Exempt and non-subject expenses need a criterion of their own before they are counted.
                if ($dated) {
                    $this->skip(['pending', 'regime_not_modelled'], $source, $amount);
                }

                continue;
            }
            if ($period === null) {
                if ($dated) {
                    $this->skip(['pending', 'fiscal_review_pending'], $source, $amount);
                }

                continue;
            }
            if ((int) $period[0] !== $year) {
                // Counted in the year of its deduction period.
                continue;
            }
            $taxId = Model347Design::spanishTaxId($expense->issuer_tax_id ?: $expense->supplier?->tax_id);
            if (! $taxId) {
                $this->skip(['pending', 'tax_id_missing_or_invalid'], $source, $amount);

                continue;
            }
            $this->add($taxId, 'A', $flag, (string) ($expense->issuer_legal_name ?: $expense->supplier?->legal_name),
                Model347Design::provinceFromPostalCode($expense->supplier?->postal_code), (int) $period[1], $amount, $source);
        }
    }

    private function purchases(int $year): void
    {
        $range = ["{$year}-01-01", "{$year}-12-31"];
        $documents = PurchaseDocument::with(['supplier', 'fiscalClassification', 'lines'])->whereIn('type', ['supplier_invoice', 'supplier_credit_note'])
            ->where(fn ($query) => $query->whereRaw('coalesce(registered_on, issue_date) between ? and ?', $range)
                ->orWhereHas('fiscalClassification', fn ($review) => $review->where('deduction_year', $year)))
            ->orderBy('id')->get();
        $review = app(PurchaseFiscalReview::class);
        foreach ($documents as $document) {
            $identity = $document->supplier_snapshot ?: ($document->supplier?->purchaseSnapshot() ?? []);
            $source = ['source_type' => 'purchase_document', 'source_id' => $document->id, 'number' => $document->supplier_number ?: $document->number];
            $amount = BigDecimal::of((string) $document->amount)->abs();
            $amount = $document->type === 'supplier_credit_note' ? $amount->negated() : $amount;
            $dated = ($document->registered_on ?? $document->issue_date)?->year === $year;
            $country = strtoupper(trim((string) ($identity['country'] ?? '')));
            if ($country !== '' && $country !== 'ES') {
                if ($dated) {
                    $this->skip(['excluded', 'foreign_supplier'], $source, $amount);
                }

                continue;
            }
            $current = $review->isCurrent($document) ? $document->fiscalClassification : null;
            if (! $current) {
                if ($dated) {
                    $this->skip(['pending', 'fiscal_review_pending'], $source, $amount);
                }

                continue;
            }
            if ((int) $current->deduction_year !== $year) {
                continue;
            }
            $taxId = Model347Design::spanishTaxId($identity['tax_id'] ?? null);
            if (! $taxId) {
                $this->skip(['pending', 'tax_id_missing_or_invalid'], $source, $amount);

                continue;
            }
            $this->add($taxId, 'A', 'none', (string) ($identity['legal_name'] ?? ''),
                Model347Design::provinceFromPostalCode($identity['postal_code'] ?? null), (int) $current->deduction_quarter, $amount, $source);
        }
    }

    /**
     * Cash collected from customers in the year, by NIF; only collections above 6,000 euros are reported, on the
     * party's key B record. Payments the company made are never counted. Cash for invoices of other years would need
     * a record of its own with the year of origin, which the ERP does not build.
     */
    private function cash(int $year, array &$records): void
    {
        $payments = SalesDocumentPayment::with('document')->where('method', 'cash')
            ->whereBetween('paid_at', ["{$year}-01-01", "{$year}-12-31"])->orderBy('id')->get();
        $cash = [];
        foreach ($payments as $payment) {
            $document = $payment->document;
            $source = ['source_type' => 'sales_document_payment', 'source_id' => $payment->id, 'number' => $document?->number];
            $taxId = Model347Design::spanishTaxId($document?->customer_snapshot['tax_id'] ?? $document?->customer_snapshot['document_number'] ?? null);
            if (! $document || ! $taxId) {
                $this->skip(['pending', 'cash_party_unknown'], $source, BigDecimal::of((string) $payment->amount));

                continue;
            }
            if ($document->issue_date?->year !== $year) {
                $this->skip(['pending', 'cash_from_other_year'], $source, BigDecimal::of((string) $payment->amount));

                continue;
            }
            $cash[$taxId] = ($cash[$taxId] ?? BigDecimal::zero())->plus(BigDecimal::of((string) $payment->amount));
        }
        foreach ($cash as $taxId => $amount) {
            if ($amount->isLessThanOrEqualTo(Model347Design::CASH_THRESHOLD)) {
                continue;
            }
            $key = "{$taxId}|B|none";
            if (isset($records[$key])) {
                $records[$key]['cash_amount'] = (string) $amount->toScale(2);
            } else {
                $this->skip(['pending', 'cash_without_record'], ['source_type' => 'party', 'source_id' => null, 'number' => $taxId], $amount);
            }
        }
    }

    private function add(string $taxId, string $key, string $flag, string $name, ?string $province, int $quarter, BigDecimal $amount, array $source): void
    {
        $party = "{$taxId}|{$key}";
        $this->parties[$party] ??= ['tax_id' => $taxId, 'key' => $key, 'total' => BigDecimal::zero(), 'records' => []];
        $this->parties[$party]['total'] = $this->parties[$party]['total']->plus($amount);
        $record = &$this->parties[$party]['records'][$flag];
        $record ??= ['name' => $name, 'province_code' => $province, 'quarters' => array_fill(1, 4, BigDecimal::zero()), 'documents' => []];
        $record['province_code'] ??= $province;
        $record['quarters'][$quarter] = $record['quarters'][$quarter]->plus($amount);
        $record['documents'][] = $source + ['quarter' => $quarter, 'amount' => (string) $amount->toScale(2)];
    }

    private function skip(array $reason, array $source, BigDecimal $amount): void
    {
        [$bucket, $code] = $reason;
        $this->{$bucket}[] = $source + ['reason' => $code, 'amount' => (string) $amount->toScale(2)];
    }

    /** The threshold applies to the party's total for the key; each flag keeps its operations in its own record. */
    private function records(): array
    {
        $records = [];
        foreach ($this->parties as $party) {
            if ($party['total']->abs()->isLessThanOrEqualTo(Model347Design::THRESHOLD)) {
                continue;
            }
            foreach ($party['records'] as $flag => $record) {
                $annual = array_reduce($record['quarters'], fn ($sum, $value) => $sum->plus($value), BigDecimal::zero());
                $row = ['declared_tax_id' => $party['tax_id'], 'name' => $record['name'], 'province_code' => $record['province_code'],
                    'operation_key' => $party['key'], ...array_fill_keys(Model347Design::FLAGS, false),
                    'annual_amount' => (string) $annual->toScale(2), 'cash_amount' => null, 'documents' => $record['documents'],
                    'issues' => $record['province_code'] === null ? ['province_unknown'] : []];
                if ($flag !== 'none') {
                    $row[$flag] = true;
                }
                foreach ($record['quarters'] as $quarter => $value) {
                    $row["q{$quarter}_amount"] = (string) $value->toScale(2);
                }
                $records["{$party['tax_id']}|{$party['key']}|{$flag}"] = $row;
            }
        }

        return $records;
    }

    private function belowThreshold(): array
    {
        return array_values(array_map(fn ($party) => ['declared_tax_id' => $party['tax_id'], 'operation_key' => $party['key'],
            'annual_amount' => (string) $party['total']->toScale(2)],
            array_filter($this->parties, fn ($party) => $party['total']->abs()->isLessThanOrEqualTo(Model347Design::THRESHOLD))));
    }
}
