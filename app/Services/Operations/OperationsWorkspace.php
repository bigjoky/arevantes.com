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
use App\Services\Security\AssignedRecordAccess;
use App\Services\Supply\CriticalMaterialRisk;
use App\Services\Work\TechnicianSchedule;
use App\Services\Work\VehicleAvailability;
use App\Services\Work\WorkOrderCompletionGuard;
use App\Services\Work\WorkOrderEvidenceRequirements;
use App\Services\Work\WorkOrderPlanningReadiness;
use App\Services\Work\WorkOrderWorkflow;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OperationsWorkspace
{
    public function base(Request $request): Builder
    {
        return app(AssignedRecordAccess::class)->workOrders(WorkOrder::query(), $request->user());
    }

    public function rows(Builder $query): Builder
    {
        return $query->select(['id', 'installation_id', 'assigned_user_id', 'number', 'title', 'kind', 'status', 'scheduled_start', 'scheduled_end', 'updated_at', 'estimated_duration_minutes', 'instructions', 'completion_notes', 'completed_at', 'required_skills', 'service_zone', 'allowed_transitions_snapshot', 'signed_at', 'signed_by_name', 'required_evidence', 'handover_documents', 'vehicle_id', 'vehicle_required'])->with(['vehicle:id,name,registration,status', 'installation:id,person_id,project_reference,site_name,site_address_line_1,site_city,site_latitude,site_longitude', 'installation.customer:id,company_name,first_name,last_name', 'assignedUser:id,name'])->with('activities:id,work_order_id,priority,blocked_reason')->withCount(['checklistItems', 'checklistItems as completed_tasks_count' => fn ($q) => $q->whereNotNull('completed_at')]);
    }

    public function range(Request $request): array
    {
        $data = $request->validate(['week' => ['nullable', 'date_format:Y-m-d'], 'owner' => ['nullable', 'integer'], 'q' => ['nullable', 'string', 'max:150'], 'status' => ['nullable', 'in:planned,in_progress,blocked,completed,cancelled'], 'kind' => ['nullable', 'in:survey,installation,commissioning,maintenance,repair'], 'installation' => ['nullable', 'integer'], 'vehicle' => ['nullable', 'integer', 'exists:operational_vehicles,id'], 'mine' => ['nullable', 'boolean'], 'per_page' => ['nullable', 'in:10,15,30,50'], 'view' => ['nullable', 'in:week,month,day,list'], 'metric' => ['nullable', 'in:today,delayed,completed'], 'date_from' => ['nullable', 'date_format:Y-m-d'], 'date_to' => ['nullable', 'date_format:Y-m-d', ...($request->filled('date_from') ? ['after_or_equal:date_from'] : [])]]);
        $date = isset($data['week']) ? CarbonImmutable::parse($data['week'], config('app.timezone')) : CarbonImmutable::now(config('app.timezone'));
        $start = ($data['view'] ?? 'week') === 'month' ? $date->startOfMonth()->startOfWeek() : (($data['view'] ?? 'week') === 'day' ? $date->startOfDay() : $date->startOfWeek());
        $end = ($data['view'] ?? 'week') === 'month' ? $date->endOfMonth()->endOfWeek() : (($data['view'] ?? 'week') === 'day' ? $date->endOfDay() : $start->endOfWeek());

        return [$data, $start, $end];
    }

    private function navigation(array $filters, $start, $end): array
    {
        $anchor = isset($filters['week']) ? CarbonImmutable::parse($filters['week'], config('app.timezone')) : CarbonImmutable::now(config('app.timezone'));
        $view = $filters['view'] ?? 'week';
        $previous = match ($view) {
            'day' => $anchor->subDay(),'month' => $anchor->subMonthNoOverflow(),default => $start->subWeek()
        };
        $next = match ($view) {
            'day' => $anchor->addDay(),'month' => $anchor->addMonthNoOverflow(),default => $start->addWeek()
        };

        return ['start' => $start->toDateString(), 'end' => $end->toDateString(), 'anchor' => $anchor->toDateString(), 'previous' => $previous->toDateString(), 'next' => $next->toDateString()];
    }

    public function common(Request $request): array
    {
        return ['vehicles' => $request->user()->can('manage-operations') ? OperationalVehicle::orderBy('name')->get(['id', 'registration', 'name', 'status']) : collect(), 'canManage' => $request->user()->can('manage-installations'), 'canAssign' => $request->user()->hasRole('admin'), 'users' => User::query()->whereIn('role', ['technician', 'admin'])->when(! $request->user()->hasRole('admin'), fn ($q) => $q->whereKey($request->user()->id))->orderBy('name')->get(['id', 'name']), 'timezone' => config('app.timezone'), 'statuses' => array_keys(WorkOrderWorkflow::DEFAULT_TRANSITIONS), 'kinds' => ['survey', 'installation', 'commissioning', 'maintenance', 'repair']];
    }

    public function planning(Request $request): array
    {
        [$filters,$start,$end] = $this->range($request);
        $query = $this->base($request)->when(! filled($filters['status'] ?? null), fn ($q) => $q->whereNotIn('status', ['completed', 'cancelled']));
        foreach (['owner' => 'assigned_user_id', 'installation' => 'installation_id', 'vehicle' => 'vehicle_id', 'kind' => 'kind', 'status' => 'status'] as $key => $column) {
            $query->when($filters[$key] ?? null, fn ($q, $value) => $q->where($column, $value));
        }
        $scheduled = $this->rows(clone $query)->whereInstant('scheduled_start', '<=', $end)->whereInstant('scheduled_end', '>', $start)->orderBy('scheduled_start')->limit(500)->get();
        $scheduled->load(['installation.materialRequirements:id,installation_id', 'stockReservations:id,work_order_id,status']);
        $issues = app(TechnicianSchedule::class)->planningIssues($scheduled);
        $scheduled->each(function ($o) use ($issues) {
            $decision = app(TechnicianSchedule::class)->availability($o->assigned_user_id, $o->scheduled_start, $o->scheduled_end, $o->id, $o->required_skills ?? [], $o->service_zone);
            $o->setAttribute('availability', $decision);
            $vehicleDecision = app(VehicleAvailability::class)->decision($o->vehicle_id, $o->scheduled_start, $o->scheduled_end, $o->id, $o->vehicle_required);
            $o->setAttribute('vehicle_availability', $vehicleDecision);
            $o->setAttribute('planning_issues', [...($issues[$o->id] ?? []), ...array_map(fn ($message) => ['type' => 'vehicle', 'severity' => 'warning', 'message' => $message], $vehicleDecision['issues']), ...array_map(fn ($message) => ['type' => $decision['status'], 'severity' => 'warning', 'message' => $message], $decision['issues'])]);
            $o->setAttribute('scheduled_start_day', $o->scheduled_start->toDateString());
            $o->setAttribute('scheduled_end_day', $o->scheduled_end->copy()->subMicrosecond()->toDateString());
        });
        $backlog = $this->rows(clone $query)->where(fn ($q) => $q->whereNull('scheduled_start')->orWhereNull('scheduled_end')->orWhereNull('assigned_user_id'))->orderBy('id')->paginate(10)->withQueryString();
        $days = [];
        for ($day = $start; $day <= $end; $day = $day->addDay()) {
            $days[] = $day->toDateString();
        }

        return [...$this->common($request), 'filters' => $filters, 'orders' => $scheduled, 'backlog' => $backlog, 'days' => $days, 'range' => $this->navigation($filters, $start, $end), 'installations' => Installation::query()->when(! $request->user()->hasRole('admin'), fn ($q) => $q->where(fn ($q) => $q->whereHas('workOrders', fn ($w) => $w->where('assigned_user_id', $request->user()->id))->orWhereHas('activities', fn ($a) => $a->where('assigned_user_id', $request->user()->id))))->orderBy('project_reference')->get(['id', 'project_reference', 'site_name']), 'activities' => $this->unlinkedActivities($request, $filters, $start, $end), 'truncated' => $scheduled->count() === 500];
    }

    public function dashboard(Request $request): array
    {
        $base = $this->base($request);
        $materialRisks = collect(app(CriticalMaterialRisk::class)->forecast(today(), 7, $request->user())['rows'])->take(5)->map(fn ($row) => collect($row)->only(['work_order_id', 'work_order', 'product', 'shortage_quantity', 'severity'])->all())->values();
        $active = (clone $base)->whereNotIn('status', ['completed', 'cancelled']);
        $today = (clone $active)->where('scheduled_start', '<=', now()->endOfDay())->where('scheduled_end', '>=', now()->startOfDay());
        $pending = (clone $active)->where(fn ($q) => $q->whereNull('scheduled_start')->orWhereNull('scheduled_end')->orWhereNull('assigned_user_id'));
        $late = (clone $active)->where(fn ($q) => $q->where('scheduled_end', '<', now())->orWhere(fn ($s) => $s->where('status', 'planned')->where('scheduled_start', '<', now())));
        $progress = (clone $base)->where('status', 'in_progress');

        $planning = $this->planning($request);
        $attention = $this->rows(clone $active)->where(fn ($q) => $q->where('status', 'blocked')->orWhereNull('assigned_user_id')->orWhereNull('scheduled_start')->orWhere('scheduled_end', '<', now()))->orderBy('scheduled_start')->limit(5)->get();
        $attention = $attention->concat($planning['orders']->filter(fn ($o) => count($o->planning_issues ?? []) > 0))->unique('id')->take(5)->values();

        return [...$planning, 'materialRisks' => $materialRisks, 'metrics' => ['today' => $today->count(), 'pending' => $pending->count(), 'in_progress' => $progress->count(), 'delayed' => $late->count(), 'completed' => (clone $base)->where('status', 'completed')->whereBetween('completed_at', [now()->startOfWeek(), now()->endOfWeek()])->count()],
            'attention' => $attention,
            'execution' => $this->rows($progress)->orderBy('scheduled_start')->limit(5)->get(),
            'upcoming' => $this->rows(clone $active)->where('scheduled_start', '>=', now())->orderBy('scheduled_start')->limit(5)->get()];
    }

    public function listing(Request $request): array
    {
        [$f] = $this->range($request);
        $q = $this->base($request);
        foreach (['kind' => 'kind', 'owner' => 'assigned_user_id', 'installation' => 'installation_id'] as $key => $column) {
            if (filled($f[$key] ?? null)) {
                $q->where($column, $f[$key]);
            }
        }
        if ($f['mine'] ?? false) {
            $q->where('assigned_user_id', $request->user()->id);
        }
        if (($f['metric'] ?? null) === 'today') {
            $q->whereNotIn('status', ['completed', 'cancelled'])->where('scheduled_start', '<=', now()->endOfDay())->where('scheduled_end', '>=', now()->startOfDay());
        }
        if (($f['metric'] ?? null) === 'delayed') {
            $q->whereNotIn('status', ['completed', 'cancelled'])->where(fn ($s) => $s->where('scheduled_end', '<', now())->orWhere(fn ($t) => $t->where('status', 'planned')->where('scheduled_start', '<', now())));
        }
        if (($f['metric'] ?? null) === 'completed') {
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

        return [
            ...$this->common($request),
            'order' => $order,
            'completion' => $this->completion($order),
            'tab' => $tab,
            'transitions' => ($order->allowed_transitions_snapshot ?: WorkOrderWorkflow::DEFAULT_TRANSITIONS)[$order->status] ?? [],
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
        $issues = in_array($order->status, ['planned', 'blocked'], true) && $order->assigned_user_id && $order->scheduled_start && $order->scheduled_end
            ? app(TechnicianSchedule::class)->availability($order->assigned_user_id, $order->scheduled_start, $order->scheduled_end, $order->id, $order->required_skills ?? [], $order->service_zone)['issues']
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
        $totals = $order->timeEntries()->toBase()->selectRaw('coalesce(sum(duration_minutes), 0) minutes, coalesce(sum(travel_km), 0) travel_km')->first();

        return [
            'content' => $order->timeEntries()->with('user:id,name')->latest('started_at')->paginate(15)->withQueryString()->through(fn (TimeEntry $entry) => [
                ...$entry->only(['id', 'started_at', 'ended_at', 'duration_minutes', 'travel_km', 'notes']),
                'user' => $entry->user?->only(['name']),
                ...($finance ? ['cost' => $entry->cost] : []),
            ]),
            'hoursTotal' => ['minutes' => (int) $totals->minutes, 'travel_km' => (float) $totals->travel_km, ...($finance ? ['cost' => round($order->timeEntries()->get()->sum('cost'), 2)] : [])],
            'timeUsers' => $user->can('manage-installations') ? User::query()->whereIn('role', ['technician', 'admin'])->orderBy('name')->get(['id', 'name']) : [],
            'otherTimer' => TimeEntry::query()->with('workOrder:id,number')->where('user_id', $user->id)->where('work_order_id', '!=', $order->id)->whereNull('ended_at')->first()?->workOrder?->only(['id', 'number']),
            'timeDefaults' => $finance ? ['hourly_cost' => config('work.default_hourly_cost'), 'mileage_rate' => config('work.mileage_rate')] : null,
        ];
    }

    private function history(WorkOrder $order): array
    {
        return [
            'content' => AuditLog::query()->where('auditable_type', WorkOrder::class)->where('auditable_id', $order->id)->with('user:id,name')->latest()->latest('id')->paginate(15, ['id', 'user_id', 'event', 'new_values', 'created_at'])->withQueryString()
                ->through(fn (AuditLog $log) => [...$log->only(['id', 'event', 'created_at']), 'user' => $log->user?->only(['name']),
                    'confirmation' => $log->event === 'schedule_warning_confirmed' ? $log->new_values : null]),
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

    private function unlinkedActivities(Request $request, array $filters, $start, $end)
    {
        return CrmActivity::query()->whereNull('work_order_id')
            ->when(! $request->user()->hasRole('admin'), fn ($q) => $q->where('assigned_user_id', $request->user()->id))
            ->when($filters['owner'] ?? null, fn ($q, $id) => $q->where('assigned_user_id', $id))
            ->when($filters['installation'] ?? null, fn ($q, $id) => $q->where('installation_id', $id))
            ->when($filters['vehicle'] ?? null, fn ($q, $id) => $q->where('vehicle_id', $id))
            ->when($filters['kind'] ?? null, fn ($q, $kind) => $kind === 'survey' ? $q->where('type', 'visit') : $q->whereRaw('1 = 0'))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status === 'planned' ? 'pending' : $status))
            ->where(fn ($q) => $q->where(fn ($q) => $q->whereInstant('starts_at', '<=', $end)->whereInstant('due_at', '>=', $start))
                ->orWhere(fn ($q) => $q->whereNull('starts_at')->whereBetween('due_at', [$start, $end]))
                ->orWhere(fn ($q) => $q->whereNull('due_at')->whereBetween('starts_at', [$start, $end])))
            ->with(['assignedUser:id,name', 'vehicle:id,registration,name,status'])->orderBy('starts_at')->limit(200)
            ->get(['id', 'title', 'type', 'status', 'priority', 'starts_at', 'due_at', 'assigned_user_id', 'installation_id', 'opportunity_id', 'vehicle_id', 'vehicle_required']);
    }

    public function agenda(Request $request): array
    {
        [$filters,$start,$end] = $this->range($request);
        $query = $this->base($request);
        foreach (['owner' => 'assigned_user_id', 'installation' => 'installation_id', 'vehicle' => 'vehicle_id', 'kind' => 'kind', 'status' => 'status'] as $key => $column) {
            $query->when($filters[$key] ?? null, fn ($q, $value) => $q->where($column, $value));
        }
        $orders = $this->rows($query)->whereInstant('scheduled_start', '<=', $end)->where(fn ($q) => $q->whereInstant('scheduled_end', '>', $start)->orWhere(fn ($s) => $s->whereNull('scheduled_end')->whereInstant('scheduled_start', '>=', $start)))->orderBy('scheduled_start')->limit(500)->get();
        $activities = $this->unlinkedActivities($request, $filters, $start, $end);

        return [...$this->common($request), 'filters' => $filters, 'orders' => $orders, 'activities' => $activities, 'range' => $this->navigation($filters, $start, $end), 'truncated' => $orders->count() === 500 || $activities->count() === 200];
    }
}
