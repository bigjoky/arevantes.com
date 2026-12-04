<?php

namespace App\Http\Controllers;

use App\Models\CommercialAgreement;
use App\Models\CommercialAgreementException;
use App\Models\CommercialAgreementVersion;
use App\Models\Installation;
use App\Models\Opportunity;
use App\Models\SalesDocument;
use App\Models\User;
use App\Services\Commercial\AgreementWorkflow;
use App\Services\Commercial\AssignmentWorkflow;
use App\Services\Commercial\ExceptionWorkflow;
use App\Services\Commercial\SavedAgreementSimulation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class CommercialAgreementController extends Controller
{
    private function authorizeView(User $actor, User $commercial): void
    {
        abort_unless($commercial->role === 'commercial' && $actor->can('view-commercial-sensitive-amounts') && ($actor->is($commercial) ? $actor->can('view-own-commercial-agreements') : $actor->can('view-other-commercial-agreements')), 403);
        abort_unless(Schema::hasTable('commercial_agreement_versions'), 503, 'Los acuerdos comerciales todavía no están disponibles.');
    }

    public function index(Request $request, User $commercial, SavedAgreementSimulation $simulation): Response
    {
        $actor = $request->user();
        $this->authorizeView($actor, $commercial);
        $agreement = CommercialAgreement::where('commercial_user_id', $commercial->id)->where('scope', 'all')->first();
        $versions = ($agreement?->versions()->orderByDesc('version')->get(['id', 'version', 'revision', 'status', 'effective_from', 'effective_until', 'conditions', 'reason', 'notes', 'created_by', 'approved_by', 'approved_at']) ?? collect())->map(fn ($version) => [...$version->toArray(), 'effective_from' => $version->effective_from->toDateString(), 'effective_until' => $version->effective_until?->toDateString()]);
        $approvedDates = $versions->where('status', 'approved')->pluck('effective_from')->sort()->values();
        $versions = $versions->map(function ($version) use ($approvedDates) {
            $version['superseded_at'] = $version['status'] === 'approved' ? $approvedDates->first(fn ($date) => $date > $version['effective_from']) : null;

            return $version;
        });
        $decisions = $agreement ? DB::table('commercial_agreement_decisions')->whereIn('version_id', $versions->pluck('id'))->join('users', 'users.id', '=', 'commercial_agreement_decisions.actor_id')->orderByDesc('commercial_agreement_decisions.id')->get(['commercial_agreement_decisions.version_id', 'commercial_agreement_decisions.decision', 'commercial_agreement_decisions.reason', 'commercial_agreement_decisions.created_at', 'users.name as actor']) : collect();
        $canAssign = $actor->can('manage-commercial-assignments') && $actor->can('view-other-commercial-agreements') && $actor->can('view-commercial-people');
        $canSimulate = $actor->can('simulate-commercial-commissions') && $actor->can('view-finance') && $actor->can('manage-installations');
        $exceptionsAvailable = Schema::hasTable('commercial_agreement_exceptions');
        $visibleExceptionScopes = ['all', ...($actor->can('view-installations') ? ['installation'] : []), ...($actor->can('manage-customers') ? ['opportunity'] : [])];
        $exceptions = $exceptionsAvailable ? CommercialAgreementException::whereIn('agreement_version_id', $versions->pluck('id'))->whereIn('scope_type', $visibleExceptionScopes)->orderByDesc('id')->get()->map(fn ($item) => [...$item->only(['id', 'agreement_version_id', 'scope_type', 'scope_id', 'priority', 'conditions', 'status', 'revision', 'reason']), 'effective_from' => $item->effective_from->toDateString(), 'effective_until' => $item->effective_until?->toDateString()]) : collect();
        $targetTypes = array_filter(['opportunity' => $actor->can('manage-customers'), 'installation' => $actor->can('view-installations')]);
        $assignments = ($canAssign || $canSimulate) ? DB::table('commercial_assignment_versions as v')->join('commercial_assignment_groups as g', 'g.id', '=', 'v.group_id')->whereIn('g.target_type', array_keys($targetTypes))->whereExists(fn ($q) => $q->selectRaw('1')->from('commercial_assignment_members as m')->whereColumn('m.assignment_version_id', 'v.id')->where('m.commercial_user_id', $commercial->id))->orderByDesc('v.id')->limit(100)->get(['v.id', 'v.version', 'v.status', 'v.effective_from', 'v.commission_mode', 'v.pool_commercial_user_id', 'g.target_type', 'g.target_id', ...($canAssign ? ['v.reason'] : [])]) : collect();
        $confirmed = $assignments->where('status', 'confirmed');
        $invoiceOptions = $canSimulate ? SalesDocument::query()->where('type', 'invoice')->whereIn('status', ['issued', 'partial', 'paid', 'overdue'])->whereNotNull('issued_at')->whereNotNull('locked_at')->where(function ($query) use ($confirmed) {
            $query->whereIn('installation_id', $confirmed->where('target_type', 'installation')->pluck('target_id')->all())
                ->orWhereHas('quote', fn ($quote) => $quote->whereIn('opportunity_id', $confirmed->where('target_type', 'opportunity')->pluck('target_id')->all()));
        })->orderByDesc('id')->limit(100)->get(['id', 'number']) : [];
        $result = null;
        if ($request->hasAny(['simulation_assignment', 'simulation_invoice', 'simulation_date'])) {
            abort_unless($canSimulate, 403);
            $input = $request->validate(['simulation_assignment' => 'required|integer|min:1', 'simulation_invoice' => 'required|integer|min:1', 'simulation_date' => 'required|date_format:Y-m-d']);
            $result = $simulation->calculate($actor, $commercial, (int) $input['simulation_assignment'], (int) $input['simulation_invoice'], $input['simulation_date']);
        }

        return Inertia::render('commercial-people/agreements', [
            'commercial' => $commercial->only(['id', 'name']),
            'versions' => $versions,
            'decisions' => $decisions,
            'permissions' => ['edit' => $actor->can('edit-commercial-agreements'), 'approve' => $actor->can('approve-commercial-agreements'), 'assign' => $canAssign, 'simulate' => $canSimulate],
            'simulation' => $result,
            'exceptions' => $exceptions,
            'exceptionsAvailable' => $exceptionsAvailable,
            'exceptionDecisions' => $exceptionsAvailable ? DB::table('commercial_exception_decisions as d')->join('users as u', 'u.id', '=', 'd.actor_id')->whereIn('d.exception_id', $exceptions->pluck('id'))->orderByDesc('d.id')->get(['d.exception_id', 'd.decision', 'd.reason', 'd.created_at', 'u.name as actor']) : [],
            'simulationInvoices' => $invoiceOptions,
            'assignments' => $assignments,
            'assignmentMembers' => $canAssign ? DB::table('commercial_assignment_members as m')->join('users as u', 'u.id', '=', 'm.commercial_user_id')->whereIn('m.assignment_version_id', $assignments->pluck('id'))->get(['m.assignment_version_id', 'm.share', 'u.name']) : [],
            'assignmentOptions' => $canAssign ? [
                'commercials' => User::where('role', 'commercial')->orderBy('name')->limit(100)->get(['id', 'name']),
                'opportunities' => $actor->can('manage-customers') ? Opportunity::orderByDesc('id')->limit(100)->get(['id', 'title']) : [],
                'installations' => $actor->can('view-installations') ? Installation::orderByDesc('id')->limit(100)->get(['id', 'project_reference', 'site_name']) : [],
            ] : null,
        ]);
    }

    public function storeException(Request $request, User $commercial, CommercialAgreementVersion $version, ExceptionWorkflow $workflow): RedirectResponse
    {
        $this->authorizeVersion($request->user(), $commercial, $version);
        $data = $this->validatedConditions($request);
        $scope = $request->validate(['scope_type' => 'required|in:all,opportunity,installation', 'scope_id' => 'nullable|integer|min:1', 'priority' => 'required|integer|min:1|max:1000']);
        if ($scope['scope_type'] === 'installation') {
            abort_unless($request->user()->can('view-installations'), 403);
        } elseif ($scope['scope_type'] === 'opportunity') {
            abort_unless($request->user()->can('manage-customers'), 403);
        }
        $workflow->draft($request->user(), $version, $scope['scope_type'], isset($scope['scope_id']) ? (int) $scope['scope_id'] : null, (int) $scope['priority'], $data['effective_from'], $data['effective_until'] ?? null, $data['conditions'], $data['reason']);

        return back();
    }

    public function approveException(Request $request, User $commercial, CommercialAgreementVersion $version, CommercialAgreementException $exception, ExceptionWorkflow $workflow): RedirectResponse
    {
        $this->authorizeVersion($request->user(), $commercial, $version);
        abort_unless($exception->agreement_version_id === $version->id, 404);
        $data = $request->validate(['reason' => 'required|string|min:10|max:2000', 'revision' => 'required|integer|min:0']);
        $workflow->approve($request->user(), $exception, $data['reason'], (int) $data['revision']);

        return back();
    }

    public function submitException(Request $request, User $commercial, CommercialAgreementVersion $version, CommercialAgreementException $exception, ExceptionWorkflow $workflow): RedirectResponse
    {
        $this->authorizeVersion($request->user(), $commercial, $version);
        abort_unless($exception->agreement_version_id === $version->id, 404);
        $data = $request->validate(['reason' => 'required|string|min:10|max:2000', 'revision' => 'required|integer|min:0']);
        $workflow->submit($request->user(), $exception, $data['reason'], (int) $data['revision']);

        return back();
    }

    public function rejectException(Request $request, User $commercial, CommercialAgreementVersion $version, CommercialAgreementException $exception, ExceptionWorkflow $workflow): RedirectResponse
    {
        $this->authorizeVersion($request->user(), $commercial, $version);
        abort_unless($exception->agreement_version_id === $version->id, 404);
        $data = $request->validate(['reason' => 'required|string|min:10|max:2000', 'revision' => 'required|integer|min:0', 'confirmed' => 'accepted']);
        $workflow->reject($request->user(), $exception, $data['reason'], (int) $data['revision']);

        return back();
    }

    public function assign(Request $request, User $commercial, AssignmentWorkflow $workflow): RedirectResponse
    {
        $this->authorizeView($request->user(), $commercial);
        abort_unless($request->user()->can('manage-commercial-assignments') && $request->user()->can('view-other-commercial-agreements') && $request->user()->can('view-commercial-people'), 403);
        $data = $request->validate([
            'commission_mode' => 'required|in:pool,individual', 'pool_commercial_user_id' => 'nullable|integer|min:1',
            'target_type' => 'required|in:opportunity,installation', 'target_id' => 'required|integer|min:1',
            'effective_from' => 'required|date_format:Y-m-d', 'reason' => 'required|string|min:10|max:2000',
            'members' => 'required|array|min:1|max:100', 'members.*' => 'required|array:commercial_user_id,share',
            'members.*.commercial_user_id' => 'required|integer|distinct', 'members.*.share' => ['required', 'regex:/^\d{1,3}(?:\.\d{1,4})?$/'],
        ]);
        abort_unless($data['target_type'] === 'opportunity' ? $request->user()->can('manage-customers') : $request->user()->can('view-installations'), 403);
        $members = collect($data['members'])->map(fn ($member) => ['commercial_user_id' => (int) $member['commercial_user_id'], 'share' => (string) $member['share']])->all();
        abort_unless(collect($members)->contains('commercial_user_id', $commercial->id), 422);
        $workflow->draft($request->user(), $data['target_type'], (int) $data['target_id'], $data['effective_from'], $data['reason'], $members, $data['commission_mode'], isset($data['pool_commercial_user_id']) ? (int) $data['pool_commercial_user_id'] : null);

        return back();
    }

    public function confirmAssignment(Request $request, User $commercial, int $assignment, AssignmentWorkflow $workflow): RedirectResponse
    {
        $this->authorizeView($request->user(), $commercial);
        abort_unless($request->user()->can('manage-commercial-assignments') && $request->user()->can('view-other-commercial-agreements') && $request->user()->can('view-commercial-people'), 403);
        $targetType = DB::table('commercial_assignment_members as m')->join('commercial_assignment_versions as v', 'v.id', '=', 'm.assignment_version_id')->join('commercial_assignment_groups as g', 'g.id', '=', 'v.group_id')->where('m.assignment_version_id', $assignment)->where('m.commercial_user_id', $commercial->id)->value('g.target_type');
        abort_unless($targetType, 404);
        abort_unless($targetType === 'opportunity' ? $request->user()->can('manage-customers') : $request->user()->can('view-installations'), 403);
        $workflow->confirm($request->user(), $assignment);

        return back();
    }

    public function store(Request $request, User $commercial, AgreementWorkflow $workflow): RedirectResponse
    {
        $this->authorizeView($request->user(), $commercial);
        $data = $this->validatedConditions($request);
        $workflow->draft($request->user(), $commercial, 'all', $data['conditions'], $data['effective_from'], $data['effective_until'] ?? null, $data['reason'], $data['notes'] ?? null);

        return back();
    }

    public function update(Request $request, User $commercial, CommercialAgreementVersion $version, AgreementWorkflow $workflow): RedirectResponse
    {
        $this->authorizeVersion($request->user(), $commercial, $version);
        $data = $this->validatedConditions($request, true);
        $workflow->edit($request->user(), $version, $data['conditions'], $data['effective_from'], $data['effective_until'] ?? null, $data['reason'], $data['notes'] ?? null, (int) $data['revision']);

        return back();
    }

    public function transition(Request $request, User $commercial, CommercialAgreementVersion $version, string $action, AgreementWorkflow $workflow): RedirectResponse
    {
        $this->authorizeVersion($request->user(), $commercial, $version);
        $data = $request->validate(['reason' => 'required|string|min:10|max:2000', 'revision' => 'required|integer|min:0']);
        match ($action) {
            'submit' => $workflow->submit($request->user(), $version, $data['reason'], (int) $data['revision']),
            'approve' => $workflow->approve($request->user(), $version, $data['reason'], (int) $data['revision']),
            'reject' => $workflow->reject($request->user(), $version, $data['reason'], (int) $data['revision']),
            default => abort(404),
        };

        return back();
    }

    private function authorizeVersion(User $actor, User $commercial, CommercialAgreementVersion $version): void
    {
        $this->authorizeView($actor, $commercial);
        abort_unless($version->agreement()->where('commercial_user_id', $commercial->id)->exists(), 404);
    }

    private function validatedConditions(Request $request, bool $editing = false): array
    {
        return $request->validate([
            'revision' => $editing ? 'required|integer|min:0' : 'prohibited',
            'effective_from' => 'required|date_format:Y-m-d', 'effective_until' => 'nullable|date_format:Y-m-d|after_or_equal:effective_from',
            'reason' => 'required|string|min:10|max:2000', 'notes' => 'nullable|string|max:2000',
            'conditions' => 'required|array:type,base,rate,amount,tiers,battery,charger',
            'conditions.type' => 'required|in:fixed,percentage,progressive',
            'conditions.base' => 'required_if:conditions.type,percentage,progressive|nullable|in:issued_invoice_net',
            'conditions.rate' => ['nullable', 'regex:/^\d{1,3}(?:\.\d{1,4})?$/'],
            'conditions.amount' => ['nullable', 'regex:/^\d{1,12}(?:\.\d{1,2})?$/'],
            'conditions.battery' => ['nullable', 'regex:/^\d{1,12}(?:\.\d{1,2})?$/'],
            'conditions.charger' => ['nullable', 'regex:/^\d{1,12}(?:\.\d{1,2})?$/'],
            'conditions.tiers' => 'nullable|array|max:30',
            'conditions.tiers.*' => 'required|array:from,percent',
            'conditions.tiers.*.from' => ['required', 'regex:/^\d{1,12}(?:\.\d{1,2})?$/'],
            'conditions.tiers.*.percent' => ['required', 'regex:/^\d{1,3}(?:\.\d{1,4})?$/'],
        ]);
    }
}
