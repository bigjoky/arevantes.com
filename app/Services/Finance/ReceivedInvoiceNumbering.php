<?php

namespace App\Services\Finance;

use App\Models\AuditLog;
use App\Models\DocumentSeries;
use App\Models\Expense;
use App\Models\FiscalYear;
use App\Models\PurchaseDocument;
use App\Models\TaxReturn;
use App\Services\Documents\DocumentNumber;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Internal numbers of received invoices, credit notes and expenses. They are registered in any order, so the number is
 * given once, in date order, when the quarter's VAT is filed or, at the latest, when the fiscal year is closed.
 *
 * A document belongs to the quarter of its VAT book date (registration, or issue when it has none), as in VatReport.
 */
final class ReceivedInvoiceNumbering
{
    public function __construct(private DocumentNumber $numbers) {}

    /**
     * Numbers every filed quarter of the year. It stops at the first unfiled quarter that still has documents without
     * number: those come first. Call inside the filing transaction. Returns how many documents were numbered.
     */
    public function numberFiledQuarters(int $year): int
    {
        return DB::transaction(function () use ($year) {
            $fiscalYear = FiscalYear::where('year', $year)->lockForUpdate()->first();
            if (! $fiscalYear || $fiscalYear->status !== 'open') {
                return 0;
            }
            $filed = TaxReturn::where(['tax_type' => 'vat', 'year' => $year, 'status' => 'filed'])->pluck('quarter')->map(fn ($quarter) => (int) $quarter);
            $numbered = 0;
            foreach (range(1, 4) as $quarter) {
                $pending = $this->pending("$year-01-01", CarbonImmutable::create($year, $quarter * 3, 1)->endOfMonth()->toDateString());
                if ($filed->contains($quarter)) {
                    // An invoice whose variances are not approved is not in the VAT book yet.
                    $numbered += $this->assign($pending->reject(fn (Model $document) => $document->status === 'review_required'));
                } elseif ($pending->isNotEmpty()) {
                    break;
                }
            }

            return $numbered;
        });
    }

    /** Numbers everything left in the year. Call before the year is marked as closed. */
    public function numberYear(FiscalYear $year): int
    {
        return DB::transaction(fn () => $this->assign($this->pending($year->starts_on->toDateString(), $year->ends_on->toDateString())));
    }

    /**
     * Takes back the numbers given on registration to documents of open quarters, so that the closing gives them in
     * date order. Numbers of filed quarters and closed years stay.
     *
     * @return list<array{type: string, id: int, date: string, number: string}>
     */
    public function release(bool $apply): array
    {
        return DB::transaction(function () use ($apply) {
            $released = [];
            foreach (FiscalYear::where('status', 'open')->orderBy('year')->lockForUpdate()->get() as $year) {
                $filed = TaxReturn::where(['tax_type' => 'vat', 'year' => $year->year])->whereIn('status', ['prepared', 'filed'])->pluck('quarter')->map(fn ($quarter) => (int) $quarter);
                $documents = $this->documents($year->starts_on->toDateString(), $year->ends_on->toDateString(), numbered: true)
                    ->reject(fn (Model $document) => $filed->contains(CarbonImmutable::parse($this->bookDate($document))->quarter));
                foreach ($documents as $document) {
                    $number = $document->registrationNumber();
                    $released[] = ['type' => $this->seriesType($document), 'id' => $document->id, 'date' => $this->issueDate($document), 'number' => $number];
                    if ($apply) {
                        $this->write($document, null, 'invoice_number_released');
                    }
                }
            }
            if ($apply) {
                $this->rewindSeries();
            }

            return $released;
        });
    }

    /** @param Collection<int, Model> $documents */
    private function assign(Collection $documents): int
    {
        foreach ($documents as $document) {
            $issued = $this->numbers->next($this->seriesType($document), $this->bookDate($document));
            $this->write($document, $issued['number'], 'invoice_number_assigned', $issued['series']);
        }

        return $documents->count();
    }

    private function write(Model $document, ?string $number, string $event, ?DocumentSeries $series = null): void
    {
        $before = $document->registrationNumber();
        $document->forceFill(['number' => $number, ...($document instanceof PurchaseDocument ? ['document_series_id' => $series?->id] : [])]);
        // The period is already protected: only the number changes, without touching the business audit of the document.
        $document->saveQuietly();
        AuditLog::create(['user_id' => auth()->id(), 'event' => $event, 'auditable_type' => $document->getMorphClass(), 'auditable_id' => $document->id,
            'old_values' => ['number' => $before], 'new_values' => ['number' => $number]]);
    }

    private function pending(string $from, string $to): Collection
    {
        return $this->documents($from, $to, numbered: false);
    }

    /** Documents of a VAT book range in definitive order: invoice date, then order of registration. */
    private function documents(string $from, string $to, bool $numbered): Collection
    {
        $query = fn (Builder $query, string $date) => $query->whereNull('number', not: $numbered)->whereNotIn('status', ['draft', 'cancelled'])
            ->whereRaw("coalesce(registered_on, $date) between ? and ?", [$from, $to])->lockForUpdate()->get();

        return $query(PurchaseDocument::whereIn('type', ['supplier_invoice', 'supplier_credit_note']), 'issue_date')->toBase()
            ->concat($query(Expense::query(), 'expense_date'))
            ->sortBy([fn (Model $a, Model $b) => [$this->issueDate($a), $a->created_at, $a->id] <=> [$this->issueDate($b), $b->created_at, $b->id]])->values();
    }

    private function seriesType(Model $document): string
    {
        return $document instanceof Expense ? 'expense' : $document->type;
    }

    private function issueDate(Model $document): string
    {
        return ($document instanceof Expense ? $document->expense_date : $document->issue_date)->toDateString();
    }

    private function bookDate(Model $document): string
    {
        return $document->registered_on?->toDateString() ?? $this->issueDate($document);
    }

    /** The next number follows the highest one still in use, so releasing leaves no gap. */
    private function rewindSeries(): void
    {
        $series = DocumentSeries::whereIn('document_type', ['expense', 'supplier_invoice', 'supplier_credit_note'])
            ->whereHas('fiscalYear', fn (Builder $year) => $year->where('status', 'open'))->lockForUpdate()->get();
        foreach ($series as $row) {
            $prefix = $row->prefix.'-'.$row->fiscal_year.'-';
            $used = ($row->document_type === 'expense' ? DB::table('expenses') : DB::table('purchase_documents')->where('type', $row->document_type))
                ->where('number', 'like', $prefix.'%')->pluck('number')->map(fn (string $number) => (int) substr($number, strlen($prefix)))->max() ?? 0;
            $row->update(['next_number' => $used + 1]);
        }
    }
}
