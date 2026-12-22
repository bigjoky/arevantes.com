<?php

namespace App\Services\Tax;

use App\Models\Expense;
use App\Models\PurchaseDocument;
use App\Models\SalesDocument;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class VatReport
{
    /** A month is only for monthly 303 periods; quarterly callers keep passing the quarter. */
    public function make(int $year, ?int $quarter = null, ?int $month = null): array
    {
        if ($month !== null && ($quarter !== null || $month < 1 || $month > 12)) {
            throw new \InvalidArgumentException('A VAT report period is a quarter or a month, not both.');
        }
        [$from, $to] = $month ? [Carbon::create($year, $month, 1)->startOfDay(), Carbon::create($year, $month, 1)->endOfMonth()->endOfDay()]
            : $this->period($year, $quarter);
        $issued = $this->issued($from, $to);
        $received = $this->received($from, $to);
        // Monthly periods have no reviewed deductions: reviews record a quarter.
        $special = $month ? ['operations' => [], 'deferrals' => []] : app(VatAdjustments::class)->make($from, $to);
        $output = round((float) $issued->sum('vat') + array_sum(array_column($special['operations'], 'output')), 2);
        $input = round((float) $received->sum('deductible_vat') + array_sum(array_column($special['operations'], 'input')), 2);
        $deductible = round($input + array_sum(array_column($special['deferrals'], 'amount')), 2);
        $ledger = app(VatLedger::class)->make($from, $to);
        $ledgerOutput = $ledger['output']['total'];
        $ledgerInput = $ledger['input']['total'];

        return [
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'year' => $year, 'quarter' => $quarter,
                // Quarterly reports keep their exact shape: saved settlement fingerprints depend on it.
                ...($month ? ['month' => $month] : [])],
            'issued' => $issued->values(), 'received' => $received->values(),
            // Present only when there is something to show, for the same reason.
            ...array_filter($special),
            'summary' => [
                'taxableBaseIssued' => round((float) $issued->sum('base'), 2), 'outputVat' => $output,
                'taxableBaseReceived' => round((float) $received->sum('base'), 2), 'deductibleVat' => $deductible,
                'supportedVat' => round((float) $received->sum('vat'), 2),
                'nonDeductibleVat' => round((float) $received->sum('non_deductible_vat'), 2),
                'result' => round($output - $deductible, 2),
            ],
            'rates' => $issued->concat($received)->groupBy('rate')->map(fn ($rows, $rate) => [
                'rate' => (float) $rate,
                'issuedBase' => round((float) $rows->where('direction', 'issued')->sum('base'), 2),
                'outputVat' => round((float) $rows->where('direction', 'issued')->sum('vat'), 2),
                'receivedBase' => round((float) $rows->where('direction', 'received')->sum('base'), 2),
                'inputVat' => round((float) $rows->where('direction', 'received')->sum('deductible_vat'), 2),
                'supportedVat' => round((float) $rows->where('direction', 'received')->sum('vat'), 2),
                'nonDeductibleVat' => round((float) $rows->where('direction', 'received')->sum('non_deductible_vat'), 2),
            ])->sortBy('rate')->values(),
            'accountingCheck' => [
                'outputVat' => $ledgerOutput, 'inputVat' => $ledgerInput,
                'accounts' => $ledger,
                'outputDifference' => round($output - $ledgerOutput, 2), 'inputDifference' => round($input - $ledgerInput, 2),
                'matches' => abs($output - $ledgerOutput) < 0.01 && abs($input - $ledgerInput) < 0.01,
            ],
        ];
    }

    /** Expenses of the quarter left out of the books until their exchange rate is entered. */
    public function foreignExpenses(int $year, int $quarter): Builder
    {
        [$from, $to] = $this->period($year, $quarter);

        return Expense::where('currency_code', '<>', 'EUR')
            ->whereRaw('coalesce(registered_on, expense_date) between ? and ?', [$from->toDateString(), $to->toDateString()]);
    }

    private function issued(Carbon $from, Carbon $to): Collection
    {
        return SalesDocument::with('lines')->whereIn('type', ['invoice', 'credit_note'])->whereNotNull('locked_at')->whereBetween('issue_date', [$from, $to])->orderBy('issue_date')->get()->flatMap(function ($document) {
            $snapshot = $document->customer_snapshot ?? [];
            $party = ($snapshot['company_name'] ?? '') ?: trim(($snapshot['first_name'] ?? '').' '.($snapshot['last_name'] ?? ''));
            $sign = $document->type === 'credit_note' ? -1 : 1;
            $groups = $document->lines->groupBy(fn ($line) => number_format((float) $line->tax_percent, 2, '.', ''));
            if ($groups->isEmpty()) {
                $groups = collect(['0.00' => collect()]);
            }

            // values(): keyed by rate, flatMap would keep only the last document of each rate.
            return $groups->map(function ($lines, $rate) use ($document, $snapshot, $party, $sign) {
                $base = $lines->isEmpty() ? (float) $document->subtotal - (float) $document->discount_amount : $lines->sum(fn ($line) => (float) $line->subtotal - (float) $line->discount_amount);
                $vat = $lines->isEmpty() ? (float) $document->tax_amount : $lines->sum('tax_amount');

                return $this->row('issued', $document->issue_date, $document->number, $party ?: __('Unknown customer'), $snapshot['tax_id'] ?? $snapshot['document_number'] ?? null, (float) $rate, $sign * abs($base), $sign * abs($vat), $sign * (abs($base) + abs($vat)), 'sales_document', $document->id);
            })->values();
        });
    }

    private function received(Carbon $from, Carbon $to): Collection
    {
        $purchases = PurchaseDocument::with(['lines', 'supplier'])->whereIn('type', ['supplier_invoice', 'supplier_credit_note'])->whereNot('status', 'review_required')->whereRaw('coalesce(registered_on, issue_date) between ? and ?', [$from->toDateString(), $to->toDateString()])->orderByRaw('coalesce(registered_on, issue_date)')->get()->flatMap(function ($document) {
            // Fall back only for legacy documents without a snapshot, never per field.
            $identity = $document->supplier_snapshot ?: ($document->supplier?->only(['legal_name', 'tax_id']) ?? []);
            $party = ($identity['legal_name'] ?? null) ?: __('Unknown supplier');
            $taxId = $identity['tax_id'] ?? null;
            $groups = $document->lines->groupBy(fn ($line) => number_format((float) $line->tax_percent, 2, '.', ''));
            $rows = $groups->map(function ($lines, $rate) use ($document, $party, $taxId) {
                $base = (float) $lines->sum('subtotal');
                $vat = (float) $lines->sum('tax_amount');

                return $this->row('received', $document->issue_date, $document->supplier_number ?: $document->number, $party, $taxId, (float) $rate, $base, $vat, $base + $vat, 'purchase_document', $document->id);
            });
            $shippingBase = (float) $document->shipping_cost;
            $shippingRate = $document->shippingTaxRate();
            $shippingVat = round($shippingBase * $shippingRate / 100, 2);
            $unallocatedBase = round((float) $document->subtotal - (float) $document->lines->sum('subtotal') - $shippingBase, 2);
            $unallocatedVat = round((float) $document->tax_amount - (float) $document->lines->sum('tax_amount') - $shippingVat, 2);

            if (abs($unallocatedBase) > 0.005 || abs($unallocatedVat) > 0.005) {
                $rate = (float) $this->effectiveRate($unallocatedBase, $unallocatedVat);
                $rows->push($this->row('received', $document->issue_date, $document->supplier_number ?: $document->number, $party, $taxId, $rate, $unallocatedBase, $unallocatedVat, $unallocatedBase + $unallocatedVat, 'purchase_document', $document->id));
            }
            if (abs($shippingBase) > 0.005) {
                $rows->push($this->row('received', $document->issue_date, $document->supplier_number ?: $document->number, $party, $taxId, $shippingRate, $shippingBase, $shippingVat, $shippingBase + $shippingVat, 'purchase_document', $document->id));
            }

            return $this->booked($rows, $document->issue_date, $document->registered_on);
        });
        // RIVA art. 69: received invoices are booked in the period of their
        // registration (declared receipt). Legacy rows without it keep the issue date.
        // An expense in another currency joins the books once converted to euros (ForeignCurrency).
        $expenses = Expense::with(['supplier', 'taxLines'])->where('currency_code', 'EUR')->whereRaw('coalesce(registered_on, expense_date) between ? and ?', [$from->toDateString(), $to->toDateString()])->orderByRaw('coalesce(registered_on, expense_date)')->get()->flatMap(function ($expense) {
            $party = $expense->issuer_legal_name ?: $expense->supplier?->legal_name ?: ($expense->merchant_name ?: __('Unknown merchant'));
            $taxId = $expense->issuer_tax_id ?: $expense->supplier?->tax_id;
            if ($expense->taxLines->isEmpty()) {
                return $this->booked(collect([$this->row('received', $expense->expense_date, $expense->document_number ?: $expense->number, $party, $taxId, (float) $this->effectiveRate($expense->subtotal, $expense->tax_amount), (float) $expense->subtotal, (float) $expense->tax_amount, (float) $expense->subtotal + (float) $expense->tax_amount, 'expense', $expense->id)]), $expense->expense_date, $expense->registered_on);
            }

            return $this->booked($expense->taxLines->where('kind', 'vat')->map(fn ($line) => $this->row(
                'received', $expense->expense_date, $expense->document_number ?: $expense->number,
                $party, $taxId, (float) $line->tax_rate, (float) $line->taxable_base,
                (float) $line->tax_amount, (float) $line->taxable_base + (float) $line->tax_amount,
                'expense', $expense->id, (float) $line->deductible_amount,
            )), $expense->expense_date, $expense->registered_on);
        });

        return $purchases->concat($expenses)->sortBy('date')->values();
    }

    /** Book date is the registration date when known; the issue date stays visible. */
    private function booked(Collection $rows, CarbonInterface $issueDate, ?CarbonInterface $registeredOn): Collection
    {
        return $rows->map(fn (array $row) => [...$row, 'date' => ($registeredOn ?? $issueDate)->toDateString(), 'issue_date' => $issueDate->toDateString()])->values();
    }

    private function row(string $direction, CarbonInterface $date, string $number, string $party, ?string $taxId, float $rate, float $base, float $vat, float $total, string $sourceType, int $sourceId, ?float $deductibleVat = null): array
    {
        // Legacy documents and purchases retain the existing full-deduction rule.
        // This is compatibility, not a new determination of fiscal deductibility.
        $deduction = $direction === 'received' ? round($deductibleVat ?? $vat, 2) : null;

        return ['direction' => $direction, 'date' => $date->toDateString(), 'number' => $number, 'party' => $party, 'tax_id' => $taxId, 'rate' => round($rate, 2), 'base' => round($base, 2), 'vat' => round($vat, 2), 'total' => round($total, 2), 'source_type' => $sourceType, 'source_id' => $sourceId,
            'deductible_vat' => $deduction, 'non_deductible_vat' => $direction === 'received' ? round($vat - $deduction, 2) : null];
    }

    private function effectiveRate(mixed $base, mixed $vat): string
    {
        return number_format((float) $base !== 0.0 ? (float) $vat / (float) $base * 100 : 0, 2, '.', '');
    }

    private function period(int $year, ?int $quarter): array
    {
        $from = Carbon::create($year, $quarter ? (($quarter - 1) * 3) + 1 : 1, 1)->startOfDay();

        return [$from, $quarter ? $from->copy()->addMonths(3)->subDay()->endOfDay() : $from->copy()->endOfYear()];
    }
}
