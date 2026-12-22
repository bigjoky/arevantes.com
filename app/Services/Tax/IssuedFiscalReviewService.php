<?php

namespace App\Services\Tax;

use App\Models\AccountingPeriod;
use App\Models\CompanyProfile;
use App\Models\FiscalYear;
use App\Models\IssuedFiscalReview;
use App\Models\SalesDocument;
use App\Models\SalesDocumentPayment;
use App\Models\TaxReturn;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class IssuedFiscalReviewService
{
    public function evidence(SalesDocument $document): array
    {
        $document->loadMissing('lines');
        $payments = SalesDocumentPayment::withoutGlobalScope('active_customer_payment')
            ->with(['reconciliations:id,sales_document_payment_id', 'accountingEntry:id,source_type,source_id,event,entry_date,status'])
            ->where('sales_document_id', $document->id)->orderBy('id')->get();

        return ['version' => 'issued-fiscal-review-v2',
            'document' => $document->only(['id', 'type', 'number', 'status', 'issue_date', 'locked_at', 'source_document_id', 'issuer_snapshot', 'customer_snapshot', 'subtotal', 'discount_amount', 'tax_amount', 'amount', 'paid_amount', 'notes', 'collect_before_invoice', 'is_acceptance_invoice']),
            'lines' => $document->lines->map->only(['id', 'product_id', 'unit_id', 'position', 'description', 'quantity', 'unit_price', 'discount_percent', 'subtotal', 'discount_amount', 'tax_percent', 'tax_amount', 'total'])->all(),
            'payments' => $payments->map(fn (SalesDocumentPayment $payment) => [
                ...$payment->only(['id', 'paid_at', 'amount', 'method', 'reference', 'notes', 'origin_bank_transaction_id', 'voided_at', 'voided_by', 'void_reason', 'void_operation_key', 'reversal_entry_id']),
                'reconciliation_ids' => $payment->reconciliations->pluck('id')->all(),
                'accounting_entry' => $payment->accountingEntry?->only(['id', 'entry_date', 'status']),
            ])->all()];
    }

    public function fingerprint(SalesDocument $document): string
    {
        return hash('sha256', json_encode($this->evidence($document), JSON_THROW_ON_ERROR));
    }

    public function current(SalesDocument $document, ?IssuedFiscalReview $review): bool
    {
        return $review !== null && hash_equals($review->evidence_fingerprint, $this->fingerprint($document));
    }

    /** An ordinary domestic invoice accrued in its own quarter; anything else needs its own review. */
    public function ordinary(SalesDocument $document, CarbonImmutable $date): bool
    {
        $issue = $document->issue_date;

        return $document->type === 'invoice' && $document->locked_at && $document->status !== 'cancelled' && $issue
            && filled($document->number) && filled(data_get($document->customer_snapshot, 'tax_id'))
            && filled(data_get($document->customer_snapshot, 'country'))
            && ! $document->collect_before_invoice && ! $document->is_acceptance_invoice
            && $date->year === $issue->year && $date->quarter === $issue->quarter && ! $date->isAfter(today())
            && ! $document->payments->contains(fn ($payment) => $payment->paid_at->lt($date))
            && $document->lines->isNotEmpty() && ! $document->lines->contains(fn ($line) => ! in_array((float) $line->tax_percent, [4.0, 10.0, 21.0], true));
    }

    public function save(SalesDocument $document, array $data, int $userId): void
    {
        abort_if(CompanyProfile::count() > 1, 409);
        DB::transaction(function () use ($document, $data, $userId) {
            // Match receipt cancellation and the documentary review lock order: source document, then fiscal year.
            $document = SalesDocument::lockForUpdate()->findOrFail($document->id);
            $issueDate = $document->issue_date?->toDateString();
            $year = $issueDate ? FiscalYear::whereDate('starts_on', '<=', $issueDate)->whereDate('ends_on', '>=', $issueDate)->lockForUpdate()->first() : null;
            if (! $year || $year->status !== 'open') {
                $this->fail('El ejercicio de la factura debe estar abierto.');
            }
            if (! hash_equals($this->fingerprint($document), $data['revision'])) {
                $this->fail('La evidencia ha cambiado. Recargue la página.');
            }
            $date = CarbonImmutable::parse($data['accrued_on']);
            $issue = CarbonImmutable::parse($issueDate);
            if (! $this->ordinary($document, $date)) {
                $this->fail('El documento requiere una revisión fiscal especializada fuera de este alcance.');
            }
            $start = $issue->startOfQuarter();
            $end = $issue->endOfQuarter();
            if ($start->toDateString() < $year->starts_on->toDateString() || $end->toDateString() > $year->ends_on->toDateString()) {
                $this->fail('El periodo no pertenece íntegramente al ejercicio abierto.');
            }
            if (AccountingPeriod::where('year', $issue->year)->whereBetween('month', [$start->month, $end->month])->where('status', 'closed')->exists()
                || TaxReturn::where('tax_type', 'vat')->whereIn('status', ['prepared', 'filed'])->whereDate('period_from', '<=', $end)->whereDate('period_to', '>=', $start)->exists()) {
                $this->fail('El periodo está protegido por un cierre o liquidación.');
            }
            $snapshot = $this->evidence($document);
            IssuedFiscalReview::create(['sales_document_id' => $document->id, 'reviewed_by' => $userId,
                'operation_class' => 'domestic_standard', 'accrued_on' => $date->toDateString(),
                'source_reference' => $data['source_reference'], 'reason' => $data['reason'],
                'evidence_fingerprint' => hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR)),
                'evidence_snapshot' => [...$snapshot, 'confirmation' => ['domestic_standard' => true, 'accrual_and_location_reviewed' => true, 'no_advance_or_rectification' => true]]]);
        });
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['review' => $message]);
    }
}
