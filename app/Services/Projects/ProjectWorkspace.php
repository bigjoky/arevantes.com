<?php

namespace App\Services\Projects;

use App\Http\Controllers\InstallationAiController;
use App\Models\AuditLog;
use App\Models\Installation;
use App\Models\MaintenancePlan;
use App\Models\Person;
use App\Models\SerialNumber;
use App\Models\ServiceTicket;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderAttachment;
use App\Services\Operations\ProjectProfitability;
use App\Services\Security\AssignedRecordAccess;
use App\Support\BusinessLineCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class ProjectWorkspace
{
    public const STATUSES = ['lead', 'survey_booked', 'quoted', 'approved', 'scheduled', 'in_progress', 'completed', 'cancelled'];

    public const PHASES = ['preparation', 'execution', 'completed', 'after_sales', 'cancelled', 'other'];

    private const FIELDS = ['id', 'person_id', 'commercial_user_id', 'technician_user_id', 'project_reference', 'site_name', 'service_type', 'status', 'system_power_kw', 'survey_date', 'scheduled_date', 'completed_date', 'site_address_line_1', 'site_city', 'site_province_state', 'created_at', 'updated_at'];

    /** Preserve the assignment scope of the existing service/work-order workspaces. */
    private function assigned(Builder|Relation $query): Builder|Relation
    {
        if (request()->user()->hasRole('technician')) {
            return $query->getModel() instanceof WorkOrder
                ? $query->where('assigned_user_id', request()->user()->id)
                : $query->where(fn ($s) => $s->where('assigned_user_id', request()->user()->id)->orWhereNull('assigned_user_id'));
        }

        return $query;
    }

    private function phaseSql(): string
    {
        $service = '0 = 1';
        if (Gate::allows('manage-operations')) {
            $assignment = request()->user()->hasRole('technician') ? ' AND (assigned_user_id = '.(int) request()->user()->id.' OR assigned_user_id IS NULL)' : '';
            $service = "(EXISTS (SELECT 1 FROM maintenance_plans WHERE installation_id = installations.id AND is_active = true$assignment) OR EXISTS (SELECT 1 FROM service_tickets WHERE installation_id = installations.id AND status NOT IN ('resolved','closed')$assignment))";
        }

        return "CASE WHEN status = 'cancelled' THEN 'cancelled' WHEN status = 'completed' AND $service THEN 'after_sales' WHEN status = 'completed' THEN 'completed' WHEN status = 'in_progress' THEN 'execution' WHEN status IN ('lead','survey_booked','quoted','approved','scheduled') THEN 'preparation' ELSE 'other' END";
    }

    private function filters(Request $request): array
    {
        $validator = Validator::make($request->query(), [
            'search' => ['nullable', 'string', 'max:150'], 'status' => ['nullable', Rule::in(self::STATUSES)],
            'phase' => ['nullable', Rule::in(self::PHASES)], 'service_type' => ['nullable', Rule::in(BusinessLineCatalog::INSTALLATION_TYPES)],
            'customer' => ['nullable', 'integer', 'exists:people,id'], 'technician' => ['nullable', 'integer', 'exists:users,id'],
            'project' => ['nullable', 'integer', 'exists:installations,id'],
            'created_from' => ['nullable', 'date'], 'created_to' => ['nullable', 'date'],
            'date_from' => ['nullable', 'date'], 'date_to' => ['nullable', 'date', Rule::when($request->filled('date_from'), 'after_or_equal:date_from')],
            'sort' => ['nullable', Rule::in(['project_reference', 'site_name', 'scheduled_date', 'completed_date', 'created_at', 'status'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])], 'per_page' => ['nullable', Rule::in([10, 15, 30, 50])],
            'page' => ['nullable', 'integer', 'min:1'], 'period' => ['nullable', Rule::in(['month', 'quarter', 'year', 'last12'])],
            'year' => ['nullable', 'integer', 'between:2000,2100'],
            'service_state' => ['nullable', Rule::in(['review', 'follow_up', 'incidents', 'none'])],
        ]);
        abort_if($validator->fails(), 422, $validator->errors()->first());
        $filters = $validator->validated();
        abort_if(($filters['phase'] ?? null) === 'after_sales' && Gate::denies('manage-operations'), 403);

        return $filters;
    }

    private function apply(Builder $query, array $filters): Builder
    {
        if ($search = $filters['search'] ?? null) {
            $query->where(fn ($q) => $q->whereSearch('project_reference', $search)->orWhereSearch('site_name', $search)->orWhereSearch('site_address_line_1', $search)
                ->orWhereHas('customer', fn ($c) => $c->whereSearch('company_name', $search)->orWhereSearch(DB::raw("first_name || ' ' || COALESCE(last_name, '')"), $search)));
        }
        foreach (['status' => 'status', 'service_type' => 'service_type', 'customer' => 'person_id', 'technician' => 'technician_user_id', 'project' => 'id'] as $key => $column) {
            if (filled($filters[$key] ?? null)) {
                $query->where($column, $filters[$key]);
            }
        }
        if ($phase = $filters['phase'] ?? null) {
            $query->whereRaw($this->phaseSql().' = ?', [$phase]);
        }
        foreach (['date_from' => '>=', 'date_to' => '<='] as $key => $operator) {
            if (filled($filters[$key] ?? null)) {
                $query->whereDate('scheduled_date', $operator, $filters[$key]);
            }
        }

        foreach (['created_from' => '>=', 'created_to' => '<='] as $key => $operator) {
            if (filled($filters[$key] ?? null)) {
                $query->whereDate('installations.created_at', $operator, $filters[$key]);
            }
        }

        return $query;
    }

    public function listing(Request $request): array
    {
        $filters = $this->filters($request);
        $query = $this->apply(Installation::query(), $filters);
        $counts = (clone $query)->selectRaw($this->phaseSql().' as phase, COUNT(*) as total')->groupBy('phase')->pluck('total', 'phase');
        $records = $query->with(['customer:id,first_name,last_name,company_name', 'technician:id,name'])
            ->select(self::FIELDS)->selectRaw($this->phaseSql().' as phase')->orderBy($filters['sort'] ?? 'created_at', $filters['direction'] ?? 'desc')->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 15))->withQueryString();
        $items = $records->getCollection()->map(fn ($record) => $this->row($record))->all();

        return ['items' => $items, 'pagination' => collect($records->toArray())->except('data')->all(), 'filters' => $filters,
            'counts' => $counts, 'customers' => Person::withTrashed()->whereIn('id', Installation::query()->select('person_id'))->orderBy('first_name')->get(['id', 'first_name', 'last_name', 'company_name']),
            'technicians' => User::whereIn('id', Installation::query()->select('technician_user_id'))->orderBy('name')->get(['id', 'name']),
            'permissions' => $this->permissions()];
    }

    private function permissions(): array
    {
        return ['catalog' => Gate::allows('manage-catalog'), 'manage' => Gate::allows('manage-installations'), 'quotes' => Gate::allows('manage-quotes'),
            'customer' => Gate::allows('manage-customers'), 'planning' => Gate::allows('manage-operations'),
            'finance' => request()->user()->hasRole('admin') && Gate::allows('manage-quotes') && Gate::allows('view-finance'),
            'assets' => Gate::allows('manage-installation-assets'), 'sync' => Gate::allows('sync-installations'), 'ai' => Gate::allows('use-ai')];
    }

    private function row(Installation $record): array
    {
        $row = $record->only(self::FIELDS);
        $row['customer_name'] = trim(($record->customer?->first_name ?? '').' '.($record->customer?->last_name ?? ''));
        $row['customer_company'] = $record->customer?->company_name;
        $row['phase'] = $record->getAttribute('phase');
        $row['technician_name'] = $record->technician?->name;
        $row['system_power_kw'] = in_array($record->service_type, ['solar', 'solar_pv'], true) ? $record->system_power_kw : null;
        foreach (['survey_date', 'scheduled_date', 'completed_date'] as $date) {
            $row[$date] = $record->$date?->toDateString();
        }

        return $row;
    }

    public function dashboard(Request $request): array
    {
        $filters = $this->filters($request);
        $end = now()->endOfDay();
        $start = match ($filters['period'] ?? 'last12') {
            'month' => now()->startOfMonth(), 'quarter' => now()->startOfQuarter(),
            'year' => Carbon::create((int) ($filters['year'] ?? now()->year), 1, 1)->startOfDay(),
            default => now()->startOfMonth()->subMonthsNoOverflow(11),
        };
        if (($filters['period'] ?? null) === 'year') {
            $end = $start->copy()->endOfYear();
        }
        $query = Installation::query()->whereBetween('installations.created_at', [$start, $end]);
        $canSeeQuoteValues = $request->user()->hasRole('admin') && Gate::allows('manage-quotes') && Gate::allows('view-finance');
        $value = $canSeeQuoteValues ? ", SUM(COALESCE((SELECT amount FROM quotes WHERE quotes.installation_id = installations.id AND status = 'accepted' ORDER BY id DESC LIMIT 1), estimated_budget, 0)) as value" : '';
        $groups = (clone $query)->selectRaw($this->phaseSql()." as phase, COUNT(*) as total, SUM(CASE WHEN service_type IN ('solar','solar_pv') AND status = 'in_progress' THEN COALESCE(system_power_kw,0) ELSE 0 END) as power$value")->groupBy('phase')->get()->keyBy('phase');
        $types = (clone $query)->selectRaw('service_type as type, COUNT(*) as total')->groupBy('service_type')->get();
        $month = DB::getDriverName() === 'pgsql' ? "to_char(scheduled_date, 'YYYY-MM')" : "strftime('%Y-%m', scheduled_date)";
        $power = (clone $query)->whereIn('service_type', ['solar', 'solar_pv'])->where('status', 'in_progress')->whereNotNull('system_power_kw')->whereBetween('scheduled_date', [$start->toDateString(), $end->toDateString()])
            ->selectRaw("$month as month, SUM(system_power_kw) as power")->groupBy('month')->orderBy('month')->get();
        $months = collect();
        for ($date = $start->copy()->startOfMonth(); $date->lte($end); $date = $date->addMonth()) {
            $key = $date->format('Y-m');
            $months->push(['month' => $key, 'power' => (float) ($power->firstWhere('month', $key)?->power ?? 0)]);
        }
        $ids = (clone $query)->select('installations.id');
        $dates = collect();
        foreach (['survey_date' => 'Visita técnica', 'scheduled_date' => 'Inicio programado'] as $field => $label) {
            $events = (clone $query)->whereDate($field, '>=', today())->where('status', '!=', 'cancelled')
                ->orderBy($field)->limit(6)->get(['id', 'project_reference', $field]);
            $dates = $dates->concat($events->map(fn ($record) => ['title' => $label, 'reference' => $record->project_reference ?: 'Proyecto '.$record->id, 'date' => $record->$field->toISOString(), 'href' => '/execution/projects/'.$record->id]));
        }
        if (Gate::allows('manage-operations')) {
            $orders = $this->assigned(WorkOrder::query())->whereIn('installation_id', $ids)->whereNotIn('status', ['completed', 'cancelled'])->where('scheduled_start', '>=', now())->with('installation:id,project_reference')->orderBy('scheduled_start')->limit(6)->get();
            $dates = $dates->concat($orders->map(fn ($order) => ['title' => $order->title, 'reference' => $order->installation?->project_reference, 'date' => $order->scheduled_start->toISOString(), 'href' => '/work-orders?work_order='.$order->id]));
            $plans = $this->assigned(MaintenancePlan::query())->whereIn('installation_id', $ids)->whereHas('installation', fn ($q) => $q->where('status', 'completed'))->where('is_active', true)->whereDate('next_due_on', '>=', today())->with('installation:id,project_reference')->orderBy('next_due_on')->limit(6)->get();
            $dates = $dates->concat($plans->map(fn ($plan) => ['title' => $plan->name, 'reference' => $plan->installation?->project_reference, 'date' => $plan->next_due_on->toISOString(), 'href' => '/maintenance?installation='.$plan->installation_id]));
        }

        return ['filters' => $filters, 'period' => ['from' => $start->toDateString(), 'to' => $end->toDateString()],
            'total' => (int) $groups->sum('total'), 'groups' => $groups->map(fn ($g) => ['total' => (int) $g->total])->all(),
            'value' => $canSeeQuoteValues ? (string) $groups->reject(fn ($group, $key) => $key === 'cancelled')->sum('value') : null,
            'valueMissingCount' => $canSeeQuoteValues ? (clone $query)->where('status', '!=', 'cancelled')->whereNull('estimated_budget')->whereDoesntHave('quotes', fn ($q) => $q->where('status', 'accepted')->whereNotNull('amount'))->count() : null,
            'power' => (float) $groups->sum('power'), 'powerSeries' => $months, 'powerDatedCount' => (clone $query)->whereIn('service_type', ['solar', 'solar_pv'])->where('status', 'in_progress')->whereNotNull('system_power_kw')->whereBetween('scheduled_date', [$start->toDateString(), $end->toDateString()])->count(),
            'types' => $types, 'upcoming' => $dates->sortBy('date')->take(6)->values(), 'permissions' => $this->permissions()];
    }

    public function detail(Request $request, Installation $installation): array
    {
        $tab = $request->query('tab', 'summary');
        // Quotes of a project belong to its commercial; other non-administrators do not see them.
        $canSeeQuotes = Gate::allows('manage-quotes') && ($request->user()->hasRole('admin') || (string) $installation->commercial_user_id === (string) $request->user()->id);
        abort_unless(in_array($tab, ['summary', 'quote', 'installations', 'planning', 'documents', 'equipment', 'costs', 'activity'], true), 422);
        if ($tab === 'quote') {
            abort_unless($canSeeQuotes, 403);
        }
        if ($tab === 'planning') {
            abort_unless(Gate::allows('manage-operations'), 403);
        }
        if ($tab === 'costs') {
            abort_unless($canSeeQuotes && Gate::allows('view-finance'), 403);
        }
        // Retired tabs whose content is part of the summary; saved links keep working.
        if (in_array($tab, ['quote', 'installations'], true)) {
            $tab = 'summary';
        }
        $installation->load(['customer:id,first_name,last_name,company_name', 'technician:id,name', 'commercial:id,name', 'people:id,first_name,last_name,company_name,email,phone']);
        $record = $this->row($installation);
        $record['site_notes'] = $installation->site_notes;
        $record['cadastral_reference'] = $installation->cadastral_reference;
        $record['legalisation'] = [
            ...$installation->only(['cups', 'cau', 'cie_number', 'commissioning_reference']),
            'cie_date' => $installation->cie_date?->toDateString(),
            'commissioning_date' => $installation->commissioning_date?->toDateString(),
        ];
        $record['technical_notes'] = $installation->technical_notes;
        $record['commercial_name'] = $installation->commercial?->name;
        $record['address'] = $this->address($installation);
        $record['coordinates'] = $installation->site_latitude !== null && $installation->site_longitude !== null ? $installation->site_latitude.','.$installation->site_longitude : null;
        $record['people'] = $installation->people->map(fn ($p) => ['id' => $p->id, 'name' => $p->company_name ?: trim($p->first_name.' '.$p->last_name), 'email' => $p->email, 'phone' => $p->phone, 'role' => $p->pivot->role, 'ownership_percentage' => $p->pivot->ownership_percentage, 'is_primary' => (bool) $p->pivot->is_primary])->all();
        $quoteFields = ['id', 'number', 'status', 'accepted_at', 'person_id', 'opportunity_id'];
        if (Gate::allows('view-finance') && Gate::allows('manage-quotes')) {
            $quoteFields[] = 'amount';
        }
        $quote = $canSeeQuotes ? $installation->quotes()->where('status', 'accepted')->latest('id')->first($quoteFields) : null;
        $opportunity = Gate::allows('manage-customers') ? ($quote?->opportunity_id ? $quote->opportunity()->first(['id', 'code', 'title']) : $installation->opportunities()->latest('id')->first(['id', 'code', 'title'])) : null;
        if ($opportunity && ! app(AssignedRecordAccess::class)->ownsOpportunity($request->user(), $opportunity)) {
            $opportunity = null;
        }
        $records = null;
        if ($tab === 'planning') {
            $records = $this->assigned($installation->workOrders())->with('assignedUser:id,name')->select(['id', 'installation_id', 'assigned_user_id', 'number', 'title', 'status', 'scheduled_start', 'scheduled_end'])->latest('scheduled_start')->paginate(15, ['*'], 'section_page')->withQueryString();
        } elseif ($tab === 'equipment') {
            $records = $installation->assets()->with(['product:id,name,sku', 'serial:id,serial_number,warranty_starts_on,warranty_ends_on', 'replacement:id,asset_tag,name', 'events', 'rmas.workOrder:id,number,title', 'rmas.serviceTicket:id,number,title'])->latest()->paginate(15, ['*'], 'section_page')->withQueryString()
                ->through(fn ($asset) => [...$asset->only(['id', 'asset_tag', 'name', 'category', 'manufacturer', 'model', 'status', 'commissioned_at']), 'product' => $asset->product,
                    'replacement' => $asset->replacement?->only(['asset_tag', 'name']), 'rmas' => $asset->rmas,
                    'last_event' => $asset->events->sortByDesc('occurred_at')->first()?->only(['summary', 'occurred_at']),
                    'serial_number' => $asset->serial_number ?: $asset->serial?->serial_number,
                    'warranty_ends_on' => ($asset->warranty_ends_on ?: $asset->serial?->warranty_ends_on)?->toDateString()]);
        } elseif ($tab === 'documents' && Gate::allows('manage-operations')) {
            $records = WorkOrderAttachment::query()->whereHas('workOrder', fn ($q) => $this->assigned($q)->where('installation_id', $installation->id))->select('id', 'work_order_id', 'original_name', 'kind', 'mime_type', 'size', 'created_at')->latest()->paginate(15, ['*'], 'section_page')->withQueryString();
        } elseif ($tab === 'activity') {
            $records = AuditLog::with('user:id,name')->where(fn ($q) => $q->where(fn ($q) => $q->where('auditable_type', Installation::class)->where('auditable_id', $installation->id))
                ->when(Gate::allows('manage-operations'), fn ($q) => $q->orWhere(fn ($q) => $q->where('auditable_type', WorkOrder::class)->whereIn('auditable_id', $this->assigned($installation->workOrders())->select('id')))))
                ->select('id', 'user_id', 'event', 'created_at')->latest()->paginate(15, ['*'], 'section_page')->withQueryString();
        }
        $dossiers = $installation->engineeringDossiers()->latest()->limit(5)->get(['id', 'code', 'title', 'status']);
        $materialRequested = Gate::allows('view-purchases') ? $installation->purchaseDocuments()->where('type', 'purchase_order')->whereNotIn('status', ['draft', 'cancelled'])->min('created_at') : null;

        $technicalFields = match ($installation->service_type) {
            'solar', 'solar_pv' => ['panel_count' => 'Paneles registrados', 'inverter_brand' => 'Inversor registrado', 'battery_capacity_kwh' => 'Batería registrada (kWh)'],
            'electrical' => ['electrical_scope' => 'Alcance eléctrico', 'electrical_voltage_v' => 'Tensión (V)', 'electrical_phase' => 'Fases', 'contracted_power_kw' => 'Potencia contratada (kW)', 'electrical_certificate_required' => 'Certificado eléctrico requerido'],
            'security' => ['security_system_type' => 'Sistema de seguridad', 'security_zones' => 'Zonas', 'security_monitoring_mode' => 'Supervisión', 'security_grade' => 'Grado'],
            'ev_charger' => ['charger_power_kw' => 'Potencia del cargador (kW)', 'charger_connector_type' => 'Conector'],
            'hvac' => ['hvac_system_type' => 'Sistema de climatización'],
            default => [],
        };
        $codes = ['electrical_phase', 'security_monitoring_mode', 'security_grade'];
        $technical = collect($technicalFields)->map(fn ($label, $field) => ['label' => $label, 'value' => in_array($field, $codes, true) && $installation->$field ? str_replace('_', ' ', $installation->$field) : $installation->$field])->values()->all();
        $permissions = [...$this->permissions(), 'quotes' => $canSeeQuotes];

        return ['technical' => $technical, 'journey' => app(ProjectJourney::class)->for($request->user(), $installation), 'installation' => $record, 'quote' => $quote, 'opportunity' => $opportunity, 'tab' => $tab,
            'records' => $records, 'dossiers' => $dossiers, 'permissions' => $permissions,
            ...$this->tabData($installation, $tab, $permissions, $quoteFields),
            'costs' => $tab === 'costs' ? app(ProjectProfitability::class)->for($installation) : null,
            'milestones' => ['created' => $installation->created_at?->toISOString(), 'survey' => $installation->survey_date?->toDateString(), 'accepted' => $quote?->accepted_at?->toISOString(), 'materials' => $materialRequested, 'scheduled' => $installation->scheduled_date?->toDateString(), 'completed' => $installation->status === 'completed' ? $installation->completed_date?->toDateString() : null]];
    }

    /**
     * What each tab needs besides its records. Lists that only an open dialog uses are loaded on demand.
     *
     * @param  array<string, bool>  $permissions
     * @param  list<string>  $quoteFields
     * @return array<string, mixed>
     */
    private function tabData(Installation $installation, string $tab, array $permissions, array $quoteFields): array
    {
        return match ($tab) {
            'summary' => [
                'quotes' => $permissions['quotes'] ? $installation->quotes()->latest('id')->limit(15)->get($quoteFields) : [],
                'latestAiGeneration' => $permissions['ai'] ? InstallationAiController::payload($installation->aiGenerations()->latest()->first()) : null,
                'customers' => $permissions['manage'] ? Inertia::optional(fn () => Person::query()->where('category', 'customer')->orderBy('first_name')->orderBy('last_name')
                    ->get(['id', 'first_name', 'last_name', 'company_name'])->map(fn (Person $person) => ['id' => $person->id, 'name' => $person->company_name ?: trim($person->first_name.' '.$person->last_name)])->all()) : null,
                'deletionBlockers' => $permissions['manage'] ? Inertia::optional(fn () => app(ProjectDeletion::class)->blockers($installation)) : null,
            ],
            'planning' => [
                'activities' => $installation->activities()->whereNull('work_order_id')->with('assignedUser:id,name')->latest()->limit(20)->get(['id', 'installation_id', 'assigned_user_id', 'type', 'title', 'status', 'due_at']),
            ],
            'equipment' => [
                'monitoring' => $this->monitoring($installation),
                'assetOptions' => $permissions['assets'] ? [
                    'serials' => SerialNumber::with('product:id,name,sku')->where('installation_id', $installation->id)->whereDoesntHave('installationAsset')->get(),
                    'workOrders' => $installation->workOrders()->latest()->get(['id', 'number', 'title']),
                    'tickets' => $installation->serviceTickets()->latest()->get(['id', 'number', 'title']),
                    'purchases' => $installation->purchaseDocuments()->latest()->get(['id', 'number']),
                ] : null,
            ],
            'costs' => [
                'advance' => ['estimated_budget' => $installation->estimated_budget, 'status' => $installation->financial_status, 'cleared_at' => $installation->financially_cleared_at?->toIso8601String()],
            ],
            default => [],
        };
    }

    /** @return array{stations: list<array<string, mixed>>, history: mixed, alerts: mixed} */
    private function monitoring(Installation $installation): array
    {
        $stations = [];
        foreach (['deye' => 'deye_station_id', 'huawei' => 'huawei_station_code'] as $provider => $code) {
            if ($installation->$code) {
                $stations[] = [
                    'provider' => $provider, 'code' => $installation->$code, 'name' => $installation->{$provider.'_station_name'},
                    'status' => $installation->{$provider.'_status'}, 'message' => $installation->{$provider.'_status_message'},
                    'current_power_kw' => $installation->{$provider.'_current_power_kw'}, 'today_energy_kwh' => $installation->{$provider.'_today_energy_kwh'},
                    'synced_at' => $installation->{$provider.'_synced_at'}?->toIso8601String(),
                ];
            }
        }

        return [
            'stations' => $stations,
            'history' => $stations ? $installation->monitoringReadings()->latest('recorded_at')->limit(288)->get()->reverse()->values()->map(fn ($reading) => [
                ...$reading->only(['provider', 'status', 'current_power_kw', 'today_energy_kwh']), 'recorded_at' => $reading->recorded_at->toIso8601String(),
            ]) : [],
            'alerts' => $installation->monitoringAlerts()->latest('started_at')->limit(20)->get(),
        ];
    }

    private function address(Installation $installation): ?string
    {
        $street = trim($installation->site_address_line_1.' '.$installation->site_street_number);
        $town = trim($installation->site_postal_code.' '.($installation->site_locality ?: $installation->site_city));
        $city = $installation->site_locality && $installation->site_locality !== $installation->site_city ? $installation->site_city : null;

        return implode(', ', array_filter([$street, $installation->site_address_line_2, $town, $city, $installation->site_province_state, $installation->site_country])) ?: null;
    }

    public function afterSales(Request $request): array
    {
        $filters = $this->filters($request);
        $query = $this->apply(Installation::query()->where('status', 'completed'), $filters);
        $ticketIds = $this->assigned(ServiceTicket::query())->whereNotIn('status', ['resolved', 'closed'])->whereNotNull('installation_id')->select('installation_id');
        $plans = $this->assigned(MaintenancePlan::query())->where('is_active', true)->whereNotNull('installation_id');
        $reviewIds = (clone $plans)->whereDate('next_due_on', '<=', today())->select('installation_id');
        $planIds = (clone $plans)->select('installation_id');
        $state = $filters['service_state'] ?? '';
        if ($state === 'incidents') {
            $query->whereIn('id', $ticketIds);
        } elseif ($state === 'review') {
            $query->whereIn('id', $reviewIds);
        } elseif ($state === 'follow_up') {
            $query->whereIn('id', $planIds);
        } elseif ($state === 'none') {
            $query->whereNotIn('id', $planIds)->whereNotIn('id', $ticketIds);
        }
        $scope = (clone $query)->select('installations.id');
        $counts = ['total' => (clone $query)->count(), 'incidents' => (clone $query)->whereIn('id', $ticketIds)->count(), 'review' => (clone $query)->whereIn('id', $reviewIds)->count(), 'follow_up' => (clone $query)->whereIn('id', $planIds)->count()];
        $records = $query->with(['customer:id,first_name,last_name,company_name', 'technician:id,name'])->select(self::FIELDS)->orderBy($filters['sort'] ?? 'completed_date', $filters['direction'] ?? 'desc')->orderByDesc('id')->paginate((int) ($filters['per_page'] ?? 15))->withQueryString();
        $pageIds = $records->getCollection()->pluck('id');
        $open = $this->assigned(ServiceTicket::query())->whereIn('installation_id', $pageIds)->whereNotIn('status', ['resolved', 'closed'])->selectRaw('installation_id, COUNT(*) as total')->groupBy('installation_id')->pluck('total', 'installation_id');
        $dates = (clone $plans)->whereIn('installation_id', $pageIds)->selectRaw('installation_id, MIN(next_due_on) as next_review, MAX(last_completed_on) as last_review')->groupBy('installation_id')->get()->keyBy('installation_id');
        $items = $records->getCollection()->map(fn ($i) => [...$this->row($i), 'open_tickets' => (int) ($open[$i->id] ?? 0), 'next_review' => $dates->get($i->id)?->next_review ? Carbon::parse($dates->get($i->id)->next_review)->toDateString() : null, 'last_review' => $dates->get($i->id)?->last_review ? Carbon::parse($dates->get($i->id)->last_review)->toDateString() : null, 'has_plan' => $dates->has($i->id), 'service_state' => ($open[$i->id] ?? 0) > 0 ? 'Incidencias' : ($dates->get($i->id)?->next_review && Carbon::parse($dates->get($i->id)->next_review)->lte(today()) ? 'Revisión pendiente' : ($dates->has($i->id) ? 'En seguimiento' : 'Sin plan registrado'))])->all();
        $upcoming = (clone $plans)->whereIn('installation_id', $scope)->with('installation:id,project_reference,site_name')->orderBy('next_due_on')->limit(6)->get(['id', 'installation_id', 'name', 'next_due_on']);
        $tickets = $this->assigned(ServiceTicket::query())->whereIn('installation_id', $scope)->whereNotIn('status', ['resolved', 'closed'])->with('installation:id,project_reference,site_name')->orderByRaw("CASE priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 ELSE 2 END")->oldest()->limit(6)->get(['id', 'installation_id', 'number', 'title', 'priority', 'status', 'created_at']);

        return ['items' => $items, 'pagination' => collect($records->toArray())->except('data')->all(), 'filters' => $filters, 'counts' => $counts, 'upcoming' => $upcoming, 'tickets' => $tickets, 'permissions' => $this->permissions()];
    }
}
