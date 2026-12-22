<?php

namespace App\Http\Controllers;

use App\Models\CompanyProfile;
use App\Models\DocumentDelivery;
use App\Models\IssuedFiscalEventCase;
use App\Models\IssuedFiscalEventVersion;
use App\Models\Quote;
use App\Models\SalesDocument;
use App\Models\SalesDocumentLine;
use App\Models\SalesDocumentPayment;
use App\Services\Tax\IssuedFiscalEventEvidence;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class IssuedFiscalEventEvidenceController extends Controller
{
    public function index(Request $request, IssuedFiscalEventEvidence $service): Response
    {
        $this->authorizeAccess($request);
        abort_unless(Schema::hasTable('issued_fiscal_event_cases'), 503);

        $cases = IssuedFiscalEventCase::with(['creator:id,name', 'versions.author:id,name', 'versions.links'])->latest('id')->limit(200)->get()
            ->map(fn (IssuedFiscalEventCase $case) => $this->casePayload($case, $service));

        return Inertia::render('tax/issued-event-evidence', [
            'cases' => $cases,
            'selectedCase' => null,
            'options' => $this->options(),
        ]);
    }

    public function show(Request $request, IssuedFiscalEventCase $eventCase, IssuedFiscalEventEvidence $service): Response
    {
        $this->authorizeAccess($request);
        abort_unless(Schema::hasTable('issued_fiscal_event_cases'), 503);
        $eventCase->load(['creator:id,name', 'versions.author:id,name', 'versions.links']);
        $case = $this->casePayload($eventCase, $service);

        return Inertia::render('tax/issued-event-evidence', [
            'cases' => IssuedFiscalEventCase::with(['creator:id,name', 'versions.author:id,name', 'versions.links'])->latest('id')->limit(200)
                ->get()->map(fn (IssuedFiscalEventCase $item) => $this->casePayload($item, $service)),
            'selectedCase' => $case,
            'options' => $this->options(),
        ]);
    }

    public function store(Request $request, IssuedFiscalEventEvidence $service): RedirectResponse
    {
        $this->authorizeAccess($request);
        abort_unless(Schema::hasTable('issued_fiscal_event_cases'), 503);
        $data = $this->validated($request, null);
        $version = $service->save(null, $data, $request->user());

        return to_route('tax.issued.evidence.show', $version->case_id)->with('toast', ['type' => 'success', 'message' => 'Expediente de evidencia guardado. No clasifica la operación ni asigna periodo fiscal.']);
    }

    public function append(Request $request, IssuedFiscalEventCase $eventCase, IssuedFiscalEventEvidence $service): RedirectResponse
    {
        $this->authorizeAccess($request);
        abort_unless(Schema::hasTable('issued_fiscal_event_cases'), 503);
        $data = $this->validated($request, $eventCase->event_type);
        $version = $service->save($eventCase, $data, $request->user());

        return to_route('tax.issued.evidence.show', $version->case_id)->with('toast', ['type' => 'success', 'message' => 'Nueva versión de evidencia registrada.']);
    }

    private function authorizeAccess(Request $request): void
    {
        abort_unless($request->user()->hasRole('admin'), 403);
        abort_if(CompanyProfile::count() > 1, 409);
    }

    private function validated(Request $request, ?string $fixedType): array
    {
        $type = $fixedType ?? $request->input('event_type');
        $roles = $type === 'advance'
            ? ['operation_document', 'payment', 'quote', 'allocation_line', 'delivery_evidence']
            : ['rectification_document', 'original_invoice', 'delivery_evidence'];
        $data = $request->validate([
            ...($fixedType ? [] : ['event_type' => ['required', Rule::in(IssuedFiscalEventCase::TYPES)]]),
            'evidence_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'source_reference' => ['nullable', 'string', 'max:255'],
            'reason' => ['required', 'string', 'min:5', 'max:4000'],
            'evidence_confirmed' => ['nullable', 'boolean'],
            'links' => ['nullable', 'array', 'max:50'],
            'links.*.role' => ['required', Rule::in($roles)],
            'links.*.id' => ['required', 'integer', 'min:1'],
            'source_references' => ['nullable', 'array', 'max:20'],
            'source_references.*.kind' => ['required', Rule::in(['contract', 'receipt', 'bank', 'delivery', 'notice', 'other'])],
            'source_references.*.reference' => ['required', 'string', 'max:255'],
            'source_references.*.description' => ['nullable', 'string', 'max:500'],
            'source_references.*.dated_on' => ['nullable', 'date_format:Y-m-d'],
            'details' => ['nullable', 'array'],
            'details.operation_description' => ['nullable', 'string', 'max:2000'],
            'details.allocations' => ['nullable', 'array', 'max:50'],
            'details.allocations.*.line_id' => ['nullable', 'integer', 'min:1', 'exists:sales_document_lines,id'],
            'details.allocations.*.reference' => ['nullable', 'string', 'max:255'],
            'details.allocations.*.amount' => ['nullable', 'numeric', 'decimal:0,4'],
            'details.allocations.*.currency' => ['nullable', 'string', 'size:3'],
            'details.allocations.*.tax_rate' => ['nullable', 'numeric', 'decimal:0,4'],
            'details.cause' => ['nullable', 'string', 'max:2000'],
            'details.deltas' => ['nullable', 'array', 'max:50'],
            'details.deltas.*.tax_rate' => ['nullable', 'numeric', 'decimal:0,4'],
            'details.deltas.*.base_delta' => ['nullable', 'numeric', 'decimal:0,4'],
            'details.deltas.*.vat_delta' => ['nullable', 'numeric', 'decimal:0,4'],
        ]);
        $data['event_type'] = $fixedType ?? $data['event_type'];

        return $data;
    }

    private function casePayload(IssuedFiscalEventCase $case, IssuedFiscalEventEvidence $service): array
    {
        $versions = $case->versions;
        $latest = $versions->first();
        $state = $latest ? $service->state($latest) : ['status' => 'evidence_pending', 'gaps' => ['evidence_not_started'], 'current' => false];

        return [
            'id' => $case->id,
            'event_type' => $case->event_type,
            'created_by' => $case->creator?->name,
            'created_at' => $case->created_at?->toIso8601String(),
            ...$state,
            'latest' => $latest ? $this->versionPayload($latest) : null,
            'history' => $versions->map(fn (IssuedFiscalEventVersion $version) => $this->versionPayload($version, $service))->values(),
        ];
    }

    private function versionPayload(IssuedFiscalEventVersion $version, ?IssuedFiscalEventEvidence $service = null): array
    {
        $version->loadMissing('author:id,name', 'links');

        return [
            'id' => $version->id,
            'version' => $version->version,
            'author' => $version->author?->name,
            'author_id' => $version->authored_by,
            'created_at' => $version->created_at?->toIso8601String(),
            'evidence_date' => $version->evidence_date?->toDateString(),
            'source_reference' => $version->source_reference,
            'reason' => $version->reason,
            'evidence_confirmed' => $version->evidence_confirmed,
            'source_references' => $version->source_references,
            'details' => $version->details,
            'fingerprint' => $version->evidence_fingerprint,
            'snapshot' => $version->evidence_snapshot,
            'links' => $version->evidence_snapshot['submitted']['links'] ?? [],
            'state' => $service?->state($version),
        ];
    }

    private function options(): array
    {
        return [
            'documents' => SalesDocument::whereIn('type', ['invoice', 'credit_note', 'order', 'delivery_note'])->orderByDesc('issue_date')->limit(500)
                ->get(['id', 'type', 'number', 'status', 'issue_date', 'source_document_id', 'quote_id'])->map->only(['id', 'type', 'number', 'status', 'issue_date', 'source_document_id', 'quote_id']),
            'payments' => SalesDocumentPayment::withoutGlobalScope('active_customer_payment')->with('document:id,number,type,status')
                ->orderByDesc('paid_at')->limit(500)->get(['id', 'sales_document_id', 'paid_at', 'amount', 'method', 'voided_at'])
                ->map(fn (SalesDocumentPayment $payment) => ['id' => $payment->id, 'sales_document_id' => $payment->sales_document_id,
                    'document' => $payment->document?->number, 'paid_at' => $payment->paid_at?->toDateString(), 'amount' => (string) $payment->amount,
                    'method' => $payment->method, 'voided' => $payment->voided_at !== null]),
            'quotes' => Quote::orderByDesc('issue_date')->limit(500)->get(['id', 'number', 'status', 'issue_date'])->map->only(['id', 'number', 'status', 'issue_date']),
            'lines' => SalesDocumentLine::with('document:id,number,type,status')->orderByDesc('id')->limit(1000)->get(['id', 'sales_document_id', 'position', 'description', 'tax_percent'])
                ->map(fn ($line) => ['id' => $line->id, 'sales_document_id' => $line->sales_document_id, 'position' => $line->position,
                    'description' => $line->description, 'tax_percent' => (string) $line->tax_percent, 'document' => $line->document?->number]),
            'deliveries' => DocumentDelivery::where(fn ($query) => $query->whereNotNull('sales_document_id')->orWhereNotNull('quote_id'))
                ->orderByDesc('sent_at')->limit(500)->get(['id', 'sales_document_id', 'quote_id', 'status', 'sent_at'])->map->only(['id', 'sales_document_id', 'quote_id', 'status', 'sent_at']),
        ];
    }
}
