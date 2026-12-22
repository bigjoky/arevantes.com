<?php

namespace App\Services\Tax;

use App\Models\AccountingPeriod;
use App\Models\BankReconciliation;
use App\Models\BankTransaction;
use App\Models\CompanyProfile;
use App\Models\DocumentDelivery;
use App\Models\FiscalYear;
use App\Models\IssuedFiscalEventCase;
use App\Models\IssuedFiscalEventLink;
use App\Models\IssuedFiscalEventVersion;
use App\Models\Quote;
use App\Models\SalesDocument;
use App\Models\SalesDocumentLine;
use App\Models\SalesDocumentPayment;
use App\Models\TaxReturn;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Evidence intake only: no fiscal class, accrual date, tax period, or 303 amount is derived. */
class IssuedFiscalEventEvidence
{
    private const SOURCE_TYPES = ['contract', 'receipt', 'bank', 'delivery', 'notice', 'other'];

    public function save(?IssuedFiscalEventCase $case, array $input, User $author): IssuedFiscalEventVersion
    {
        abort_if(CompanyProfile::count() > 1, 409);
        $type = $case?->event_type ?? $input['event_type'];
        abort_unless(in_array($type, IssuedFiscalEventCase::TYPES, true), 422);

        $links = $this->normalizeLinks($type, $input['links'] ?? []);
        $references = array_values($input['source_references'] ?? []);
        $details = $this->normalizeDetails($type, $input['details'] ?? []);
        $evidenceDate = $input['evidence_date'] ?? null;
        $this->validateStructure($type, $links, $details, $evidenceDate);

        return DB::transaction(function () use ($case, $type, $links, $references, $details, $evidenceDate, $input, $author) {
            $lockedCase = $case ? IssuedFiscalEventCase::query()->lockForUpdate()->findOrFail($case->id) : null;
            if ($lockedCase && $lockedCase->event_type !== $type) {
                $this->fail('The evidence type cannot change. Start a separate case.');
            }

            [$quotes, $documents, $payments, $lines, $deliveries] = $this->lockSources($links);
            $this->validateRelationships($type, $links, $quotes, $documents, $payments, $lines, $deliveries, $details);
            $sourceFacts = $this->sourceSnapshot($links, $quotes, $documents, $payments, $lines, $deliveries);
            $dates = $this->protectionDates($links, $documents, $payments, $quotes, $deliveries, $evidenceDate);
            $this->assertOpenPeriods($dates);

            $case = $lockedCase ?? IssuedFiscalEventCase::create(['event_type' => $type, 'created_by' => $author->id]);
            $versionNumber = (int) $case->versions()->max('version') + 1;
            $submitted = [
                'event_type' => $type,
                'evidence_date' => $evidenceDate,
                'source_reference' => filled($input['source_reference'] ?? null) ? trim($input['source_reference']) : null,
                'reason' => trim($input['reason']),
                'evidence_confirmed' => (bool) ($input['evidence_confirmed'] ?? false),
                'source_references' => $references,
                'details' => $details,
                'links' => $links,
            ];
            $snapshot = ['version' => 'issued-fiscal-event-evidence-v1', 'submitted' => $submitted, 'sources' => $sourceFacts];
            $version = $case->versions()->create([
                'version' => $versionNumber,
                'authored_by' => $author->id,
                'evidence_date' => $evidenceDate,
                'source_reference' => $submitted['source_reference'],
                'reason' => $submitted['reason'],
                'evidence_confirmed' => $submitted['evidence_confirmed'],
                'source_references' => $references,
                'details' => $details,
                'evidence_fingerprint' => $this->hash($snapshot),
                'evidence_snapshot' => $snapshot,
            ]);
            foreach ($links as $link) {
                IssuedFiscalEventLink::create(['version_id' => $version->id, 'role' => $link['role'], ...$link['target']]);
            }

            return $version->load(['author:id,name', 'links']);
        });
    }

    /** @return array{status:string,gaps:array<int,string>,current:bool} */
    public function state(IssuedFiscalEventVersion $version): array
    {
        $version->loadMissing('links');
        $current = $this->isCurrent($version);
        if (! $current) {
            return ['status' => 'evidence_stale', 'gaps' => ['linked_source_changed'], 'current' => false];
        }

        $snapshot = $version->evidence_snapshot;
        $submitted = $snapshot['submitted'] ?? [];
        $roles = collect($submitted['links'] ?? [])->groupBy('role');
        $gaps = [];
        if (! $version->evidence_confirmed) {
            $gaps[] = 'documentary_confirmation_missing';
        }
        if (($submitted['source_references'] ?? []) === []) {
            $gaps[] = 'source_reference_missing';
        }
        if ($version->eventCase->event_type === 'advance') {
            if ($roles->get('payment', collect())->count() !== 1) {
                $gaps[] = 'payment_link_missing';
            }
            if ($roles->get('operation_document', collect())->count() !== 1) {
                $gaps[] = 'operation_link_missing';
            }
            $allocations = data_get($submitted, 'details.allocations', []);
            $completeAllocations = collect($allocations)->isNotEmpty() && collect($allocations)->every(fn ($row) => filled($row['amount'] ?? null)
                && filled($row['currency'] ?? null) && (filled($row['line_id'] ?? null) || filled($row['reference'] ?? null)));
            if (blank(data_get($submitted, 'details.operation_description')) || ! $completeAllocations) {
                $gaps[] = 'operation_allocation_evidence_missing';
            }
        } else {
            if ($roles->get('rectification_document', collect())->count() !== 1) {
                $gaps[] = 'rectification_document_missing';
            }
            if ($roles->get('original_invoice', collect())->count() === 0) {
                $gaps[] = 'original_invoice_link_missing';
            }
            $deltas = data_get($submitted, 'details.deltas', []);
            $completeDeltas = collect($deltas)->isNotEmpty() && collect($deltas)->every(fn ($row) => filled($row['tax_rate'] ?? null)
                && filled($row['base_delta'] ?? null) && filled($row['vat_delta'] ?? null));
            if (blank(data_get($submitted, 'details.cause')) || ! $completeDeltas || blank($submitted['evidence_date'] ?? null)) {
                $gaps[] = 'cause_or_difference_evidence_missing';
            }
            if (empty(data_get($snapshot, 'sources.relationships.original_link_matches_erp'))) {
                $gaps[] = 'original_link_not_confirmed_by_erp';
            }
            if (! empty(data_get($snapshot, 'sources.relationships.additional_origins_unverified'))) {
                $gaps[] = 'multiple_originals_outside_current_erp_link';
            }
        }

        // This status describes documentary completeness only; it never means accrual or tax treatment was validated.
        return ['status' => $gaps === [] ? 'evidence_complete_unvalidated' : 'evidence_pending', 'gaps' => array_values(array_unique($gaps)), 'current' => true];
    }

    public function isCurrent(IssuedFiscalEventVersion $version): bool
    {
        $version->loadMissing('links');
        $snapshot = $version->evidence_snapshot;
        $submitted = $snapshot['submitted'] ?? [];
        $links = $submitted['links'] ?? [];
        [$quotes, $documents, $payments, $lines, $deliveries] = $this->readSources($links);
        $currentSnapshot = ['version' => 'issued-fiscal-event-evidence-v1', 'submitted' => $submitted,
            'sources' => $this->sourceSnapshot($links, $quotes, $documents, $payments, $lines, $deliveries)];

        return hash_equals($version->evidence_fingerprint, $this->hash($currentSnapshot));
    }

    /** @param array<int,int> $documentIds @return array<int,array<int,array<string,mixed>>> */
    public function statusesForDocuments(array $documentIds): array
    {
        if ($documentIds === []) {
            return [];
        }
        $latestIds = IssuedFiscalEventVersion::query()->selectRaw('max(id)')->groupBy('case_id');
        $versions = IssuedFiscalEventVersion::query()->whereIn('id', $latestIds)
            ->whereHas('links', fn ($query) => $query->whereIn('sales_document_id', $documentIds))
            ->with(['eventCase', 'links'])->get();
        $result = [];
        foreach ($versions as $version) {
            $state = $this->state($version);
            foreach ($version->links->whereNotNull('sales_document_id') as $link) {
                if (in_array($link->sales_document_id, $documentIds, true)) {
                    $result[$link->sales_document_id][] = ['case_id' => $version->case_id, 'event_type' => $version->eventCase->event_type,
                        'version' => $version->version, ...$state];
                }
            }
        }

        return $result;
    }

    private function normalizeLinks(string $type, array $input): array
    {
        $allowed = $type === 'advance'
            ? ['operation_document' => 'sales_document_id', 'payment' => 'sales_document_payment_id', 'quote' => 'quote_id', 'allocation_line' => 'sales_document_line_id', 'delivery_evidence' => 'document_delivery_id']
            : ['rectification_document' => 'sales_document_id', 'original_invoice' => 'sales_document_id', 'delivery_evidence' => 'document_delivery_id'];
        $links = [];
        foreach ($input as $item) {
            $role = $item['role'] ?? '';
            $id = filter_var($item['id'] ?? null, FILTER_VALIDATE_INT);
            if (! isset($allowed[$role]) || ! $id || $id < 1) {
                $this->fail('Every evidence link must identify a supported ERP record.');
            }
            $column = $allowed[$role];
            $links[] = ['role' => $role, 'target' => [$column => $id]];
        }
        $unique = [];
        foreach ($links as $link) {
            $key = $link['role'].':'.json_encode($link['target']);
            $unique[$key] = $link;
        }

        return array_values($unique);
    }

    private function normalizeDetails(string $type, array $details): array
    {
        if ($type === 'advance') {
            $allocations = array_map(function (array $row): array {
                return [
                    'line_id' => isset($row['line_id']) ? (int) $row['line_id'] : null,
                    'reference' => filled($row['reference'] ?? null) ? trim($row['reference']) : null,
                    'amount' => filled($row['amount'] ?? null) ? (string) $row['amount'] : null,
                    'currency' => filled($row['currency'] ?? null) ? strtoupper(trim($row['currency'])) : null,
                    'tax_rate' => filled($row['tax_rate'] ?? null) ? (string) $row['tax_rate'] : null,
                ];
            }, $details['allocations'] ?? []);

            return ['operation_description' => filled($details['operation_description'] ?? null) ? trim($details['operation_description']) : null,
                'allocations' => $allocations];
        }

        $deltas = array_map(fn (array $row): array => [
            'tax_rate' => filled($row['tax_rate'] ?? null) ? (string) $row['tax_rate'] : null,
            'base_delta' => filled($row['base_delta'] ?? null) ? (string) $row['base_delta'] : null,
            'vat_delta' => filled($row['vat_delta'] ?? null) ? (string) $row['vat_delta'] : null,
        ], $details['deltas'] ?? []);

        return ['cause' => filled($details['cause'] ?? null) ? trim($details['cause']) : null, 'deltas' => $deltas];
    }

    private function validateStructure(string $type, array $links, array $details, ?string $evidenceDate): void
    {
        if ($evidenceDate !== null && CarbonImmutable::parse($evidenceDate)->isAfter(today())) {
            $this->fail('Evidence dates cannot be in the future.');
        }
        $byRole = collect($links)->groupBy('role');
        $maxOne = $type === 'advance' ? ['operation_document', 'payment', 'quote'] : ['rectification_document'];
        foreach ($maxOne as $role) {
            if ($byRole->get($role, collect())->count() > 1) {
                $this->fail('Only one '.$role.' link can be recorded in a version.');
            }
        }
        if ($type === 'advance') {
            $this->validateRows($details['allocations'], 'allocations');
            foreach ($details['allocations'] as $row) {
                if ($row['amount'] !== null && ! is_numeric($row['amount'])) {
                    $this->fail('Allocation amounts must be explicit numbers or left empty.');
                }
                if ($row['tax_rate'] !== null && ! is_numeric($row['tax_rate'])) {
                    $this->fail('Allocation rates must be explicit numbers or left empty.');
                }
            }
        } else {
            $this->validateRows($details['deltas'], 'deltas');
            foreach ($details['deltas'] as $row) {
                foreach (['tax_rate', 'base_delta', 'vat_delta'] as $key) {
                    if ($row[$key] !== null && ! is_numeric($row[$key])) {
                        $this->fail('Rectification differences must be explicit signed numbers or left empty.');
                    }
                }
            }
        }
    }

    private function validateRows(array $rows, string $key): void
    {
        if (count($rows) > 50) {
            $this->fail('A version can include at most 50 '.$key.' rows.');
        }
    }

    private function lockSources(array $links): array
    {
        $ids = ['sales_document_id' => [], 'sales_document_payment_id' => [], 'quote_id' => [], 'sales_document_line_id' => [], 'document_delivery_id' => []];
        foreach ($links as $link) {
            foreach ($link['target'] as $column => $id) {
                $ids[$column][] = $id;
            }
        }
        $ids['sales_document_id'] = [...$ids['sales_document_id'], ...SalesDocumentLine::whereIn('id', $ids['sales_document_line_id'])->pluck('sales_document_id')->all(),
            ...SalesDocumentPayment::withoutGlobalScope('active_customer_payment')->whereIn('id', $ids['sales_document_payment_id'])->pluck('sales_document_id')->all(),
            ...DocumentDelivery::whereIn('id', $ids['document_delivery_id'])->pluck('sales_document_id')->filter()->all()];
        $ids['sales_document_id'] = [...$ids['sales_document_id'], ...SalesDocument::whereIn('id', collect($links)->where('role', 'rectification_document')->map(fn ($link) => $link['target']['sales_document_id']))->whereNotNull('source_document_id')->pluck('source_document_id')->all()];
        $ids['quote_id'] = [...$ids['quote_id'], ...SalesDocument::whereIn('id', $ids['sales_document_id'])->pluck('quote_id')->filter()->all(),
            ...DocumentDelivery::whereIn('id', $ids['document_delivery_id'])->pluck('quote_id')->filter()->all()];
        foreach ($ids as $key => $values) {
            $ids[$key] = array_values(array_unique(array_map('intval', $values)));
            sort($ids[$key]);
        }

        $quotes = Quote::whereIn('id', $ids['quote_id'])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $documents = SalesDocument::whereIn('id', $ids['sales_document_id'])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $payments = SalesDocumentPayment::withoutGlobalScope('active_customer_payment')->whereIn('id', $ids['sales_document_payment_id'])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $lines = SalesDocumentLine::whereIn('id', $ids['sales_document_line_id'])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $deliveries = DocumentDelivery::whereIn('id', $ids['document_delivery_id'])->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        foreach (['quote_id' => $quotes, 'sales_document_id' => $documents, 'sales_document_payment_id' => $payments,
            'sales_document_line_id' => $lines, 'document_delivery_id' => $deliveries] as $column => $records) {
            $expected = count($ids[$column]);
            if ($records->count() !== $expected) {
                $this->fail('A linked ERP record no longer exists. Reload the evidence form.');
            }
        }

        return [$quotes, $documents, $payments, $lines, $deliveries];
    }

    private function validateRelationships(string $type, array $links, $quotes, $documents, $payments, $lines, $deliveries, array $details): void
    {
        $byRole = collect($links)->groupBy('role');
        if ($type === 'advance') {
            $operationLink = $byRole->get('operation_document', collect())->first();
            $paymentLink = $byRole->get('payment', collect())->first();
            if ($operationLink && ! in_array($documents[$operationLink['target']['sales_document_id']]->type, ['invoice', 'order', 'delivery_note'], true)) {
                $this->fail('The linked operation must be an invoice, order, or delivery document.');
            }
            if ($paymentLink && $operationLink && $payments[$paymentLink['target']['sales_document_payment_id']]->sales_document_id !== $operationLink['target']['sales_document_id']) {
                $this->fail('The receipt must be linked to the selected invoice or draft.');
            }
            $quoteLink = $byRole->get('quote', collect())->first();
            if ($quoteLink && $operationLink && $documents[$operationLink['target']['sales_document_id']]->quote_id !== $quoteLink['target']['quote_id']) {
                $this->fail('The selected quote does not belong to the linked operation document.');
            }
            foreach ($byRole->get('allocation_line', collect()) as $link) {
                $line = $lines[$link['target']['sales_document_line_id']];
                if (! $operationLink || $line->sales_document_id !== $operationLink['target']['sales_document_id']) {
                    $this->fail('Every allocation line must belong to the selected operation document.');
                }
            }
            foreach ($details['allocations'] as $allocation) {
                if ($allocation['line_id'] !== null && (! $operationLink || ! $byRole->get('allocation_line', collect())->contains(fn ($link) => $link['target']['sales_document_line_id'] === $allocation['line_id']))) {
                    $this->fail('Allocation line IDs must also be linked as evidence.');
                }
            }
        } else {
            $creditLink = $byRole->get('rectification_document', collect())->first();
            if ($creditLink && $documents[$creditLink['target']['sales_document_id']]->type !== 'credit_note') {
                $this->fail('A rectification evidence case must link a credit note document.');
            }
            $origins = $byRole->get('original_invoice', collect());
            foreach ($origins as $origin) {
                $document = $documents[$origin['target']['sales_document_id']];
                if ($document->type !== 'invoice' || ! $document->locked_at) {
                    $this->fail('Original document links must point to locked invoices.');
                }
            }
            foreach ($byRole->get('delivery_evidence', collect()) as $deliveryLink) {
                $delivery = $deliveries[$deliveryLink['target']['document_delivery_id']];
                if ($creditLink && $delivery->sales_document_id !== $creditLink['target']['sales_document_id']) {
                    $this->fail('A delivery record must belong to the linked rectification document.');
                }
            }
        }
    }

    private function sourceSnapshot(array $links, $quotes, $documents, $payments, $lines, $deliveries): array
    {
        $sources = [];
        $relationships = ['original_link_matches_erp' => false, 'additional_origins_unverified' => false];
        foreach ($links as $link) {
            $role = $link['role'];
            $target = $link['target'];
            if (isset($target['sales_document_id'])) {
                $document = $documents[$target['sales_document_id']];
                $document->loadMissing('lines');
                $sources[] = ['role' => $role, 'type' => 'sales_document', 'id' => $document->id,
                    'record' => $document->only(['id', 'type', 'number', 'status', 'issue_date', 'due_date', 'locked_at', 'source_document_id', 'quote_id', 'issuer_snapshot', 'customer_snapshot', 'subtotal', 'discount_amount', 'tax_amount', 'amount', 'billing_percentage', 'billing_sequence', 'billing_label', 'collect_before_invoice', 'is_acceptance_invoice', 'notes']),
                    'lines' => $document->lines->map->only(['id', 'source_line_id', 'position', 'description', 'quantity', 'unit_price', 'discount_percent', 'subtotal', 'discount_amount', 'tax_percent', 'tax_amount', 'total'])->all()];
                if ($role === 'rectification_document') {
                    $originIds = collect($links)->where('role', 'original_invoice')->map(fn ($item) => $item['target']['sales_document_id']);
                    $relationships['original_link_matches_erp'] = $originIds->contains($document->source_document_id);
                    $relationships['additional_origins_unverified'] = $originIds->count() > 1;
                    if ($document->source_document_id && $documents->has($document->source_document_id)) {
                        $origin = $documents[$document->source_document_id];
                        $origin->loadMissing('lines');
                        $sources[] = ['role' => 'erp_source_document', 'type' => 'sales_document', 'id' => $origin->id,
                            'record' => $origin->only(['id', 'type', 'number', 'status', 'issue_date', 'locked_at', 'source_document_id', 'subtotal', 'discount_amount', 'tax_amount', 'amount']),
                            'lines' => $origin->lines->map->only(['id', 'position', 'description', 'quantity', 'subtotal', 'discount_amount', 'tax_percent', 'tax_amount', 'total'])->all()];
                    }
                }
            } elseif (isset($target['sales_document_payment_id'])) {
                $payment = $payments[$target['sales_document_payment_id']];
                $reconciliations = BankReconciliation::withoutGlobalScope('active_bank_reconciliation')
                    ->with('transaction:id,bank_account_id,booked_on,value_on,amount,currency,reference,description,status')
                    ->where('sales_document_payment_id', $payment->id)->orderBy('id')->get();
                $originTransaction = $payment->origin_bank_transaction_id
                    ? BankTransaction::whereKey($payment->origin_bank_transaction_id)->first() : null;
                $sources[] = ['role' => $role, 'type' => 'sales_document_payment', 'id' => $payment->id,
                    'record' => [...$payment->only(['id', 'sales_document_id', 'paid_at', 'amount', 'method', 'reference', 'notes', 'origin_bank_transaction_id', 'voided_at', 'voided_by', 'void_reason', 'reversal_entry_id']),
                        'reconciliations' => $reconciliations->map(fn ($item) => [...$item->only(['id', 'bank_transaction_id', 'allocated_amount', 'method', 'reconciled_at', 'reversed_at', 'reversal_reason']),
                            'transaction' => $item->transaction?->only(['id', 'booked_on', 'value_on', 'amount', 'currency', 'reference', 'status'])])->all(),
                        'origin_bank_transaction' => $originTransaction?->only(['id', 'booked_on', 'value_on', 'amount', 'currency', 'reference', 'description', 'status']),
                        'accounting_entry' => $payment->accountingEntry?->only(['id', 'entry_date', 'status'])]];
            } elseif (isset($target['quote_id'])) {
                $quote = $quotes[$target['quote_id']];
                $quote->loadMissing('lines');
                $sources[] = ['role' => $role, 'type' => 'quote', 'id' => $quote->id,
                    'record' => $quote->only(['id', 'number', 'status', 'approval_status', 'issue_date', 'accepted_at', 'financial_status', 'acceptance_payment_percentage', 'amount', 'subtotal', 'discount_amount', 'tax_amount', 'customer_snapshot', 'notes']),
                    'lines' => $quote->lines->map->only(['id', 'position', 'description', 'quantity', 'unit_price', 'discount_percent', 'tax_percent', 'subtotal', 'discount_amount', 'tax_amount', 'total'])->all()];
            } elseif (isset($target['sales_document_line_id'])) {
                $line = $lines[$target['sales_document_line_id']];
                $sources[] = ['role' => $role, 'type' => 'sales_document_line', 'id' => $line->id,
                    'record' => $line->only(['id', 'sales_document_id', 'source_line_id', 'position', 'description', 'quantity', 'unit_price', 'discount_percent', 'subtotal', 'discount_amount', 'tax_percent', 'tax_amount', 'total'])];
            } else {
                $delivery = $deliveries[$target['document_delivery_id']];
                $sources[] = ['role' => $role, 'type' => 'document_delivery', 'id' => $delivery->id,
                    'record' => $delivery->only(['id', 'quote_id', 'sales_document_id', 'status', 'document_version', 'document_hash', 'sent_at', 'first_viewed_at', 'responded_at', 'revoked_at'])];
            }
        }
        usort($sources, fn ($a, $b) => [$a['role'], $a['type'], $a['id']] <=> [$b['role'], $b['type'], $b['id']]);

        return ['links' => $sources, 'relationships' => $relationships];
    }

    private function readSources(array $links): array
    {
        $ids = ['sales_document_id' => [], 'sales_document_payment_id' => [], 'quote_id' => [], 'sales_document_line_id' => [], 'document_delivery_id' => []];
        foreach ($links as $link) {
            foreach ($link['target'] ?? [] as $column => $id) {
                if (isset($ids[$column])) {
                    $ids[$column][] = (int) $id;
                }
            }
        }
        if (collect($links)->isEmpty()) {
            return [collect(), collect(), collect(), collect(), collect()];
        }
        $ids['sales_document_id'] = [...$ids['sales_document_id'], ...SalesDocumentLine::whereIn('id', $ids['sales_document_line_id'])->pluck('sales_document_id')->all(),
            ...SalesDocumentPayment::withoutGlobalScope('active_customer_payment')->whereIn('id', $ids['sales_document_payment_id'])->pluck('sales_document_id')->all(),
            ...DocumentDelivery::whereIn('id', $ids['document_delivery_id'])->pluck('sales_document_id')->filter()->all()];
        $ids['sales_document_id'] = [...$ids['sales_document_id'], ...SalesDocument::whereIn('id', collect($links)->where('role', 'rectification_document')->map(fn ($link) => $link['target']['sales_document_id']))->whereNotNull('source_document_id')->pluck('source_document_id')->all()];
        $ids['quote_id'] = [...$ids['quote_id'], ...SalesDocument::whereIn('id', $ids['sales_document_id'])->pluck('quote_id')->filter()->all(),
            ...DocumentDelivery::whereIn('id', $ids['document_delivery_id'])->pluck('quote_id')->filter()->all()];

        return [Quote::whereIn('id', array_unique($ids['quote_id']))->get()->keyBy('id'),
            SalesDocument::whereIn('id', array_unique($ids['sales_document_id']))->get()->keyBy('id'),
            SalesDocumentPayment::withoutGlobalScope('active_customer_payment')->whereIn('id', $ids['sales_document_payment_id'])->get()->keyBy('id'),
            SalesDocumentLine::whereIn('id', $ids['sales_document_line_id'])->get()->keyBy('id'),
            DocumentDelivery::whereIn('id', $ids['document_delivery_id'])->get()->keyBy('id')];
    }

    private function protectionDates(array $links, $documents, $payments, $quotes, $deliveries, ?string $evidenceDate): array
    {
        // Evidence dates are used only to enforce the historical-period write lock; they never set tax accrual/period.
        $dates = $evidenceDate ? [$evidenceDate] : [];
        foreach ($documents as $document) {
            $dates[] = $document->issue_date?->toDateString();
        }
        foreach ($payments as $payment) {
            $dates[] = $payment->paid_at?->toDateString();
        }
        foreach ($quotes as $quote) {
            $dates[] = $quote->accepted_at?->toDateString() ?? $quote->issue_date?->toDateString();
        }
        foreach ($deliveries as $delivery) {
            $dates[] = $delivery->sent_at?->toDateString();
        }

        return array_values(array_unique(array_filter($dates)));
    }

    private function assertOpenPeriods(array $dates): void
    {
        $years = collect($dates)->map(fn ($date) => CarbonImmutable::parse($date)->year)->unique()->sort()->values();
        foreach ($years as $yearNumber) {
            $year = FiscalYear::whereDate('starts_on', '<=', $yearNumber.'-12-31')->whereDate('ends_on', '>=', $yearNumber.'-01-01')->lockForUpdate()->first();
            if (! $year || $year->status !== 'open') {
                $this->fail('Evidence related to a closed or unavailable fiscal year cannot be revised.');
            }
        }
        foreach ($dates as $rawDate) {
            $date = CarbonImmutable::parse($rawDate);
            $start = $date->startOfQuarter();
            $end = $date->endOfQuarter();
            if (AccountingPeriod::where(['year' => $date->year, 'month' => $date->month, 'status' => 'closed'])->exists()
                || TaxReturn::where('tax_type', 'vat')->whereIn('status', ['prepared', 'filed'])
                    ->whereDate('period_from', '<=', $end)->whereDate('period_to', '>=', $start)->exists()) {
                $this->fail('Evidence related to a closed period or protected VAT return cannot be revised.');
            }
        }
    }

    private function hash(array $snapshot): string
    {
        return hash('sha256', json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['evidence' => $message]);
    }
}
