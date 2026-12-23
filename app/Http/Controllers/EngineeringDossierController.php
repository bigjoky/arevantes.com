<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ConfirmsScheduleWarnings;
use App\Models\EngineeringDossier;
use App\Models\Installation;
use App\Models\Opportunity;
use App\Services\Engineering\EngineeringDossierWorkflow;
use App\Support\BusinessLineCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class EngineeringDossierController extends Controller
{
    use ConfirmsScheduleWarnings;

    public function index(Request $request): Response
    {
        $dossiers = EngineeringDossier::query()
            ->with([
                'opportunity:id,code,title,stage',
                'installation:id,project_reference,site_name,status',
                'creator:id,name', 'updater:id,name', 'approver:id,name', 'handoverActor:id,name',
                'versions' => fn ($query) => $query->select(['id', 'engineering_dossier_id', 'version', 'fingerprint', 'change_note', 'created_by', 'created_at']),
                'versions.creator:id,name',
                'events.actor:id,name',
                'planningRequester:id,name', 'planningReviewer:id,name',
                'scheduleProposals.assignee:id,name', 'scheduleProposals.creator:id,name', 'scheduleProposals.reviewer:id,name',
            ])
            ->latest()
            ->limit(100)
            ->get();
        $dossiers->each(fn (EngineeringDossier $dossier) => $dossier->setAttribute(
            'current_fingerprint',
            $dossier->versions->firstWhere('version', $dossier->current_version)?->fingerprint,
        ));

        return Inertia::render('engineering/index', [
            'dossiers' => $dossiers,
            'opportunities' => Opportunity::query()
                ->whereNotIn('stage', ['won', 'lost'])
                ->latest()
                ->limit(200)
                ->get(['id', 'installation_id', 'code', 'title', 'stage']),
            'installations' => Installation::query()
                ->where('status', '!=', 'cancelled')
                ->latest()
                ->limit(200)
                ->get(['id', 'project_reference', 'site_name', 'service_type', 'status']),
            'canManage' => $request->user()->can('manage-installations'),
        ]);
    }

    public function store(Request $request, EngineeringDossierWorkflow $workflow): RedirectResponse
    {
        $this->normaliseTargets($request);
        $workflow->create($this->validated($request), $request->user());

        return back()->with('toast', ['type' => 'success', 'message' => __('Technical dossier created and versioned.')]);
    }

    public function update(Request $request, EngineeringDossier $engineeringDossier, EngineeringDossierWorkflow $workflow): RedirectResponse
    {
        $this->normaliseTargets($request);
        $data = $this->validated($request);
        $expectedVersion = $request->validate(['expected_version' => ['required', 'integer', 'min:1']])['expected_version'];
        $changeNote = $request->validate(['change_note' => ['required', 'string', 'min:10', 'max:1000']])['change_note'];
        $workflow->revise($engineeringDossier, $data, $expectedVersion, $changeNote, $request->user());

        return back()->with('toast', ['type' => 'success', 'message' => __('Technical dossier revised and versioned.')]);
    }

    public function transition(Request $request, EngineeringDossier $engineeringDossier, EngineeringDossierWorkflow $workflow): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['submit', 'return', 'approve', 'handover'])],
            'expected_version' => ['required', 'integer', 'min:1'],
            'expected_fingerprint' => ['nullable', 'string', 'size:64'],
            'note' => ['required', 'string', 'min:10', 'max:1000'],
        ]);
        $workflow->transition(
            $engineeringDossier,
            $data['action'],
            $data['expected_version'],
            $data['expected_fingerprint'] ?? null,
            $data['note'],
            $request->user(),
        );

        return back()->with('toast', ['type' => 'success', 'message' => __('Technical dossier status updated.')]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'opportunity_id' => ['nullable', 'integer', 'exists:opportunities,id'],
            'installation_id' => ['nullable', 'integer', 'exists:installations,id'],
            'title' => ['required', 'string', 'max:255'],
            'business_line' => ['required', Rule::in(BusinessLineCatalog::INSTALLATION_TYPES)],
            'kind' => ['required', Rule::in(['survey', 'design', 'calculation', 'technical_report'])],
            'scope' => ['required', 'string', 'max:10000'],
            'site_conditions' => ['nullable', 'string', 'max:20000'],
            'calculations' => ['nullable', 'string', 'max:30000'],
            'proposed_solution' => ['nullable', 'string', 'max:30000'],
            'risks' => ['nullable', 'string', 'max:20000'],
            'standards' => ['nullable', 'string', 'max:10000'],
            'conclusions' => ['nullable', 'string', 'max:20000'],
        ]);
    }

    public function planning(Request $request, EngineeringDossier $engineeringDossier, EngineeringDossierWorkflow $workflow): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['request', 'accept', 'decline'])],
            'expected_version' => ['required', 'integer', 'min:1'],
            'fingerprint' => ['required', 'string', 'size:64'],
            'note' => ['required', 'string', 'min:10', 'max:1000'],
        ]);
        $workflow->planning($engineeringDossier, $data['action'], $data['expected_version'], $data['fingerprint'], $data['note'], $request->user());

        return back()->with('toast', ['type' => 'success', 'message' => __('Technical planning request updated.')]);
    }

    public function schedule(Request $request, EngineeringDossier $engineeringDossier, EngineeringDossierWorkflow $workflow): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['propose', 'approve', 'decline'])],
            'expected_version' => ['required', 'integer', 'min:1'],
            'expected_proposal_id' => ['required', 'integer', 'min:0'],
            'fingerprint' => ['required', 'string', 'size:64'],
            'proposal_fingerprint' => ['nullable', 'string', 'size:64'],
            'proposed_on' => ['exclude_unless:action,propose', 'required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'assignee_id' => ['exclude_unless:action,propose', 'required', 'integer', Rule::exists('users', 'id')->whereIn('role', ['admin', 'commercial', 'technician'])],
            'estimated_hours' => ['exclude_unless:action,propose', 'required', 'numeric', 'min:0.25', 'max:24', 'multiple_of:0.25'],
            'note' => ['required', 'string', 'min:10', 'max:1000'],
        ]);
        $workflow->schedule($engineeringDossier, $data, $request->user());

        return back()->with('toast', ['type' => 'success', 'message' => __('Scheduling proposal updated.')]);
    }

    public function availability(Request $request, EngineeringDossier $engineeringDossier, EngineeringDossierWorkflow $workflow): JsonResponse
    {
        $data = $request->validate([
            'expected_version' => ['required', 'integer', 'min:1'],
            'expected_proposal_id' => ['required', 'integer', 'min:1'],
            'fingerprint' => ['required', 'string', 'size:64'],
            'proposal_fingerprint' => ['required', 'string', 'size:64'],
            'start_time' => ['required', 'date_format:H:i'],
        ]);

        return response()->json($workflow->availability($engineeringDossier, $data, $request->user()))->header('Cache-Control', 'no-store');
    }

    public function createWorkOrder(Request $request, EngineeringDossier $engineeringDossier, EngineeringDossierWorkflow $workflow): RedirectResponse
    {
        $data = $request->validate([
            'expected_version' => ['required', 'integer', 'min:1'],
            'expected_proposal_id' => ['required', 'integer', 'min:1'],
            'fingerprint' => ['required', 'string', 'size:64'],
            'proposal_fingerprint' => ['required', 'string', 'size:64'],
            'start_time' => ['required', 'date_format:H:i'],
            'note' => ['required', 'string', 'min:10', 'max:1000'],
        ]);
        $data['schedule_warning_reason'] = $this->scheduleWarningReason($request);
        $order = $this->explainingWarnings(fn () => $workflow->createWorkOrder($engineeringDossier, $data, $request->user()));

        return to_route('work-orders.show', $order)->with('toast', ['type' => 'success', 'message' => __('Work order created.')]);
    }

    private function normaliseTargets(Request $request): void
    {
        $request->merge([
            'opportunity_id' => in_array($request->input('opportunity_id'), [null, '', 'none'], true) ? null : $request->input('opportunity_id'),
            'installation_id' => in_array($request->input('installation_id'), [null, '', 'none'], true) ? null : $request->input('installation_id'),
        ]);
    }
}
