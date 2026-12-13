<?php

namespace App\Http\Controllers;

use App\Models\Installation;
use App\Models\MunicipalProcedure;
use App\Services\MunicipalProcedures\MunicipalProcedureChecklist;
use App\Services\MunicipalProcedures\MunicipalProcedureFields;
use App\Services\MunicipalProcedures\MunicipalProcedurePdf;
use App\Services\MunicipalProcedures\MunicipalProcedureWorkflow;
use App\Support\MunicipalProcedures\MunicipalityCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class MunicipalProcedureController extends Controller
{
    public function index(Request $request, Installation $installation, MunicipalityCatalog $catalog, MunicipalProcedureChecklist $checklist, MunicipalProcedureFields $fields): Response
    {
        $installation->load('customer:id,first_name,last_name,company_name,tax_id,document_number');
        $procedures = $installation->municipalProcedures()
            ->with(['installation.customer', 'events.actor:id,name', 'creator:id,name'])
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
                'resolved_on' => $procedure->resolved_on?->toDateString(),
                'resolution_note' => $procedure->resolution_note,
                'created_at' => $procedure->created_at?->toIso8601String(),
                'creator' => $procedure->creator?->only(['id', 'name']),
                'checklist' => $checklist->for($procedure, $today),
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
            'canManage' => $request->user()->can('manage-installations'),
        ]);
    }

    public function store(Request $request, Installation $installation, MunicipalProcedureWorkflow $workflow): RedirectResponse
    {
        $data = $request->validate([
            'municipality' => ['required', 'string', Rule::in(array_keys(app(MunicipalityCatalog::class)->all()))],
            'type' => ['required', 'string', Rule::in(MunicipalityCatalog::TYPES)],
        ]);
        $workflow->create($installation, $data['municipality'], $data['type'], $request->user());

        return back()->with('toast', ['type' => 'success', 'message' => __('Municipal procedure created.')]);
    }

    public function update(Request $request, Installation $installation, MunicipalProcedure $procedure, MunicipalProcedureWorkflow $workflow, MunicipalProcedureFields $fields): RedirectResponse
    {
        $this->ensureBelongs($installation, $procedure);
        $data = $request->validate(['data' => ['required', 'array']] + $fields->rules($procedure->type));
        $workflow->update($procedure, $data['data'], $request->user());

        return back()->with('toast', ['type' => 'success', 'message' => __('Municipal procedure saved.')]);
    }

    public function transition(Request $request, Installation $installation, MunicipalProcedure $procedure, MunicipalProcedureWorkflow $workflow): RedirectResponse
    {
        $this->ensureBelongs($installation, $procedure);
        $input = $request->validate([
            'action' => ['required', Rule::in(array_keys(MunicipalProcedureWorkflow::TRANSITIONS))],
            'registry_number' => ['nullable', 'string', 'max:80'],
            'submitted_on' => ['nullable', 'date', 'before_or_equal:today'],
            'requirement_due_on' => ['nullable', 'date'],
            'resolved_on' => ['nullable', 'date', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
        $workflow->transition($procedure->load('installation'), $input['action'], $input, $request->user());

        return back()->with('toast', ['type' => 'success', 'message' => __('Municipal procedure updated.')]);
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

    private function ensureBelongs(Installation $installation, MunicipalProcedure $procedure): void
    {
        abort_unless($procedure->installation_id === $installation->id, 404);
    }
}
