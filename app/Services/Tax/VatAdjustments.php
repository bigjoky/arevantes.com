<?php

namespace App\Services\Tax;

use App\Models\Expense;
use App\Models\PurchaseDocument;
use App\Models\TaxRate;
use App\Services\Accounting\PostedAccountSnapshot;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * What the 303 of a period includes besides the invoice books, taken only from current fiscal reviews:
 *  - operations: VAT the company self-assesses and import VAT paid at customs. Both need their own 472/477 entry.
 *  - deferrals: invoices booked in one period and deducted in another. Their 472 entry stays where it was posted.
 */
class VatAdjustments
{
    public function __construct(private readonly SelfAssessedVat $selfAssessed, private readonly ImportVat $imports,
        private readonly ExpenseFiscalReview $expenses, private readonly PurchaseFiscalReview $purchases,
        private readonly PostedAccountSnapshot $posted) {}

    /** @return array{operations: list<array>, deferrals: list<array>} */
    public function make(CarbonInterface $from, CarbonInterface $to): array
    {
        $operations = [];
        for ($start = $from->copy()->startOfDay(); $start->lte($to); $start = $start->copy()->addMonths(3)) {
            [$year, $quarter] = [$start->year, $start->quarter];
            foreach ($this->selfAssessed->forQuarter($year, $quarter) as $row) {
                $operations[] = $this->operation('self_assessed', $row, $year, $quarter, $row['accrues'] ? $row['vat'] : 0, $row['deducted'] ? $row['deductible_vat'] : 0);
            }
            foreach ($this->imports->forQuarter($year, $quarter) as $row) {
                $operations[] = $this->operation('import', $row, $year, $quarter, 0, $row['deductible_vat']);
            }
        }

        return ['operations' => $operations, 'deferrals' => $this->deferrals($from, $to)];
    }

    private function operation(string $kind, array $row, int $year, int $quarter, float $output, float $input): array
    {
        return ['kind' => $kind, 'source_type' => $row['source_type'], 'source_id' => $row['source_id'], 'review_id' => $row['review_id'],
            'number' => $row['number'], 'party' => $row['party'], 'year' => $year, 'quarter' => $quarter, 'base' => $row['base'],
            'output' => round($output, 2), 'input' => round($input, 2)];
    }

    /** Positive: booked before and deducted in this period. Negative: booked in this period and deducted later. */
    private function deferrals(CarbonInterface $from, CarbonInterface $to): array
    {
        $rows = [];
        $first = $from->year * 4 + $from->quarter;
        $last = $to->year * 4 + $to->quarter;
        foreach ([[Expense::class, 'expense_date', 'taxLines', $this->expenses], [PurchaseDocument::class, 'issue_date', 'lines', $this->purchases]] as [$class, $dateColumn, $lines, $reviews]) {
            $documents = $class::with([$lines, 'fiscalClassification'])->whereHas('fiscalClassification', fn ($query) => $query->whereNotNull('deduction_year'))
                ->where(fn ($query) => $query->whereRaw("coalesce(registered_on, {$dateColumn}) between ? and ?", [$from->toDateString(), $to->toDateString()])
                    ->orWhereHas('fiscalClassification', fn ($review) => $review->whereRaw('deduction_year * 4 + deduction_quarter between ? and ?', [$first, $last])))
                ->orderBy('id')->get();
            foreach ($documents as $document) {
                $booked = $document->registered_on ?? $document->{$dateColumn};
                $review = $document->fiscalClassification;
                $deduction = (int) $review->deduction_year * 4 + (int) $review->deduction_quarter;
                $bookedHere = $booked->betweenIncluded($from, $to);
                $deductedHere = $deduction >= $first && $deduction <= $last;
                if ($bookedHere === $deductedHere || ! $reviews->isCurrent($document)) {
                    continue;
                }
                $vat = (float) ($document instanceof Expense ? $document->taxLines->sum('deductible_amount') : $document->tax_amount);
                $sign = $deductedHere ? 1 : -1;
                $rows[] = ['source_type' => $document instanceof Expense ? 'expense' : 'purchase_document',
                    'source_id' => $document->id, 'number' => $document->document_number ?? $document->supplier_number ?? $document->number,
                    'booked_on' => $booked->toDateString(), 'deduction_year' => (int) $review->deduction_year, 'deduction_quarter' => (int) $review->deduction_quarter,
                    'amount' => round($sign * $vat, 2), 'accounts' => array_map(fn ($amount) => round($sign * $amount, 2), $this->inputAccounts($document))];
            }
        }

        return $rows;
    }

    /** @return array<string, float> Input VAT posted by the document, per account. */
    private function inputAccounts(Model $document): array
    {
        $mapped = TaxRate::where('kind', 'vat')->whereNotNull('input_account_code')->pluck('input_account_code')->all();
        $accounts = [];
        foreach ($this->posted->lines($document) as [$code, $debit, $credit]) {
            if (str_starts_with((string) $code, '472') || in_array((string) $code, $mapped, true)) {
                $accounts[(string) $code] = round(($accounts[(string) $code] ?? 0) + (float) $debit - (float) $credit, 2);
            }
        }

        return $accounts;
    }
}
