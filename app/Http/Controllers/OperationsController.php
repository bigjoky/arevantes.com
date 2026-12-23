<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ConfirmsScheduleWarnings;
use App\Models\CrmActivity;
use App\Models\Installation;
use App\Models\OperationalVehicle;
use App\Models\Opportunity;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Crm\LeadResponseSla;
use App\Services\Crm\OpportunitySalesCycle;
use App\Services\Operations\OperationsWorkspace;
use App\Services\Security\AssignedRecordAccess;
use App\Services\Work\InstallationWorkOrderSynchronizer;
use App\Services\Work\TechnicianSchedule;
use App\Services\Work\VehicleAvailability;
use App\Services\Work\WorkOrderFactory;
use App\Support\Time\BusinessTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class OperationsController extends Controller
{
    use ConfirmsScheduleWarnings;

    /** Tasks, calls and reminders without a slot on the calendar; administrators see the whole team's. */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['active', 'pending', 'in_progress', 'blocked', 'completed', 'cancelled', 'all'])],
            'priority' => ['nullable', Rule::in(['low', 'normal', 'high'])],
            'type' => ['nullable', Rule::in(['all', 'task', 'visit', 'reminder', 'call', 'email', 'meeting'])],
            'due' => ['nullable', Rule::in(['overdue', 'today'])],
            // Zero asks for the activities that nobody has.
            'owner' => ['nullable', 'integer', 'min:0'],
            'installation' => ['nullable', 'integer'],
            'focus' => ['nullable', 'integer'],
            'planning_request' => ['nullable', 'integer', Rule::exists('planning_scenario_requests', 'id')->where('area', 'operations')],
        ]);
        foreach (['owner', 'installation', 'focus', 'planning_request'] as $key) {
            if (isset($filters[$key])) {
                $filters[$key] = (int) $filters[$key];
            }
        }
        $filters['status'] ??= isset($filters['focus']) ? 'all' : 'active';

        $activities = CrmActivity::query()->with(['installation:id,project_reference,site_name,status', 'person:id,first_name,last_name', 'assignedUser:id,name,role', 'workOrder:id,number,status']);
        $this->scopeForUser($activities, $request);
        $this->applyFilters($activities, $filters);

        return Inertia::render('operations/tasks', [
            'activities' => $activities
                ->orderByRaw("case when status = 'blocked' then 0 when due_at is null then 2 else 1 end")
                ->orderBy('due_at')->latest('id')->paginate(25)->withQueryString(),
            'metrics' => $this->metrics($request),
            'installations' => app(OperationsWorkspace::class)->installationOptions($user),
            'vehicles' => OperationalVehicle::orderBy('name')->get(['id', 'registration', 'name', 'status']),
            'users' => app(OperationsWorkspace::class)->activityOwners($user),
            'filters' => $filters,
            'canManage' => $user->can('manage-installations'),
            'currentUserId' => $user->id,
        ]);
    }

    /** The former activities page: its week and month were calendars and the rest is the task list. */
    public function legacy(Request $request): RedirectResponse
    {
        return in_array($request->input('view'), ['week', 'month'], true)
            ? to_route('operations.calendar', $request->only(['view', 'week', 'owner']))
            : to_route('operations.tasks', $request->except(['view', 'week']));
    }

    public function store(Request $request, OpportunitySalesCycle $salesCycle, LeadResponseSla $responseSla): RedirectResponse
    {
        $this->normaliseEmptySelects($request);
        if (! $request->user()->hasRole('admin')) {
            $this->ensureOwnLinks($request, $request->user());
            if (! $request->user()->hasRole('technician') && $request->filled('assigned_user_id')) {
                abort_unless((string) $request->input('assigned_user_id') === (string) $request->user()->id, 403);
            }
        }
        $data = $this->validateActivity($request);
        if (! $request->user()->hasRole('admin')) {
            $data['assigned_user_id'] = $request->user()->id;
        }
        if ($request->user()->hasRole('technician')) {
            $data['status'] = 'pending';
        }
        $installation = filled($data['installation_id'] ?? null) ? Installation::find($data['installation_id']) : null;
        $opportunity = filled($data['opportunity_id'] ?? null) ? Opportunity::find($data['opportunity_id']) : null;
        abort_if($opportunity && in_array($opportunity->stage, ['won', 'lost'], true), 422, __('Closed opportunities cannot receive new activities.'));
        abort_if($installation?->person_id && filled($data['person_id'] ?? null) && $installation->person_id !== (int) $data['person_id'], 422, __('The installation does not belong to this customer.'));
        abort_if($opportunity && filled($data['person_id'] ?? null) && $opportunity->person_id !== (int) $data['person_id'], 422, __('The opportunity does not belong to this customer.'));
        abort_if($opportunity && $installation && $opportunity->installation_id && $opportunity->installation_id !== $installation->id, 422, __('The installation does not belong to this opportunity.'));

        $status = $data['status'] ?? 'pending';
        abort_if((! empty($data['vehicle_id']) || ! empty($data['vehicle_required'])) && ! $request->user()->can('manage-installations'), 403);
        unset($data['vehicle_change_reason'], $data['expected_updated_at']);
        $warningReason = $this->scheduleWarningReason($request);
        $this->explainingWarnings(fn () => DB::transaction(function () use ($data, $opportunity, $installation, $status, $request, $salesCycle, $responseSla, $warningReason): void {
            $withVehicle = (! empty($data['vehicle_id']) || ! empty($data['vehicle_required'])) && ! empty($data['starts_at']) && ! empty($data['due_at']);
            $warnings = $this->assertActivityAvailability($data, $withVehicle, filled($warningReason));
            $vehicles = app(VehicleAvailability::class);
            $vehicles->lockVehicles([$data['vehicle_id'] ?? null]);
            if (! in_array($status, ['completed', 'cancelled'], true) && (! empty($data['vehicle_id']) || ! empty($data['starts_at']) || ! empty($data['due_at']) || $status === 'in_progress')) {
                $vehicles->assertAvailable(isset($data['vehicle_id']) ? (int) $data['vehicle_id'] : null, $data['starts_at'] ?? null, $data['due_at'] ?? null, required: (bool) ($data['vehicle_required'] ?? false));
            }
            $activity = CrmActivity::create([
                ...$data,
                'person_id' => $data['person_id'] ?? $opportunity?->person_id ?? $installation?->person_id,
                'installation_id' => $data['installation_id'] ?? $opportunity?->installation_id,
                'status' => $status,
                'blocked_reason' => $status === 'blocked' ? ($data['blocked_reason'] ?? null) : null,
                'completed_at' => $status === 'completed' ? BusinessTime::now() : null,
                'created_by' => $request->user()->id,
            ]);
            if ($activity->vehicle_id || $activity->vehicle_required) {
                $activity->vehicleHistory()->create(['old_vehicle_id' => null, 'new_vehicle_id' => $activity->vehicle_id, 'old_assignee_id' => null, 'new_assignee_id' => $activity->assigned_user_id, 'old_start_utc' => null, 'old_end_utc' => null,
                    'new_start_utc' => $activity->starts_at?->copy()->utc(), 'new_end_utc' => $activity->due_at?->copy()->utc(), 'old_required' => false, 'new_required' => $activity->vehicle_required,
                    'reason' => __('Vehicle assigned when creating the visit.'), 'changed_by' => $request->user()->id]);
            }
            app(TechnicianSchedule::class)->recordConfirmedWarnings($activity, $warnings, (string) $warningReason, $request->user()->id);
            $responseSla->record($activity);
            if ($opportunity) {
                $salesCycle->synchronizeStage($opportunity, $request->user());
                $salesCycle->refreshScore($opportunity);
            }
        }));

        return back()->with('toast', ['type' => 'success', 'message' => __('Activity created.')]);
    }

    public function update(Request $request, CrmActivity $activity, OpportunitySalesCycle $salesCycle, LeadResponseSla $responseSla): RedirectResponse
    {
        Gate::authorize('update', $activity);
        if (! $request->user()->hasRole('admin')) {
            $this->ensureOwnActivity($activity, $request->user());
            $this->ensureOwnLinks($request, $request->user());
            abort_if($request->filled('assigned_user_id') && (string) $request->input('assigned_user_id') !== (string) $request->user()->id, 403);
        }
        abort_if($activity->work_order_id !== null, 422, __('Update linked work through its work order.'));
        $this->normaliseEmptySelects($request);

        $data = $request->user()->hasRole('technician')
            ? $request->validate([
                'status' => ['sometimes', Rule::in(['pending', 'in_progress', 'blocked', 'completed', 'cancelled'])],
                'notes' => ['sometimes', 'nullable', 'string'],
                'blocked_reason' => ['nullable', 'string', 'max:1000', 'required_if:status,blocked'],
            ])
            : $this->validateActivity($request, true);

        if (array_key_exists('status', $data)) {
            $data['completed_at'] = $data['status'] === 'completed' ? BusinessTime::now() : null;
            $data['blocked_reason'] = $data['status'] === 'blocked' ? ($data['blocked_reason'] ?? $activity->blocked_reason) : null;
        }
        $previousOpportunity = $activity->opportunity;
        $targetOpportunityId = array_key_exists('opportunity_id', $data) ? $data['opportunity_id'] : $activity->opportunity_id;
        $targetOpportunity = $targetOpportunityId ? Opportunity::find($targetOpportunityId) : null;
        $targetStatus = $data['status'] ?? $activity->status;
        abort_if(
            $targetOpportunity && in_array($targetOpportunity->stage, ['won', 'lost'], true) && in_array($targetStatus, ['pending', 'in_progress', 'blocked'], true),
            422,
            __('Closed opportunities cannot receive active activities.'),
        );

        $reason = $data['vehicle_change_reason'] ?? null;
        $expected = $data['expected_updated_at'] ?? null;
        unset($data['vehicle_change_reason'], $data['expected_updated_at']);
        $warningReason = $this->scheduleWarningReason($request);
        $this->explainingWarnings(fn () => DB::transaction(function () use ($activity, $data, $reason, $expected, $previousOpportunity, $targetOpportunity, $request, $salesCycle, $responseSla, $warningReason): void {
            $lockedActivity = CrmActivity::whereKey($activity->id)->lockForUpdate()->firstOrFail();
            if (! $request->user()->hasRole('admin')) {
                $this->ensureOwnActivity($lockedActivity, $request->user());
            }
            abort_if($lockedActivity->work_order_id !== null, 422, __('Update linked work through its work order.'));
            if ($expected && ! $lockedActivity->updated_at->equalTo(Carbon::parse($expected))) {
                throw ValidationException::withMessages(['expected_updated_at' => __('This activity changed on the server. Refresh before retrying.')]);
            }
            $oldStart = $lockedActivity->starts_at;
            $oldEnd = $lockedActivity->due_at;
            $newStart = array_key_exists('starts_at', $data) ? ($data['starts_at'] ? BusinessTime::parse($data['starts_at'], 'starts_at') : null) : $oldStart;
            $newEnd = array_key_exists('due_at', $data) ? ($data['due_at'] ? BusinessTime::parse($data['due_at'], 'due_at') : null) : $oldEnd;
            $newVehicle = array_key_exists('vehicle_id', $data) ? $data['vehicle_id'] : $lockedActivity->vehicle_id;
            $newRequired = array_key_exists('vehicle_required', $data) ? (bool) $data['vehicle_required'] : $lockedActivity->vehicle_required;
            $newAssignee = array_key_exists('assigned_user_id', $data) ? $data['assigned_user_id'] : $lockedActivity->assigned_user_id;
            $changedAssignee = (int) $newAssignee !== (int) $lockedActivity->assigned_user_id;
            $changedVehicle = (int) $newVehicle !== (int) $lockedActivity->vehicle_id || $newRequired !== $lockedActivity->vehicle_required;
            $changedTime = $oldStart?->toISOString() !== $newStart?->toISOString() || $oldEnd?->toISOString() !== $newEnd?->toISOString();
            if ($changedVehicle && ! $request->user()->can('manage-installations')) {
                abort(403);
            }
            if (in_array($lockedActivity->status, ['completed', 'cancelled'], true) && ($changedVehicle || (($lockedActivity->vehicle_id || $newVehicle) && $changedTime))) {
                throw ValidationException::withMessages(['vehicle_id' => __('Closed activities cannot have their vehicle assignment changed.')]);
            }
            // Warnings are asked about when the plan changes, not every time someone edits the notes or the status.
            $replanned = $changedAssignee || $changedVehicle || $changedTime || ($data['type'] ?? $lockedActivity->type) !== $lockedActivity->type
                || in_array($lockedActivity->status, ['completed', 'cancelled'], true);
            $warnings = $this->assertActivityAvailability([...$lockedActivity->getAttributes(), 'starts_at' => $oldStart, 'due_at' => $oldEnd, ...$data],
                ($newVehicle || $newRequired) && $newStart && $newEnd, ! $replanned || filled($warningReason), $lockedActivity->id);
            $vehicles = app(VehicleAvailability::class);
            $vehicles->lockVehicles([$lockedActivity->vehicle_id, $newVehicle]);
            if (! in_array($data['status'] ?? $lockedActivity->status, ['completed', 'cancelled'], true) && ($newVehicle || $newStart || $newEnd || ($data['status'] ?? $lockedActivity->status) === 'in_progress')) {
                $vehicles->assertAvailable($newVehicle ? (int) $newVehicle : null, $newStart, $newEnd, required: $newRequired, exceptActivityId: $lockedActivity->id);
            }
            if (($changedVehicle || $changedTime || $changedAssignee) && ($lockedActivity->vehicle_id || $newVehicle || $newRequired)) {
                if (! filled($reason)) {
                    throw ValidationException::withMessages(['vehicle_change_reason' => __('Enter a reason for the vehicle assignment change.')]);
                }
                $lockedActivity->vehicleHistory()->create(['old_vehicle_id' => $lockedActivity->vehicle_id, 'new_vehicle_id' => $newVehicle, 'old_assignee_id' => $lockedActivity->assigned_user_id, 'new_assignee_id' => $newAssignee,
                    'old_start_utc' => $oldStart?->copy()->utc(), 'old_end_utc' => $oldEnd?->copy()->utc(),
                    'new_start_utc' => $newStart?->copy()->utc(), 'new_end_utc' => $newEnd?->copy()->utc(),
                    'old_required' => $lockedActivity->vehicle_required, 'new_required' => $newRequired,
                    'reason' => $reason, 'changed_by' => $request->user()->id]);
            }
            $lockedActivity->update($data);
            if ($replanned) {
                app(TechnicianSchedule::class)->recordConfirmedWarnings($lockedActivity, $warnings, (string) $warningReason, $request->user()->id);
            }
            $activity = $lockedActivity;
            $responseSla->record($activity);
            collect([$previousOpportunity, $targetOpportunity])->filter()->unique('id')->each(function (Opportunity $opportunity) use ($request, $salesCycle): void {
                $salesCycle->synchronizeStage($opportunity, $request->user());
                $salesCycle->refreshScore($opportunity);
            });
        }));

        return back()->with('toast', ['type' => 'success', 'message' => __('Activity updated.')]);
    }

    /**
     * Whoever drives a vehicle is checked as a technician, whatever their role.
     *
     * @return array<int, string> Accepted warnings, to be recorded by the caller.
     */
    private function assertActivityAvailability(array $data, bool $withVehicle, bool $acceptWarnings, ?int $exceptActivityId = null): array
    {
        $owner = $data['assigned_user_id'] ?? null;
        if (! $owner || (! in_array($data['type'] ?? '', ['visit', 'meeting'], true) && (! filled($data['starts_at'] ?? null) || ! filled($data['due_at'] ?? null)))
            || in_array($data['status'] ?? 'pending', ['completed', 'cancelled'], true)) {
            return [];
        }
        $technicalUser = User::whereKey($owner)->where(fn ($q) => $q->where('role', 'technician')->orWhere(fn ($q) => $q->where('role', 'admin')->whereHas('fieldServiceProfile')))->exists();
        if (! $technicalUser && ! $withVehicle) {
            return [];
        }
        $schedule = app(TechnicianSchedule::class);
        $schedule->lockTechnicians([$owner]);

        return $schedule->assertAll(
            fn () => $schedule->assertAvailable((int) $owner, $data['starts_at'] ?? null, $data['due_at'] ?? null, exceptActivityId: $exceptActivityId, acceptWarnings: $acceptWarnings),
            fn () => $withVehicle ? $schedule->assertStaffRecord((int) $owner, $acceptWarnings) : [],
        );
    }

    public function destroy(Request $request, CrmActivity $activity, OpportunitySalesCycle $salesCycle): RedirectResponse
    {
        Gate::authorize('delete', $activity);
        if (! $request->user()->hasRole('admin')) {
            $this->ensureOwnActivity($activity, $request->user());
        }
        abort_if($activity->work_order_id !== null, 422, __('Work-order activities cannot be deleted directly.'));
        $opportunity = $activity->opportunity;
        DB::transaction(function () use ($activity, $opportunity, $request, $salesCycle): void {
            $locked = CrmActivity::whereKey($activity->id)->lockForUpdate()->firstOrFail();
            Gate::authorize('delete', $locked);
            if (! $request->user()->hasRole('admin')) {
                $this->ensureOwnActivity($locked, $request->user());
            }
            $locked->delete();
            if ($opportunity) {
                $salesCycle->synchronizeStage($opportunity, $request->user());
                $salesCycle->refreshScore($opportunity);
            }
        });

        return back()->with('toast', ['type' => 'success', 'message' => __('Activity deleted.')]);
    }

    public function convertToWorkOrder(Request $request, CrmActivity $activity, WorkOrderFactory $factory): RedirectResponse
    {
        Gate::authorize('convert', $activity);
        if (! $request->user()->hasRole('admin')) {
            $this->ensureOwnActivity($activity, $request->user());
        }
        abort_if($activity->work_order_id !== null || $activity->installation_id === null || in_array($activity->status, ['completed', 'cancelled'], true), 422);
        $data = $request->validate([
            'kind' => ['required', Rule::in(['survey', 'installation', 'commissioning', 'maintenance', 'repair'])],
            'scheduled_end' => ['nullable', 'date'],
        ]);
        $warningReason = $this->scheduleWarningReason($request);
        $order = $this->explainingWarnings(fn () => DB::transaction(function () use ($request, $activity, $factory, $data, $warningReason) {
            Installation::whereKey($activity->installation_id)->lockForUpdate()->firstOrFail();
            $locked = CrmActivity::with('assignedUser')->whereKey($activity->id)->lockForUpdate()->firstOrFail();
            if ($locked->work_order_id) {
                return WorkOrder::findOrFail($locked->work_order_id);
            }
            abort_if($locked->installation_id !== $activity->installation_id || in_array($locked->status, ['completed', 'cancelled'], true), 422);
            $technicalAssignee = $locked->assignedUser?->hasRole('technician', 'admin') ? $locked->assigned_user_id : null;
            $start = $locked->starts_at;
            $end = $data['scheduled_end'] ?? $locked->due_at;
            abort_if($start && $end && Carbon::parse($end)->lessThanOrEqualTo($start), 422, __('The scheduled end must be after the start.'));
            $order = $factory->create([
                'installation_id' => $locked->installation_id, 'activity_id' => $locked->id,
                'vehicle_id' => $locked->vehicle_id, 'vehicle_required' => $locked->vehicle_required,
                'assigned_user_id' => $technicalAssignee, 'title' => $locked->title, 'kind' => $data['kind'],
                'scheduled_start' => $start, 'scheduled_end' => $end, 'instructions' => $locked->notes,
                'schedule_warning_reason' => $warningReason,
            ], $request->user()->id);
            if ($start) {
                app(InstallationWorkOrderSynchronizer::class)->sync($order);
            }

            return $order;
        }));

        return to_route('work-orders.show', $order)
            ->with('toast', ['type' => 'success', 'message' => __('Work order created from activity.')]);
    }

    private function validateActivity(Request $request, bool $updating = false): array
    {
        $required = $updating ? 'sometimes' : 'required';

        return $request->validate([
            'vehicle_id' => ['sometimes', 'nullable', 'exists:operational_vehicles,id'],
            'vehicle_required' => ['sometimes', 'boolean'],
            'vehicle_change_reason' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'expected_updated_at' => ['sometimes', 'nullable', 'date'],
            'installation_id' => ['nullable', 'exists:installations,id'],
            'person_id' => ['nullable', Rule::exists('people', 'id')->where('category', 'customer')],
            'opportunity_id' => ['nullable', 'exists:opportunities,id'],
            'assigned_user_id' => ['nullable', Rule::exists('users', 'id')->where(fn ($query) => $query->whereIn('role', ['commercial', 'technician', 'admin']))],
            'type' => [$required, Rule::in(['task', 'visit', 'reminder', 'call', 'email', 'meeting'])],
            'title' => [$required, 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
            'priority' => [$required, Rule::in(['low', 'normal', 'high'])],
            'status' => ['sometimes', Rule::in(['pending', 'in_progress', 'blocked', 'completed', 'cancelled'])],
            'blocked_reason' => ['nullable', 'string', 'max:1000', 'required_if:status,blocked'],
            'starts_at' => ['nullable', 'date'],
            'due_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
        ]);
    }

    private function normaliseEmptySelects(Request $request): void
    {
        foreach (['installation_id', 'person_id', 'opportunity_id', 'assigned_user_id', 'vehicle_id'] as $field) {
            if ($request->input($field) === 'none' || $request->input($field) === '') {
                $request->merge([$field => null]);
            }
        }
    }

    /** A non-administrator works on activities assigned to them or on their own opportunity or installation, whose linked records are also theirs. */
    private function ensureOwnActivity(CrmActivity $activity, User $user): void
    {
        $access = app(AssignedRecordAccess::class);
        abort_unless((string) $activity->assigned_user_id === (string) $user->id
            || ($activity->opportunity_id && $access->ownsOpportunity($user, $activity->opportunity_id))
            || ($activity->installation_id && $access->ownsInstallation($user, $activity->installation_id)), 403);
        abort_if($activity->opportunity_id && ! $access->ownsOpportunity($user, $activity->opportunity_id), 403);
        abort_if($activity->person_id && ! $access->ownsCustomer($user, $activity->person_id), 403);
        abort_if($activity->installation_id && ! $access->ownsInstallation($user, $activity->installation_id), 403);
    }

    /** Links requested by a non-administrator must point at their own opportunity, customer and installation. */
    private function ensureOwnLinks(Request $request, User $user): void
    {
        $access = app(AssignedRecordAccess::class);
        abort_if($request->filled('opportunity_id') && ! $access->ownsOpportunity($user, $request->input('opportunity_id')), 403);
        abort_if($request->filled('person_id') && ! $access->ownsCustomer($user, $request->input('person_id')), 403);
        abort_if($request->filled('installation_id') && ! $access->ownsInstallation($user, $request->input('installation_id')), 403);
    }

    /** @param Builder<CrmActivity> $query */
    private function scopeForUser(Builder $query, Request $request): void
    {
        if (! $request->user()->hasRole('admin')) {
            $query->where('assigned_user_id', $request->user()->id);
        }
    }

    /** @param Builder<CrmActivity> $query
     * @param  array<string, mixed>  $filters
     */
    private function applyFilters(Builder $query, array $filters): void
    {
        // A link to one activity, project or request shows all of it; otherwise what is dated stays on the calendar.
        if (! isset($filters['focus']) && ! isset($filters['installation']) && ! isset($filters['planning_request'])) {
            $query->whereNull('work_order_id')->when(! isset($filters['type']) && ! isset($filters['q']), fn (Builder $query) => $query->offCalendar());
        }
        $query
            ->when($filters['focus'] ?? null, fn (Builder $query, int $focus) => $query->whereKey($focus))
            ->when($filters['q'] ?? null, fn (Builder $query, string $search) => $query->where(fn (Builder $query) => $query->whereSearch('title', $search)->orWhereSearch('notes', $search)))
            ->when($filters['status'] === 'active', fn (Builder $query) => $query->whereIn('status', ['pending', 'in_progress', 'blocked']))
            ->when(! in_array($filters['status'], ['active', 'all'], true), fn (Builder $query) => $query->where('status', $filters['status']))
            ->when($filters['priority'] ?? null, fn (Builder $query, string $priority) => $query->where('priority', $priority))
            ->when(($filters['type'] ?? 'all') !== 'all', fn (Builder $query) => $query->where('type', $filters['type']))
            ->when(($filters['due'] ?? null) === 'overdue', fn (Builder $query) => $query->where('due_at', '<', BusinessTime::now()))
            ->when(($filters['due'] ?? null) === 'today', fn (Builder $query) => $query->where(fn (Builder $query) => $query->whereDate('starts_at', today())->orWhereDate('due_at', today())))
            ->when(isset($filters['owner']), fn (Builder $query) => $query->where('assigned_user_id', $filters['owner'] ?: null))
            ->when($filters['installation'] ?? null, fn (Builder $query, int $installation) => $query->where('installation_id', $installation))
            ->when($filters['planning_request'] ?? null, fn (Builder $query, int $planningRequest) => $query->where('planning_scenario_request_id', $planningRequest));
    }

    /** @return array<string, int> */
    private function metrics(Request $request): array
    {
        $tasks = CrmActivity::query()->offCalendar()->whereNull('work_order_id')->whereIn('status', ['pending', 'in_progress', 'blocked']);
        $this->scopeForUser($tasks, $request);

        return [
            'today' => (clone $tasks)->where(fn (Builder $query) => $query->whereDate('starts_at', today())->orWhereDate('due_at', today()))->count(),
            'overdue' => (clone $tasks)->where('due_at', '<', BusinessTime::now())->count(),
            'blocked' => (clone $tasks)->where('status', 'blocked')->count(),
            'unassigned' => $request->user()->hasRole('admin') ? (clone $tasks)->whereNull('assigned_user_id')->count() : 0,
        ];
    }
}
