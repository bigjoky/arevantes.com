<?php

namespace App\Services\Operations;

use App\Models\AuditLog;
use App\Models\CrmActivity;
use App\Models\Installation;
use App\Models\OperationalVehicle;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\TimeEntry;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WorkOrder;
use App\Models\WorkOrderAttachment;
use App\Models\WorkOrderCrewMember;
use App\Services\Holidays\HolidayCalendar;
use App\Services\Holidays\SiteHolidays;
use App\Services\Security\AssignedRecordAccess;
use App\Services\Work\TechnicianSchedule;
use App\Services\Work\VehicleAvailability;
use App\Services\Work\WorkOrderCompletionGuard;
use App\Services\Work\WorkOrderCrew;
use App\Services\Work\WorkOrderEvidenceRequirements;
use App\Services\Work\WorkOrderPlanningReadiness;
use App\Services\Work\WorkOrderWorkflow;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

class OperationsWorkspace
{
    /** How many days the list view covers from its first day. */
    private const LIST_DAYS = 30;

    public function base(Request $request): Builder
    {
        return app(AssignedRecordAccess::class)->workOrders(WorkOrder::query(), $request->user());
    }

    public function rows(Builder $query): Builder
    {
        return $query->select(['id', 'installation_id', 'assigned_user_id', 'number', 'title', 'kind', 'status', 'scheduled_start', 'scheduled_end', 'updated_at', 'estimated_duration_minutes', 'instructions', 'completion_notes', 'completed_at', 'required_skills', 'service_zone', 'allowed_transitions_snapshot', 'signed_at', 'signed_by_name', 'required_evidence', 'handover_documents', 'vehicle_id', 'vehicle_required'])->with(['vehicle:id,name,registration,status', 'installation:id,person_id,project_reference,site_name,site_address_line_1,site_city,site_postal_code,site_latitude,site_longitude', 'installation.customer:id,company_name,first_name,last_name', 'assignedUser:id,name', 'crew:id,work_order_id,user_id,person_id,external_worker_id,roles', ...WorkOrderCrewMember::NAMES])->with('activities:id,work_order_id,priority,blocked_reason')->withCount(['checklistItems', 'checklistItems as completed_tasks_count' => fn ($q) => $q->whereNotNull('completed_at')]);
    }

    public function range(Request $request): array
    {
        $data = $request->validate(['week' => ['nullable', 'date_format:Y-m-d'], 'owner' => ['nullable', 'integer'], 'q' => ['nullable', 'string', 'max:150'], 'status' => ['nullable', 'in:planned,in_progress,blocked,completed,cancelled'], 'kind' => ['nullable', 'in:survey,installation,commissioning,maintenance,repair'], 'installation' => ['nullable', 'integer'], 'vehicle' => ['nullable', 'integer', 'exists:operational_vehicles,id'], 'mine' => ['nullable', 'boolean'], 'per_page' => ['nullable', 'in:10,15,30,50'], 'view' => ['nullable', 'in:week,month,day,list'], 'metric' => ['nullable', 'in:today,delayed,completed,attention,pending'], 'date_from' => ['nullable', 'date_format:Y-m-d'], 'date_to' => ['nullable', 'date_format:Y-m-d', ...($request->filled('date_from') ? ['after_or_equal:date_from'] : [])]]);
        $date = isset($data['week']) ? CarbonImmutable::parse($data['week'], config('app.timezone')) : CarbonImmutable::now(config('app.timezone'));
        [$start, $end] = match ($data['view'] ?? 'week') {
            'month' => [$date->startOfMonth()->startOfWeek(), $date->endOfMonth()->endOfWeek()],
            'day' => [$date->startOfDay(), $date->endOfDay()],
            'list' => [$date->startOfDay(), $date->addDays(self::LIST_DAYS - 1)->endOfDay()],
            default => [$date->startOfWeek(), $date->endOfWeek()],
        };

        return [$data, $start, $end];
    }

    private function navigation(array $filters, $start, $end): array
    {
        $anchor = isset($filters['week']) ? CarbonImmutable::parse($filters['week'], config('app.timezone')) : CarbonImmutable::now(config('app.timezone'));
        $view = $filters['view'] ?? 'week';
        $previous = match ($view) {
            'day' => $anchor->subDay(), 'month' => $anchor->subMonthNoOverflow(), 'list' => $anchor->subDays(self::LIST_DAYS), default => $start->subWeek(),
        };
        $next = match ($view) {
            'day' => $anchor->addDay(), 'month' => $anchor->addMonthNoOverflow(), 'list' => $anchor->addDays(self::LIST_DAYS), default => $start->addWeek(),
        };

        return ['start' => $start->toDateString(), 'end' => $end->toDateString(), 'anchor' => $anchor->toDateString(), 'previous' => $previous->toDateString(), 'next' => $next->toDateString()];
    }

    public function common(Request $request): array
    {
        return ['vehicles' => $request->user()->can('manage-operations') ? OperationalVehicle::orderBy('name')->get(['id', 'registration', 'name', 'status']) : collect(), 'canManage' => $request->user()->can('manage-installations'), 'canAssign' => $request->user()->hasRole('admin'), 'users' => User::query()->whereIn('role', ['technician', 'admin'])->when(! $request->user()->hasRole('admin'), fn ($q) => $q->whereKey($request->user()->id))->orderBy('name')->get(['id', 'name']), 'timezone' => config('app.timezone'), 'statuses' => array_keys(WorkOrderWorkflow::DEFAULT_TRANSITIONS), 'kinds' => ['survey', 'installation', 'commissioning', 'maintenance', 'repair']];
    }

    /**
     * The only calendar: orders and visits of the period, what is still to be planned and, when a
     * person is chosen, their shifts and free time.
     */
    public function calendar(Request $request): array
    {
        [$filters, $start, $end] = $this->range($request);
        $user = $request->user();
        $query = $this->base($request);
        $query->when($filters['owner'] ?? null, fn ($q, $id) => $q->involving((int) $id));
        foreach (['installation' => 'installation_id', 'vehicle' => 'vehicle_id', 'kind' => 'kind', 'status' => 'status'] as $key => $column) {
            $query->when($filters[$key] ?? null, fn ($q, $value) => $q->where($column, $value));
        }
        $orders = $this->rows(clone $query)->when(! filled($filters['status'] ?? null), fn ($q) => $q->where('status', '!=', 'cancelled'))
            ->whereInstant('scheduled_start', '<=', $end)->whereInstant('scheduled_end', '>', $start)->orderBy('scheduled_start')->limit(500)->get();
        $this->withPlanningIssues($orders)->each(function (WorkOrder $order): void {
            $order->setAttribute('scheduled_start_day', $order->scheduled_start->toDateString());
            $order->setAttribute('scheduled_end_day', $order->scheduled_end->copy()->subMicrosecond()->toDateString());
        });
        // Dated work without a technician is already visible on its day; here only what the period does not show.
        $backlog = $this->rows(clone $query)->whereNotIn('status', ['completed', 'cancelled'])
            ->where(fn ($q) => $q->whereNull('scheduled_start')->orWhereNull('scheduled_end')
                ->orWhere(fn ($q) => $q->whereNull('assigned_user_id')->whereNot(fn ($q) => $q->whereInstant('scheduled_start', '<=', $end)->whereInstant('scheduled_end', '>', $start))))
            ->orderBy('id')->paginate(10)->withQueryString();
        $activities = $this->calendarActivities($request, $filters, $start, $end);
        $days = [];
        for ($day = $start; $day <= $end; $day = $day->addDay()) {
            $days[] = $day->toDateString();
        }
        $person = filled($filters['owner'] ?? null) ? User::find($filters['owner']) : null;
        $ownCalendar = $person && ($user->is($person) || $user->hasRole('admin'));

        return [...$this->common($request), 'filters' => $filters, 'orders' => $orders, 'activities' => $activities, 'backlog' => $backlog, 'days' => $days,
            'range' => $this->navigation($filters, $start, $end),
            'people' => $this->people($user, $orders, $activities, $person),
            'holidays' => app(HolidayCalendar::class)->named($start->toDateString(), $end->toDateString(), $person ? app(HolidayCalendar::class)->townOf($person->person_id) : null),
            'installations' => $this->installationOptions($user),
            'owners' => $this->activityOwners($user),
            'calendarUser' => $ownCalendar ? $person->only(['id', 'name']) : null,
            'calendarDays' => $ownCalendar ? app(IndividualCalendar::class)->days($user, $person, $start, $end) : [],
            'truncated' => $orders->count() === 500 || $activities->count() === 200];
    }

    /** Projects offered in filters and forms, with the same rule that accepts them when saving. */
    public function installationOptions(User $user): Collection
    {
        return app(AssignedRecordAccess::class)->installations(Installation::query(), $user)->where('status', '!=', 'cancelled')
            ->orderBy('project_reference')->get(['id', 'project_reference', 'site_name']);
    }

    /** Who can have a visit or a task; people without a team only have their own. */
    public function activityOwners(User $user): Collection
    {
        return User::query()->whereIn('role', ['commercial', 'technician', 'admin'])->when(! $user->hasRole('admin'), fn ($q) => $q->whereKey($user->id))->orderBy('name')->get(['id', 'name', 'role']);
    }

    /**
     * Whose rows the calendar shows: field staff, whoever has work in the period and, for people who
     * only see their own work, themselves. Administrators without field work are left out.
     */
    private function people(User $viewer, Collection $orders, Collection $activities, ?User $chosen): Collection
    {
        $busy = $orders->flatMap(fn (WorkOrder $order) => $order->people())->concat($activities->pluck('assigned_user_id'))->filter()->unique()->values();

        return User::query()->where(fn ($q) => $q->whereKey($busy)->when($viewer->hasRole('admin'),
            fn ($q) => $q->orWhere('role', 'technician')->orWhere(fn ($q) => $q->where('role', 'admin')->whereHas('fieldServiceProfile')),
            fn ($q) => $q->orWhere('id', $viewer->id)))
            ->when($chosen, fn ($q) => $q->whereKey($chosen->id))->orderBy('name')->get(['id', 'name']);
    }

    /** Adds to each open order why its plan may fail. The queries do not grow with the orders. */
    private function withPlanningIssues(EloquentCollection $orders): EloquentCollection
    {
        $open = $orders->whereNotIn('status', ['completed', 'cancelled'])->values();
        $open->load(['installation.materialRequirements:id,installation_id', 'stockReservations:id,work_order_id,status']);
        $schedule = app(TechnicianSchedule::class);
        $issues = $schedule->planningIssues($open);
        $availability = $schedule->availabilityForMany($open);
        $vehicles = app(VehicleAvailability::class)->decisionsFor($open);
        $holidays = app(SiteHolidays::class)->notices($open);
        $orders->each(function (WorkOrder $order) use ($issues, $availability, $vehicles, $holidays): void {
            $decision = $availability[$order->id] ?? null;
            $order->setAttribute('planning_issues', collect($issues[$order->id] ?? [])
                ->concat(array_map(fn ($message) => ['type' => 'vehicle', 'severity' => 'warning', 'message' => $message], $vehicles[$order->id]['issues'] ?? []))
                ->concat(array_map(fn ($message) => ['type' => $decision['status'], 'severity' => 'warning', 'message' => $message], $decision['issues'] ?? []))
                ->concat(array_map(fn ($message) => ['type' => 'site_holiday', 'severity' => 'warning', 'message' => $message], $holidays[$order->id] ?? []))
                ->unique('message')->values()->all());
        });

        return $orders;
    }

    /** Today at a glance: what is done, what is late and what is still to be planned. */
    public function dashboard(Request $request): array
    {
        $user = $request->user();
        $base = $this->base($request);
        $active = (clone $base)->whereNotIn('status', ['completed', 'cancelled']);
        $today = $this->today(clone $active);
        $pending = $this->pending(clone $active);
        $late = $this->late(clone $active);
        $progress = (clone $base)->where('status', 'in_progress');
        $soon = $this->withPlanningIssues($this->rows(clone $active)->whereInstant('scheduled_start', '<=', now()->addDays(7)->endOfDay())->whereInstant('scheduled_end', '>', now()->startOfDay())->orderBy('scheduled_start')->limit(100)->get());
        $attention = $this->rows($this->attention(clone $active))->orderBy('scheduled_start')->limit(5)->get()
            ->concat($soon->filter(fn ($order) => $order->planning_issues !== []))->unique('id')->take(5)->values();
        $approved = $user->can('manage-installations')
            ? app(AssignedRecordAccess::class)->installations(Installation::query(), $user)->where('status', 'approved')->whereDoesntHave('workOrders', fn ($q) => $q->whereNotIn('status', ['completed', 'cancelled']))
            : null;

        return [...$this->common($request), 'filters' => [],
            'metrics' => ['today' => (clone $today)->count(), 'pending' => (clone $pending)->count(), 'in_progress' => (clone $progress)->count(), 'delayed' => (clone $late)->count(),
                'completed' => (clone $base)->where('status', 'completed')->whereBetween('completed_at', [now()->startOfWeek(), now()->endOfWeek()])->count()],
            'today' => $this->rows($today)->orderBy('scheduled_start')->limit(10)->get(),
            'visits' => $this->calendarActivities($request, [], now()->toImmutable()->startOfDay(), now()->toImmutable()->endOfDay()),
            'attention' => $attention,
            'pending' => $this->rows($pending)->orderBy('id')->limit(5)->get(),
            'approved' => $approved ? ['total' => (clone $approved)->count(), 'rows' => $approved->oldest('id')->limit(5)->get(['id', 'project_reference', 'site_name'])] : ['total' => 0, 'rows' => []],
            'execution' => $this->rows($progress)->orderBy('scheduled_start')->limit(5)->get(),
            'upcoming' => $this->rows(clone $active)->where('scheduled_start', '>=', now())->orderBy('scheduled_start')->limit(5)->get(),
            'tasks' => CrmActivity::query()->offCalendar()->whereNull('work_order_id')->whereIn('status', ['pending', 'in_progress', 'blocked'])
                ->when(! $user->hasRole('admin'), fn ($q) => $q->where('assigned_user_id', $user->id))
                ->where(fn ($q) => $q->where('due_at', '<=', now()->endOfDay())->orWhere('starts_at', '<=', now()->endOfDay())->orWhere('status', 'blocked'))
                ->with('assignedUser:id,name')->orderByRaw('case when due_at is null then 1 else 0 end')->orderBy('due_at')->limit(5)->get(['id', 'title', 'type', 'status', 'priority', 'starts_at', 'due_at', 'assigned_user_id']),
            'exceptions' => app(OperationsAlerts::class)->for($user)];
    }

    private function today(Builder $active): Builder
    {
        return $active->where('scheduled_start', '<=', now()->endOfDay())->where('scheduled_end', '>=', now()->startOfDay());
    }

    private function pending(Builder $active): Builder
    {
        return $active->where(fn ($q) => $q->whereNull('scheduled_start')->orWhereNull('scheduled_end')->orWhereNull('assigned_user_id'));
    }

    private function late(Builder $active): Builder
    {
        return $active->where(fn ($q) => $q->where('scheduled_end', '<', now())->orWhere(fn ($s) => $s->where('status', 'planned')->where('scheduled_start', '<', now())));
    }

    /** Blocked or late; what lacks a date or a technician has its own list. */
    private function attention(Builder $active): Builder
    {
        return $active->where(fn ($q) => $q->where('status', 'blocked')->orWhere(fn ($q) => $this->late($q)));
    }

    public function listing(Request $request): array
    {
        [$f] = $this->range($request);
        $q = $this->base($request);
        $q->when($f['owner'] ?? null, fn ($q, $id) => $q->involving((int) $id));
        foreach (['kind' => 'kind', 'installation' => 'installation_id'] as $key => $column) {
            if (filled($f[$key] ?? null)) {
                $q->where($column, $f[$key]);
            }
        }
        if ($f['mine'] ?? false) {
            $q->involving($request->user()->id);
        }
        $metric = $f['metric'] ?? null;
        if (in_array($metric, ['today', 'delayed', 'attention', 'pending'], true)) {
            $q->whereNotIn('status', ['completed', 'cancelled']);
            match ($metric) {
                'today' => $this->today($q), 'delayed' => $this->late($q), 'attention' => $this->attention($q), 'pending' => $this->pending($q),
            };
        }
        if ($metric === 'completed') {
            $q->where('status', 'completed')->whereBetween('completed_at', [now()->startOfWeek(), now()->endOfWeek()]);
        }
        if (! empty($f['date_from'])) {
            $q->whereDate('scheduled_start', '>=', $f['date_from']);
        }
        if (! empty($f['date_to'])) {
            $q->whereDate('scheduled_start', '<=', $f['date_to']);
        }
        if ($search = $f['q'] ?? null) {
            $q->where(fn ($s) => $s->whereSearch('number', $search)->orWhereSearch('title', $search)->orWhereHas('installation', fn ($i) => $i->whereSearch('project_reference', $search)->orWhereSearch('site_name', $search)));
        }

        // Counted before the state filter, so each tab says what it would show.
        $counts = clone $q;
        $q->when($f['status'] ?? null, fn ($s, $status) => $s->where('status', $status));

        return [...$this->common($request), 'filters' => $f, 'orders' => $this->rows($q)->orderByDesc('id')->paginate($f['per_page'] ?? 15)->withQueryString(), 'counts' => $counts->selectRaw('status,COUNT(*) as total')->groupBy('status')->pluck('total', 'status')];
    }

    /** Former tab names, still present in saved links and notifications. */
    private const LEGACY_TABS = ['summary' => 'work', 'tasks' => 'work', 'technicians' => 'work', 'documents' => 'work', 'photos' => 'work', 'reports' => 'hours', 'activity' => 'history'];

    public function detail(Request $request, WorkOrder $order): array
    {
        abort_unless($this->base($request)->whereKey($order->id)->exists(), 403);
        $tab = $request->validate(['tab' => ['nullable', Rule::in(['work', 'materials', 'hours', 'history', ...array_keys(self::LEGACY_TABS)])]])['tab'] ?? 'work';
        $tab = self::LEGACY_TABS[$tab] ?? $tab;
        $order = $this->rows($this->base($request))->findOrFail($order->id);
        $order->installation->makeHidden(['estimated_budget']);
        $order->makeHidden(['signature_path']);
        $user = $request->user();
        $transitions = ($order->allowed_transitions_snapshot ?: WorkOrderWorkflow::DEFAULT_TRANSITIONS)[$order->status] ?? [];

        return [
            ...$this->common($request),
            'order' => $order,
            'completion' => $this->completion($order),
            'tab' => $tab,
            'crewRoles' => WorkOrderCrew::options(),
            'crewPeople' => $user->hasRole('admin') ? WorkOrderCrew::candidates() : [],
            'canLead' => $leads = app(AssignedRecordAccess::class)->leadsWorkOrder($user, $order),
            'canStart' => $order->status === 'in_progress' || in_array('in_progress', $transitions, true),
            'transitions' => $leads ? $transitions : [],
            'runningTimer' => $order->timeEntries()->where('user_id', $user->id)->whereNull('ended_at')->first(['id', 'started_at'])?->setAppends([]),
            ...match ($tab) {
                'materials' => $this->materials($order, $user),
                'hours' => $this->hours($order, $user),
                'history' => $this->history($order),
                default => $this->work($order, $user),
            },
        ];
    }

    private function work(WorkOrder $order, User $user): array
    {
        $issues = in_array($order->status, ['planned', 'blocked'], true)
            ? [...app(TechnicianSchedule::class)->availabilityForMany(collect([$order]))[$order->id]['issues'] ?? [], ...app(SiteHolidays::class)->notices(collect([$order]))[$order->id] ?? []]
            : [];

        return [
            'planningIssues' => $issues,
            'canPublish' => $user->can('publish-customer-documents'),
            'canSign' => $user->hasRole('admin') || $order->assigned_user_id === $user->id,
            'tasks' => $order->checklistItems()->get(['id', 'work_order_id', 'label', 'is_required', 'completed_at', 'notes']),
            'files' => $order->attachments()->with('reviewer:id,name')->get()->map(fn (WorkOrderAttachment $file) => [
                ...$file->only(['id', 'kind', 'original_name', 'size', 'caption', 'evidence_key', 'document_version', 'publication_status', 'created_at']),
                'reviewer' => $file->reviewer?->only(['name']),
                'can_delete' => $file->canBeDeletedFrom($order),
            ]),
        ];
    }

    private function materials(WorkOrder $order, User $user): array
    {
        $own = $user->hasRole('admin') || $order->assigned_user_id === $user->id;
        $catalog = $user->can('manage-catalog');
        $readiness = app(WorkOrderPlanningReadiness::class)->for($order);
        $rows = collect($readiness['rows']);
        $totals = ['planned_cost' => round($rows->sum('planned_cost'), 2), 'actual_cost' => round($rows->sum('actual_cost'), 2)];
        if (! $user->can('view-finance')) {
            $totals = null;
            $rows = $rows->map(fn (array $row) => collect($row)->except(['planned_cost', 'actual_cost', 'cost_variance'])->all());
        }
        $shortage = $rows->contains(fn (array $row) => $row['shortage_quantity'] > 0);

        return [
            'content' => $order->stockReservations()->listed()->with(['product:id,name,sku,unit_id,track_serials', 'product.unit:id,symbol', 'warehouse:id,name'])->latest('id')->paginate(15)->withQueryString(),
            'materialPlan' => [...collect($readiness)->only(['material_required', 'material_ready', 'material_ready_on', 'personnel_ready', 'vehicle_ready', 'vehicle_status', 'vehicle_issues'])->all(), 'qualified_count' => count($readiness['qualified_technicians']), 'rows' => $rows->values()->all(), 'totals' => $totals],
            'purchases' => $order->purchaseDocuments()->latest('id')->get(['id', 'work_order_id', 'number', 'type', 'status'])->map->only(['id', 'number', 'type', 'status']),
            'canConsume' => $own,
            'canRelease' => $catalog,
            'materialOptions' => $catalog && $own ? [
                'products' => Product::with('unit:id,symbol')->where('track_stock', true)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'unit_id']),
                'warehouses' => Warehouse::where('is_active', true)->where('is_usable', true)->orderBy('name')->get(['id', 'name']),
            ] : null,
            'suppliers' => $catalog && $shortage ? Supplier::where('is_active', true)->orderBy('legal_name')->get(['id', 'legal_name', 'trade_name']) : [],
        ];
    }

    private function hours(WorkOrder $order, User $user): array
    {
        $finance = $user->can('view-finance');
        $totals = $order->timeEntries()->reorder()->toBase()->selectRaw('coalesce(sum(duration_minutes), 0) minutes, coalesce(sum(travel_km), 0) travel_km')->first();

        return [
            'content' => $order->timeEntries()->with(['user:id,name', 'person:id,first_name,last_name,company_name', 'externalWorker:id,name,company'])->latest('started_at')->paginate(15)->withQueryString()->through(fn (TimeEntry $entry) => [
                ...$entry->only(['id', 'started_at', 'ended_at', 'duration_minutes', 'travel_km', 'notes']),
                'name' => $entry->name,
                ...($finance ? ['cost' => $entry->cost, 'cost_by_invoice' => $entry->cost_by_invoice] : []),
            ]),
            'hoursTotal' => ['minutes' => (int) $totals->minutes, 'travel_km' => (float) $totals->travel_km, ...($finance ? ['cost' => round($order->timeEntries()->get()->sum('cost'), 2)] : [])],
            'timeUsers' => $user->can('manage-installations') ? User::query()->whereIn('role', ['technician', 'admin'])->orderBy('name')->get(['id', 'name']) : [],
            'timeOutsiders' => $user->can('manage-installations') ? $order->crew->whereNull('user_id')->map(function (WorkOrderCrewMember $member) use ($finance): array {
                $last = $finance ? TimeEntry::lastOf($member->key) : null;

                return ['key' => $member->key, 'name' => $member->name, ...($finance ? ['hourly_cost' => $last && ! $last->cost_by_invoice ? (float) $last->hourly_cost : null, 'cost_by_invoice' => (bool) $last?->cost_by_invoice] : [])];
            })->values() : [],
            'otherTimer' => TimeEntry::query()->with('workOrder:id,number')->where('user_id', $user->id)->where('work_order_id', '!=', $order->id)->whereNull('ended_at')->first()?->workOrder?->only(['id', 'number']),
            'timeDefaults' => $finance ? ['hourly_cost' => config('work.default_hourly_cost'), 'mileage_rate' => config('work.mileage_rate')] : null,
        ];
    }

    private function history(WorkOrder $order): array
    {
        return [
            'content' => AuditLog::query()->where('auditable_type', WorkOrder::class)->where('auditable_id', $order->id)->with('user:id,name')->latest()->latest('id')->paginate(15, ['id', 'user_id', 'event', 'new_values', 'created_at'])->withQueryString()
                ->through(fn (AuditLog $log) => [...$log->only(['id', 'event', 'created_at']), 'user' => $log->user?->only(['name']),
                    'confirmation' => $log->event === 'schedule_warning_confirmed' ? $log->new_values : null,
                    'crew' => $log->event === 'crew_changed' ? $log->new_values['people'] ?? [] : null]),
            'vehicleHistory' => $order->vehicleHistory()->with(['actor:id,name', 'previousVehicle:id,name,registration', 'nextVehicle:id,name,registration', 'previousAssignee:id,name', 'nextAssignee:id,name'])->limit(50)->get(),
            'scheduleHistory' => $order->reschedules()->with(['actor:id,name', 'previousTechnician:id,name', 'nextTechnician:id,name'])->latest('id')->limit(50)->get(),
        ];
    }

    /** What is still missing to close the order, with the same rules that closing applies. */
    private function completion(WorkOrder $order): array
    {
        $evidence = app(WorkOrderEvidenceRequirements::class);

        return [
            'timer_running' => $order->timeEntries()->whereNull('ended_at')->exists(),
            'pending_tasks' => $order->checklistItems()->where('is_required', true)->whereNull('completed_at')->count(),
            'photos' => $order->attachments()->where('kind', 'photo')->count(),
            'evidence' => collect($evidence->progress($order))->map(fn ($item) => ['key' => $item['key'] ?? null, 'label' => $item['label'] ?? $item['key'] ?? '', 'min_count' => $item['min_count'], 'captured_count' => $item['captured_count'], 'is_complete' => $item['is_complete']])->all(),
            'documents' => collect($order->handover_documents ?? [])->filter(fn ($item) => filled($item['key'] ?? null))->map(fn ($item) => ['key' => $item['key'], 'label' => $item['label'] ?? $item['key']])->values()->all(),
            'signed_at' => $order->signed_at, 'signed_by_name' => $order->signed_by_name,
            'materials_pending' => app(WorkOrderCompletionGuard::class)->materialsPending($order),
        ];
    }

    /** Visits and other dated activities of the period; those of an order are already shown as the order. */
    private function calendarActivities(Request $request, array $filters, $start, $end): EloquentCollection
    {
        return CrmActivity::query()->onCalendar()->whereNull('work_order_id')
            ->when(! $request->user()->hasRole('admin'), fn ($q) => $q->where('assigned_user_id', $request->user()->id))
            ->when($filters['owner'] ?? null, fn ($q, $id) => $q->where('assigned_user_id', $id))
            ->when($filters['installation'] ?? null, fn ($q, $id) => $q->where('installation_id', $id))
            ->when($filters['vehicle'] ?? null, fn ($q, $id) => $q->where('vehicle_id', $id))
            ->when($filters['kind'] ?? null, fn ($q, $kind) => $kind === 'survey' ? $q->where('type', 'visit') : $q->whereRaw('1 = 0'))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status === 'planned' ? 'pending' : $status), fn ($q) => $q->where('status', '!=', 'cancelled'))
            ->where(fn ($q) => $q->where(fn ($q) => $q->whereInstant('starts_at', '<=', $end)->whereInstant('due_at', '>=', $start))
                ->orWhere(fn ($q) => $q->whereNull('starts_at')->whereBetween('due_at', [$start, $end]))
                ->orWhere(fn ($q) => $q->whereNull('due_at')->whereBetween('starts_at', [$start, $end])))
            ->with(['assignedUser:id,name', 'vehicle:id,registration,name,status', 'installation:id,project_reference,site_name', 'person:id,first_name,last_name'])->orderBy('starts_at')->limit(200)
            ->get(['id', 'title', 'type', 'status', 'priority', 'notes', 'blocked_reason', 'starts_at', 'due_at', 'assigned_user_id', 'installation_id', 'opportunity_id', 'person_id', 'vehicle_id', 'vehicle_required', 'updated_at'])
            ->each(function (CrmActivity $activity): void {
                $from = $activity->starts_at ?? $activity->due_at;
                $activity->setAttribute('start_day', $from->toDateString());
                $activity->setAttribute('end_day', $activity->due_at ? $from->max($activity->due_at->copy()->subMicrosecond())->toDateString() : $from->toDateString());
            });
    }
}
