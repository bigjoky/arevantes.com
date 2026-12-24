<?php

namespace App\Http\Controllers;

use App\Models\Installation;
use App\Models\MunicipalProcedure;
use App\Models\MunicipalProcedureAttachment;
use App\Models\MunicipalSignatureRequest;
use App\Rules\SafeUpload;
use App\Services\MunicipalProcedures\AdministrativeDeadline;
use App\Services\MunicipalProcedures\MissingProcedureDocument;
use App\Services\MunicipalProcedures\MunicipalOfficialForm;
use App\Services\MunicipalProcedures\MunicipalProcedureAttachments;
use App\Services\MunicipalProcedures\MunicipalProcedureChecklist;
use App\Services\MunicipalProcedures\MunicipalProcedureDeadlines;
use App\Services\MunicipalProcedures\MunicipalProcedureFields;
use App\Services\MunicipalProcedures\MunicipalProcedurePackage;
use App\Services\MunicipalProcedures\MunicipalProcedurePdf;
use App\Services\MunicipalProcedures\MunicipalProcedureSavings;
use App\Services\MunicipalProcedures\MunicipalProcedureWorkflow;
use App\Services\MunicipalProcedures\MunicipalRequirementAnswer;
use App\Services\MunicipalProcedures\MunicipalSignatureRequests;
use App\Services\Security\AssignedRecordAccess;
use App\Support\MunicipalProcedures\MunicipalityCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MunicipalProcedureController extends Controller
{
    private const PER_PAGE = 25;

    /** Trámites de todas las instalaciones, con los plazos más próximos primero. */
    public function overview(Request $request, MunicipalityCatalog $catalog, MunicipalProcedureChecklist $checklist, MunicipalProcedureDeadlines $deadlines): Response
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['open', 'attention', 'all', ...MunicipalProcedure::STATUSES])],
            'type' => ['nullable', Rule::in(MunicipalityCatalog::TYPES)],
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $status = $filters['status'] ?? 'open';
        $search = trim($filters['q'] ?? '');
        $today = CarbonImmutable::today();

        $rows = MunicipalProcedure::query()
            ->with(['installation.customer:id,first_name,last_name,company_name,tax_id,document_number'])
            ->when(in_array($status, ['open', 'attention'], true), fn ($query) => $query->whereIn('status', ['draft', 'ready', 'submitted', 'requirement']))
            ->when(in_array($status, MunicipalProcedure::STATUSES, true), fn ($query) => $query->where('status', $status))
            ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('type', $type))
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->whereSearch('registry_number', $search)
                ->orWhereHas('installation', fn ($query) => $query->where(fn ($query) => $query
                    ->whereSearch('project_reference', $search)
                    ->orWhereSearch('site_name', $search)
                    ->orWhereSearch('site_address_line_1', $search)))))
            ->latest('updated_at')
            ->get()
            ->map(fn (MunicipalProcedure $procedure) => ['procedure' => $procedure, 'deadline' => $deadlines->for($procedure, $today)])
            ->when($status === 'attention', fn ($rows) => $rows->filter(fn (array $row) => ($row['deadline']['severity'] ?? 'neutral') !== 'neutral'))
            ->sortBy(fn (array $row) => $row['deadline']['date'] ?? '9999-12-31')
            ->values();

        $page = (int) ($filters['page'] ?? 1);
        $visible = $rows->forPage($page, self::PER_PAGE);
        $visible->pluck('procedure')->each->load('attachments');

        return Inertia::render('municipal-procedures/index', [
            'procedures' => (new LengthAwarePaginator($visible->map(function (array $row) use ($catalog, $checklist, $today): array {
                $procedure = $row['procedure'];
                $items = collect($checklist->for($procedure, $today));

                return [
                    'id' => $procedure->id,
                    'label' => $catalog->procedure($procedure->municipality, $procedure->type)['label'] ?? $procedure->type,
                    'municipality' => $catalog->municipality($procedure->municipality)['name'] ?? $procedure->municipality,
                    'status' => $procedure->status,
                    'registry_number' => $procedure->registry_number,
                    'deadline' => $row['deadline'],
                    'pending' => $items->whereIn('status', ['missing', 'blocked'])->count(),
                    'documents_pending' => $items->where('status', 'manual')->count(),
                    'installation' => [
                        'id' => $procedure->installation->id,
                        'reference' => $procedure->installation->project_reference ?: $procedure->installation->site_name ?: 'Instalación '.$procedure->installation_id,
                        'address' => $procedure->installation->siteSnapshot()['address'],
                    ],
                ];
            })->values(), $rows->count(), self::PER_PAGE, $page, ['path' => $request->url(), 'query' => $request->except('page')]))->toArray(),
            'filters' => ['status' => $status, 'type' => $filters['type'] ?? '', 'q' => $search],
            'types' => collect($catalog->all())->flatMap(fn (array $municipality) => collect($municipality['procedures'])->map(fn (array $procedure) => $procedure['label'])),
            'attentionCount' => $deadlines->attention($today)->count(),
        ]);
    }

    public function index(Request $request, Installation $installation, MunicipalityCatalog $catalog, MunicipalProcedureChecklist $checklist, MunicipalProcedureFields $fields, MunicipalProcedureAttachments $attachments, MunicipalProcedureDeadlines $deadlines, MunicipalOfficialForm $forms, MunicipalProcedureSavings $savings, MunicipalRequirementAnswer $answer, MunicipalSignatureRequests $signatures, AdministrativeDeadline $administrativeDeadline): Response
    {
        $installation->load('customer:id,first_name,last_name,company_name,tax_id,document_number,email');
        $procedures = $installation->municipalProcedures()
            ->with(['installation.customer', 'events.actor:id,name', 'creator:id,name', 'attachments.uploader:id,name', 'signatureRequests.sender:id,name', 'signatureRequests.attachments:id,signature_request_id,kind'])
            ->latest()
            ->get();
        $today = CarbonImmutable::today();
        $detected = $catalog->forCity($installation->site_city);

        return Inertia::render('installations/municipal-procedures', [
            'installation' => [
                'id' => $installation->id,
                'project_reference' => $installation->project_reference,
                'site_name' => $installation->site_name,
                'site_city' => $installation->site_city,
                'service_type' => $installation->service_type,
                'status' => $installation->status,
                'completed_date' => $installation->completed_date?->toDateString(),
                'cadastral_reference' => $installation->cadastral_reference,
                'customer_email' => $installation->customer?->email,
            ],
            'municipalities' => collect($catalog->all())->map(fn (array $municipality) => [
                'key' => $municipality['key'],
                'name' => $municipality['name'],
                'procedures' => collect($municipality['procedures'])->map(fn (array $procedure, string $type) => [
                    'type' => $type,
                    'label' => $procedure['label'],
                    'authority' => $procedure['authority'],
                    'official_form' => $procedure['official_form'],
                    'form_url' => $procedure['form_url'],
                    'legal_basis' => $procedure['legal_basis'],
                    'submission' => $procedure['submission'],
                    'timing' => $procedure['timing'],
                    'documents' => $procedure['documents'],
                ])->values(),
            ])->values(),
            'detectedMunicipality' => $detected,
            'fieldDefinitions' => collect(MunicipalityCatalog::TYPES)->mapWithKeys(fn (string $type) => [$type => $fields->definitions($type)]),
            'procedures' => $procedures->map(fn (MunicipalProcedure $procedure) => [
                'id' => $procedure->id,
                'municipality' => $procedure->municipality,
                'type' => $procedure->type,
                'status' => $procedure->status,
                'data' => (object) ($procedure->data ?? []),
                'registry_number' => $procedure->registry_number,
                'submitted_on' => $procedure->submitted_on?->toDateString(),
                'requirement_due_on' => $procedure->requirement_due_on?->toDateString(),
                'requirement' => $procedure->status === 'requirement' ? [
                    'notified_on' => $procedure->requirement_notified_on?->toDateString(),
                    'business_days' => $procedure->requirement_business_days,
                    'calendar' => $procedure->requirement_notified_on && $procedure->requirement_business_days
                        ? $administrativeDeadline->addBusinessDays($procedure->requirement_notified_on->toImmutable(), $procedure->requirement_business_days, $catalog->ine($procedure->municipality))
                        : null,
                    'answer' => $answer->available($procedure) ? $answer->summary($procedure) : null,
                ] : null,
                'savings' => $savings->for($procedure, $today),
                'signature_documents' => $signatures->documents($procedure),
                'signature_requests' => $procedure->signatureRequests->take(5)->map(fn (MunicipalSignatureRequest $signature) => [
                    'id' => $signature->id,
                    'channel' => $signature->channel,
                    'recipient_email' => $signature->recipient_email,
                    'status' => in_array($signature->status, MunicipalSignatureRequest::OPEN, true) && $signature->expires_at->isPast() ? 'expired' : $signature->status,
                    'documents' => $signature->documents,
                    'received' => $signature->attachments->pluck('kind')->unique()->values(),
                    'expires_at' => $signature->expires_at->toIso8601String(),
                    'created_at' => $signature->created_at?->toIso8601String(),
                    'sender' => $signature->sender?->name,
                ])->values(),
                'resolved_on' => $procedure->resolved_on?->toDateString(),
                'resolution_note' => $procedure->resolution_note,
                'created_at' => $procedure->created_at?->toIso8601String(),
                'creator' => $procedure->creator?->only(['id', 'name']),
                'checklist' => $checklist->for($procedure, $today),
                'deadline' => $deadlines->for($procedure, $today),
                'has_official_form' => $forms->available($procedure->municipality, $procedure->type),
                'has_representation_form' => $forms->representationAvailable($procedure),
                'document_kinds' => $attachments->kinds($procedure),
                'attachments' => $procedure->attachments->map(fn (MunicipalProcedureAttachment $attachment) => [
                    'id' => $attachment->id,
                    'kind' => $attachment->kind,
                    'original_name' => $attachment->original_name,
                    'size' => $attachment->size,
                    'created_at' => $attachment->created_at?->toIso8601String(),
                    'uploader' => $attachment->uploader?->name ?? ($attachment->signature_request_id ? 'Titular (enlace de firma)' : null),
                ]),
                'events' => $procedure->events->map(fn ($event) => [
                    'id' => $event->id,
                    'type' => $event->type,
                    'from_status' => $event->from_status,
                    'to_status' => $event->to_status,
                    'note' => $event->note,
                    'occurred_at' => $event->occurred_at?->toIso8601String(),
                    'actor' => $event->actor?->only(['id', 'name']),
                ]),
            ]),
            'canManage' => $request->user()->can('manage-installations') && app(AssignedRecordAccess::class)->ownsInstallation($request->user(), $installation),
        ]);
    }

    public function store(Request $request, Installation $installation, MunicipalProcedureWorkflow $workflow): RedirectResponse
    {
        $data = $request->validate([
            'municipality' => ['required', 'string', Rule::in(array_keys(app(MunicipalityCatalog::class)->all()))],
            'type' => ['required', 'string', Rule::in(MunicipalityCatalog::TYPES)],
        ]);
        $workflow->create($installation, $data['municipality'], $data['type'], $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Municipal procedure created.')]);

        return back();
    }

    public function update(Request $request, Installation $installation, MunicipalProcedure $procedure, MunicipalProcedureWorkflow $workflow, MunicipalProcedureFields $fields): RedirectResponse
    {
        $this->ensureBelongs($installation, $procedure);
        $data = $request->validate(['data' => ['required', 'array']] + $fields->rules($procedure->type));
        $workflow->update($procedure, $data['data'], $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Municipal procedure saved.')]);

        return back();
    }

    public function transition(Request $request, Installation $installation, MunicipalProcedure $procedure, MunicipalProcedureWorkflow $workflow): RedirectResponse
    {
        $this->ensureBelongs($installation, $procedure);
        $input = $request->validate([
            'action' => ['required', Rule::in(array_keys(MunicipalProcedureWorkflow::TRANSITIONS))],
            'registry_number' => ['nullable', 'string', 'max:80'],
            'submitted_on' => ['nullable', 'date', 'before_or_equal:today'],
            'requirement_notified_on' => ['nullable', 'date', 'before_or_equal:today'],
            'requirement_business_days' => ['nullable', 'integer', 'min:1', 'max:'.AdministrativeDeadline::MAX_BUSINESS_DAYS],
            'requirement_due_on' => ['nullable', 'date'],
            'resolved_on' => ['nullable', 'date', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
        $workflow->transition($procedure->load('installation'), $input['action'], $input, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Municipal procedure updated.')]);

        return back();
    }

    public function pdf(Installation $installation, MunicipalProcedure $procedure, MunicipalProcedurePdf $pdf): \Symfony\Component\HttpFoundation\Response
    {
        $this->ensureBelongs($installation, $procedure);

        return response($pdf->render($procedure), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$pdf->filename($procedure).'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function form(Installation $installation, MunicipalProcedure $procedure, MunicipalOfficialForm $forms): \Symfony\Component\HttpFoundation\Response
    {
        $this->ensureBelongs($installation, $procedure);
        abort_unless($forms->available($procedure->municipality, $procedure->type), 404);

        return response($forms->render($procedure), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$forms->filename($procedure).'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function representation(Installation $installation, MunicipalProcedure $procedure, MunicipalOfficialForm $forms): \Symfony\Component\HttpFoundation\Response
    {
        $this->ensureBelongs($installation, $procedure);
        abort_unless($forms->representationAvailable($procedure), 404);

        return response($forms->renderRepresentation($procedure), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$forms->representationFilename($procedure).'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function package(Installation $installation, MunicipalProcedure $procedure, MunicipalProcedurePackage $package): \Symfony\Component\HttpFoundation\Response
    {
        $this->ensureBelongs($installation, $procedure);
        try {
            $path = $package->build($procedure);
        } catch (MissingProcedureDocument $exception) {
            report($exception);

            Inertia::flash('toast', ['type' => 'error', 'message' => __('The package was not created: the file ":name" is not in storage. Attach it again.', ['name' => $exception->documentName])]);

            return to_route('installations.municipal-procedures.index', $installation);
        }

        return response()->download($path, $package->filename($procedure), ['Content-Type' => 'application/zip', 'Cache-Control' => 'private, no-store'])->deleteFileAfterSend();
    }

    public function requirementAnswer(Installation $installation, MunicipalProcedure $procedure, MunicipalRequirementAnswer $answer): \Symfony\Component\HttpFoundation\Response
    {
        $this->ensureBelongs($installation, $procedure);
        abort_unless($answer->available($procedure), 404);

        return response($answer->render($procedure), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$answer->filename($procedure).'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function storeSignatureRequest(Request $request, Installation $installation, MunicipalProcedure $procedure, MunicipalSignatureRequests $signatures): RedirectResponse
    {
        $this->ensureBelongs($installation, $procedure);
        $data = $request->validate([
            'channel' => ['required', Rule::in(['email', 'link'])],
            'recipient_email' => ['nullable', 'required_if:channel,email', 'email', 'max:255'],
        ]);
        $result = $signatures->create($procedure->load('installation.customer', 'attachments'), $data['channel'], $data['recipient_email'] ?? null, $request->user());

        if ($data['channel'] === 'link') {
            // El enlace en claro solo se muestra una vez, al crearlo.
            Inertia::flash('signature_link', ['procedure_id' => $procedure->id, 'url' => $result['url']]);
            Inertia::flash('toast', ['type' => 'success', 'message' => __('Signature link created. Copy it now: it will not be shown again.')]);
        } else {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('Documents sent for signature.')]);
        }

        return back();
    }

    public function revokeSignatureRequest(Request $request, Installation $installation, MunicipalProcedure $procedure, MunicipalSignatureRequest $signatureRequest, MunicipalSignatureRequests $signatures): RedirectResponse
    {
        $this->ensureBelongs($installation, $procedure);
        abort_unless($signatureRequest->municipal_procedure_id === $procedure->id, 404);
        $signatures->revoke($signatureRequest, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Signature link cancelled.')]);

        return back();
    }

    public function storeAttachment(Request $request, Installation $installation, MunicipalProcedure $procedure, MunicipalProcedureAttachments $attachments): RedirectResponse
    {
        $this->ensureBelongs($installation, $procedure);
        $data = $request->validate([
            'kind' => ['required', 'string', Rule::in(array_keys($attachments->kinds($procedure)))],
            'file' => ['required', 'file', new SafeUpload(['pdf', 'jpg', 'jpeg', 'png', 'webp'])],
        ]);
        $attachments->store($procedure, $data['file'], $data['kind'], $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Municipal procedure document added.')]);

        return back();
    }

    public function downloadAttachment(Installation $installation, MunicipalProcedure $procedure, MunicipalProcedureAttachment $attachment): StreamedResponse
    {
        $this->ensureBelongs($installation, $procedure, $attachment);
        $disk = Storage::disk(config('filesystems.private'));
        abort_unless($disk->exists($attachment->path), 404);

        return $disk->download($attachment->path, $attachment->original_name, ['Content-Type' => $attachment->mime_type, 'Cache-Control' => 'private, no-store']);
    }

    public function destroyAttachment(Request $request, Installation $installation, MunicipalProcedure $procedure, MunicipalProcedureAttachment $attachment, MunicipalProcedureAttachments $attachments): RedirectResponse
    {
        $this->ensureBelongs($installation, $procedure, $attachment);
        $attachments->delete($procedure, $attachment, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Municipal procedure document removed.')]);

        return back();
    }

    private function ensureBelongs(Installation $installation, MunicipalProcedure $procedure, ?MunicipalProcedureAttachment $attachment = null): void
    {
        abort_unless($procedure->installation_id === $installation->id, 404);
        abort_unless($attachment === null || $attachment->municipal_procedure_id === $procedure->id, 404);
    }
}
