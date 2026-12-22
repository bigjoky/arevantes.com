<?php

namespace App\Services\Tax;

use App\Models\Expense;
use App\Models\IssuedFiscalReview;
use App\Models\PurchaseDocument;
use App\Models\SalesDocument;
use Illuminate\Support\Facades\Schema;

/** The ERP's read-only 303 candidates for one quarter, built from the books and the current fiscal reviews. */
class Model303Projection
{
    public function __construct(private readonly VatReport $report, private readonly Model303Preview $preview,
        private readonly ExpenseFiscalReview $expenseReview) {}

    /** @return array{books: array, preview: array} The untouched books and the preview built from them. */
    public function make(int $year, int $quarter): array
    {
        return $this->build($year, $quarter, null);
    }

    /**
     * Monthly 303 candidates for issued invoices. Received invoices stay pending: reviews record a deduction quarter.
     *
     * @return array{books: array, preview: array}
     */
    public function month(int $year, int $month): array
    {
        return $this->build($year, null, $month);
    }

    private function build(int $year, ?int $quarter, ?int $month): array
    {
        $books = $month === null ? $this->report->make($year, $quarter) : $this->report->make($year, null, $month);
        $originalBooks = $books;
        $documents = $this->issuedDocuments($books);
        if ($month !== null) {
            return ['books' => $originalBooks, 'preview' => $this->preview->make($books, $documents)];
        }

        return $this->receivedAndPreview($books, $originalBooks, $documents, $year, $quarter);
    }

    private function issuedDocuments(array $books): array
    {
        $issuedDocuments = SalesDocument::whereIn('id', collect($books['issued'])->pluck('source_id')->unique())
            ->with(['lines', 'payments'])->get();
        $issuedReviews = Schema::hasTable('issued_fiscal_reviews')
            ? IssuedFiscalReview::whereIn('sales_document_id', $issuedDocuments->modelKeys())->orderByDesc('id')->get()->unique('sales_document_id')->keyBy('sales_document_id')
            : collect();
        $issuedReviewService = app(IssuedFiscalReviewService::class);
        $eventEvidence = Schema::hasTable('issued_fiscal_event_cases')
            ? app(IssuedFiscalEventEvidence::class)->statusesForDocuments($issuedDocuments->modelKeys())
            : [];
        $documents = $issuedDocuments->mapWithKeys(function ($document) use ($issuedReviews, $issuedReviewService, $eventEvidence) {
            $review = $issuedReviews->get($document->id);

            return [$document->id => [
                'type' => $document->type, 'country' => $document->customer_snapshot['country'] ?? null,
                'advance_indicator' => $document->collect_before_invoice || $document->is_acceptance_invoice,
                'review_current' => $issuedReviewService->current($document, $review),
                'review_exists' => $review !== null,
                'event_evidence_cases' => $eventEvidence[$document->id] ?? [],
            ]];
        })->all();

        return $documents;
    }

    private function receivedAndPreview(array $books, array $originalBooks, array $documents, int $year, int $quarter): array
    {
        $bookExpenseIds = collect($books['received'])->where('source_type', 'expense')->pluck('source_id')->unique();
        // Expenses waiting for their exchange rate are not in the books, but the 303 cannot ignore them.
        $foreignIds = $this->report->foreignExpenses($year, $quarter)->pluck('id');
        $expenses = Expense::where(fn ($query) => $query->whereIn('id', $bookExpenseIds->concat($foreignIds))
            ->orWhereHas('fiscalClassification', fn ($classification) => $classification->where('deduction_year', $year)->where('deduction_quarter', $quarter)))
            ->with(['taxLines', 'fiscalClassification'])->get();
        $classifications = $expenses->mapWithKeys(fn ($expense) => ['expense:'.$expense->id => [
            'current' => $this->expenseReview->isCurrent($expense), 'operation_class' => $expense->fiscalClassification?->operation_class,
            'registered_on' => $expense->fiscalClassification?->registered_on?->toDateString(),
            'deduction_year' => $expense->fiscalClassification?->deduction_year,
            'deduction_quarter' => $expense->fiscalClassification?->deduction_quarter,
        ]])->all();
        $books['received'] = collect($books['received'])->concat($expenses
            ->reject(fn ($expense) => $bookExpenseIds->contains($expense->id))->flatMap(fn ($expense) => $this->expenseReview->rows($expense)))->values();

        $purchaseEvidence = app(PurchaseFiscalReview::class);
        $bookPurchaseIds = collect($books['received'])->where('source_type', 'purchase_document')->pluck('source_id')->unique();
        $purchases = PurchaseDocument::where(fn ($query) => $query->whereIn('id', $bookPurchaseIds)
            ->orWhereHas('fiscalClassification', fn ($classification) => $classification->where('deduction_year', $year)->where('deduction_quarter', $quarter)))
            ->with(['lines', 'fiscalClassification'])->get();
        $classifications += $purchases->mapWithKeys(fn ($purchase) => ['purchase_document:'.$purchase->id => [
            'current' => $purchaseEvidence->isCurrent($purchase),
            'operation_class' => $purchase->fiscalClassification?->operation_class,
            'registered_on' => $purchase->fiscalClassification?->registered_on?->toDateString(),
            'deduction_year' => $purchase->fiscalClassification?->deduction_year,
            'deduction_quarter' => $purchase->fiscalClassification?->deduction_quarter,
            'issues' => ['purchase_review_pending', ...$purchaseEvidence->issues($purchase)],
        ]])->all();
        // Additional reviewed documents belong to this deduction period only. Legacy books remain unchanged.
        $books['received'] = collect($books['received'])->concat($purchases
            ->reject(fn ($purchase) => $bookPurchaseIds->contains($purchase->id))
            ->flatMap(fn ($purchase) => $purchaseEvidence->rows($purchase)))->values();

        $selfAssessed = app(SelfAssessedVat::class);
        $imports = app(ImportVat::class);
        $projection = $this->preview->make($books, $documents, $classifications, [
            'rows' => $selfAssessed->forQuarter($year, $quarter),
            'reviewed_expense_ids' => $selfAssessed->reviewedExpenseIds($bookExpenseIds->concat($foreignIds)->all()),
        ], [
            'rows' => $imports->forQuarter($year, $quarter),
            'reviewed_expense_ids' => $imports->reviewedExpenseIds($bookExpenseIds->concat($foreignIds)->all()),
        ]);

        return ['books' => $originalBooks, 'preview' => $projection];
    }
}
