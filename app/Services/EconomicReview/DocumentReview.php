<?php

namespace App\Services\EconomicReview;

use App\Http\Controllers\EconomicReviewController;
use App\Models\EconomicReview;
use App\Models\Expense;
use App\Models\JournalEntry;
use App\Models\PurchaseDocument;
use App\Models\SalesDocument;
use App\Models\SalesDocumentPayment;
use App\Models\SupplierPayment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DocumentReview
{
    private ?array $documents = null;

    public function prime($movements): void
    {
        $this->documents = [];
        foreach (EconomicReviewController::LINKS as $type => $class) {
            $ids = $movements->where('linked_type', $type)->pluck('linked_id')->filter();
            foreach ($class::whereIn('id', $ids)->get() as $model) {
                $this->documents[$type][$model->id] = $model;
            }
        }
        $sales = collect($this->documents['receipt'] ?? [])->pluck('sales_document_id');
        foreach (SalesDocument::whereIn('id', $sales)->get() as $model) {
            $this->documents['sale'][$model->id] = $model;
        }
        $payments = collect($this->documents['payment'] ?? []);
        foreach (PurchaseDocument::whereIn('id', $payments->pluck('purchase_document_id')->filter())->get() as $model) {
            $this->documents['purchase'][$model->id] = $model;
        }
        foreach (Expense::whereIn('id', $payments->pluck('expense_id')->filter())->get() as $model) {
            $this->documents['expense'][$model->id] = $model;
        }
    }

    private function find(string $type, $id)
    {
        return $this->documents !== null ? ($this->documents[$type][$id] ?? null) : EconomicReviewController::LINKS[$type]::find($id);
    }

    public function resolve(array $data): ?array
    {
        if (empty($data['linked_type']) || empty($data['linked_id'])) {
            return null;
        }
        $type = $data['linked_type'];
        $doc = $this->find($type, $data['linked_id']);
        $fail = fn () => throw ValidationException::withMessages(['linked_id' => 'Documento incompatible: comprueba tipo, dirección, instalación, moneda y estado.']);
        if (! $doc || $doc->voided_at || $doc->cancelled_at || in_array($doc->status, ['draft', 'cancelled', 'voided'])) {
            $fail();
        }
        if ($type === 'sale' && ($data['type'] !== 'in' || $doc->type !== 'invoice')) {
            $fail();
        }
        if (in_array($type, ['expense', 'purchase', 'payment']) && $data['type'] !== 'out') {
            $fail();
        }
        if ($type === 'purchase' && $doc->type !== 'supplier_invoice') {
            $fail();
        }
        if ($type === 'expense' && ! in_array($doc->type, ['invoice', 'simplified_invoice'])) {
            $fail();
        }
        if ($type === 'receipt' && $data['type'] !== 'in') {
            $fail();
        }
        $parent = $doc;
        if ($type === 'receipt') {
            $parent = $this->find('sale', $doc->sales_document_id);
        }
        if ($type === 'payment') {
            $parent = $doc->purchase_document_id ? $this->find('purchase', $doc->purchase_document_id) : $this->find('expense', $doc->expense_id);
        }
        if (! $parent || $parent->cancelled_at || in_array($parent->status, ['draft', 'cancelled', 'voided'])) {
            $fail();
        }
        if ($type === 'entry' && $doc->source) {
            $parent = $doc->source;
            if ($parent instanceof SalesDocumentPayment) {
                $parent = $this->find('sale', $parent->sales_document_id);
            } if ($parent instanceof SupplierPayment) {
                $parent = $parent->purchase_document_id ? $this->find('purchase', $parent->purchase_document_id) : $this->find('expense', $parent->expense_id);
            }
        }
        if (! empty($data['installation_id']) && (int) $parent->installation_id !== (int) $data['installation_id']) {
            $fail();
        }
        if (($parent->currency_code ?? $parent->currency ?? 'EUR') !== 'EUR') {
            $fail();
        }
        // Journal totals represent both sides of an entry. Never infer a matched cash amount.
        $amount = $type === 'entry' ? null : (string) $doc->amount;
        $date = $doc->paid_at ?? $doc->issue_date ?? $doc->expense_date ?? $doc->entry_date;
        $result = ['id' => $doc->id, 'type' => $type, 'reference' => $doc->number ?? $doc->reference ?? '#'.$doc->id, 'date' => $date?->format('Y-m-d'), 'amount' => $amount, 'status' => $doc->status ?? 'registrado', 'installation_id' => $parent->installation_id, 'party_id' => $parent->person_id ?? $parent->supplier_id, 'currency' => 'EUR', 'updated_at' => (string) $doc->updated_at, 'parent_updated_at' => (string) $parent->updated_at];
        if (($data['economic_nature'] ?? '') === 'commercial_commission') {
            $result['commission_signature'] = app(CommissionReview::class)->inspect($data)['signature'];
        }
        $result['signature'] = hash('sha256', json_encode([$result, $data['type'], number_format((float) $data['amount'], 2, '.', ''), substr((string) $data['effective_date'], 0, 10), (int) ($data['installation_id'] ?? 0), $data['third_party'], $data['document_status']]));
        $result['official_posted'] = $type === 'entry' ? ($doc->status === 'posted' && ! $doc->reversal()->exists()) : JournalEntry::whereMorphedTo('source', $doc)->where('status', 'posted')->whereDoesntHave('reversal')->exists();
        $result['difference'] = $amount === null ? null : round((float) $data['amount'] - (float) $amount, 2);

        return $result;
    }

    public function inspect(EconomicReview $m): array
    {
        try {
            $doc = $this->resolve($m->attributesToArray());
            $error = null;
        } catch (ValidationException) {
            $doc = null;
            $error = 'Vínculo incompatible o documento modificado/anulado; revisar.';
        }
        $e = $m->review_evidence ?? [];
        $valid = $doc && ($e['signature'] ?? null) === $doc['signature'];

        $commissionDiscrepancy = false;
        $documentation = $valid && isset($e['documentation']);
        $reconciliation = $valid && isset($e['reconciliation']);
        $accounting = $valid && isset($e['accounting']);
        $regularization = $valid && isset($e['regularization']) && $m->status === 'regularized';
        if ($m->economic_nature === 'commercial_commission') {
            $commission = app(CommissionReview::class)->inspect($m->attributesToArray());
            $commissionDiscrepancy = $commission['difference'] !== null && abs($commission['difference']) >= 0.01;
            $receipt = $m->method !== 'cash' || (! empty($commission['receipt_reference']) && DB::table('economic_review_attachments')->where('economic_review_id', $m->id)->exists());
            $documentation = $documentation && $receipt;
            $reconciliation = $reconciliation && $documentation && $commission['contract_valid'] && ! $commission['missing'] && ($commission['difference'] === null || abs($commission['difference']) < 0.01);
            $accounting = $accounting && $reconciliation && ! empty($commission['fiscal_reference']);
            $regularization = $regularization && $accounting;
        }

        return ['document' => $doc, 'error' => $error, 'evidence' => $e, 'valid' => (bool) $valid, 'documentation' => $documentation, 'reconciliation' => $reconciliation, 'accounting' => $accounting, 'regularization' => $regularization, 'discrepancy' => $commissionDiscrepancy || (bool) $error || ($doc && $doc['difference'] !== null && abs($doc['difference']) >= 0.01)];
    }
}
