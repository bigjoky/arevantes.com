<?php

namespace App\Services\AfterSales;

use App\Models\Installation;
use App\Models\InstallationAsset;
use App\Models\MaintenancePlan;
use App\Models\SerialNumber;
use App\Models\ServiceTicket;
use App\Models\User;
use App\Services\Security\AfterSalesAccess;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Paginated lists, quick-filter counts and indicators of the after-sales sections. */
class AfterSalesLists
{
    private const STATUSES = [
        'tickets' => ['pending', 'overdue', 'unassigned', 'resolved'],
        'maintenance' => ['due', 'active', 'unassigned', 'paused'],
        'contracts' => ['renewal', 'active', 'expired', 'paused'],
        'assets' => ['expiring', 'expired', 'undated'],
    ];

    public function __construct(private readonly AfterSalesAccess $access) {}

    /** @return array<string, mixed> */
    public function filters(Request $request, string $section): array
    {
        $validator = Validator::make($request->query(), [
            'search' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', Rule::in(self::STATUSES[$section])],
            'priority' => ['nullable', Rule::in(['low', 'normal', 'high', 'urgent'])],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
            'installation' => ['nullable', 'integer', 'exists:installations,id'],
            'ticket' => ['nullable', 'integer'],
            'plan' => ['nullable', 'integer'],
            'view' => ['nullable', Rule::in(['equipment', 'warranties'])],
            'per_page' => ['nullable', Rule::in([10, 15, 30, 50])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        abort_if($validator->fails(), 422, $validator->errors()->first());

        return collect($validator->validated())->reject(fn ($value) => blank($value))->all();
    }

    /** @return array{0: LengthAwarePaginator, 1: array<string, int>, 2: array<string, mixed>} */
    public function tickets(User $user, array $filters): array
    {
        $scope = $this->ownWork(ServiceTicket::query(), $user)
            ->when($filters['installation'] ?? null, fn (Builder $query, $id) => $query->where('installation_id', $id));
        $query = (clone $scope)
            ->when($filters['ticket'] ?? null, fn (Builder $query, $id) => $query->whereKey($id))
            ->when($filters['priority'] ?? null, fn (Builder $query, $priority) => $query->where('priority', $priority))
            ->when($filters['assigned_to'] ?? null, fn (Builder $query, $id) => $query->where('assigned_user_id', $id))
            ->when($filters['search'] ?? null, fn (Builder $query, $search) => $query->where(fn (Builder $query) => $query
                ->whereSearch('number', $search)->orWhereSearch('title', $search)
                ->orWhereHas('installation', fn (Builder $query) => $this->matchInstallation($query, $search))));
        $states = [
            'pending' => fn (Builder $query) => $query->whereNotIn('status', ['resolved', 'closed']),
            'overdue' => fn (Builder $query) => $query->whereNotIn('status', ['resolved', 'closed'])->where(fn (Builder $query) => $query
                ->where('resolution_due_at', '<', now())
                ->orWhere(fn (Builder $query) => $query->whereNull('first_responded_at')->where('first_response_due_at', '<', now()))),
            'unassigned' => fn (Builder $query) => $query->whereNotIn('status', ['resolved', 'closed'])->whereNull('assigned_user_id'),
            'resolved' => fn (Builder $query) => $query->whereIn('status', ['resolved', 'closed']),
        ];
        [$counts, $query] = $this->byStatus($query, $states, $filters);

        $page = $this->paginate($query
            ->with(['installation:id,project_reference,site_name,service_type', 'assignedUser:id,name', 'workOrder:id,number,status'])
            ->orderByRaw("case when status in ('resolved','closed') then 1 else 0 end")
            ->orderByRaw("case priority when 'urgent' then 0 when 'high' then 1 when 'normal' then 2 else 3 end")
            ->latest()->latest('id'), $filters);

        return [$page, $counts, $this->ticketMetrics($scope)];
    }

    /** @return array{0: LengthAwarePaginator, 1: array<string, int>, 2: array<string, mixed>} */
    public function plans(User $user, array $filters, bool $contracts): array
    {
        $scope = $this->ownWork(MaintenancePlan::query(), $user)
            ->when($filters['installation'] ?? null, fn (Builder $query, $id) => $query->where('installation_id', $id));
        $renewals = (clone $scope)->where('is_active', true)->whereNull('renewal_opportunity_id')->whereNotNull('contract_ends_on')
            ->get(['id', 'contract_ends_on', 'renewal_notice_days'])
            ->filter(fn (MaintenancePlan $plan) => $plan->contract_ends_on->lessThanOrEqualTo(today()->addDays((int) $plan->renewal_notice_days)))
            ->modelKeys();
        $query = (clone $scope)
            ->when($filters['plan'] ?? null, fn (Builder $query, $id) => $query->whereKey($id))
            ->when($filters['assigned_to'] ?? null, fn (Builder $query, $id) => $query->where('assigned_user_id', $id))
            ->when($filters['search'] ?? null, fn (Builder $query, $search) => $query->where(fn (Builder $query) => $query
                ->whereSearch('name', $search)
                ->orWhereHas('installation', fn (Builder $query) => $this->matchInstallation($query, $search))));
        $active = fn (Builder $query) => $query->where('is_active', true);
        $states = $contracts ? [
            'renewal' => fn (Builder $query) => $query->whereKey($renewals),
            'active' => $active,
            'expired' => fn (Builder $query) => $query->whereDate('contract_ends_on', '<', today()),
            'paused' => fn (Builder $query) => $query->where('is_active', false),
        ] : [
            'due' => fn (Builder $query) => $query->where('is_active', true)->whereDate('next_due_on', '<=', today()),
            'active' => $active,
            'unassigned' => fn (Builder $query) => $query->where('is_active', true)->whereNull('assigned_user_id'),
            'paused' => fn (Builder $query) => $query->where('is_active', false),
        ];
        [$counts, $query] = $this->byStatus($query, $states, $filters);

        $query->with([
            'installation:id,project_reference,site_name', 'assignedUser:id,name', 'template:id,name,kind',
            'coveredAssets:id,installation_id,asset_tag,name,category', 'preventiveMaterials.product:id,sku,name,supply_criticality',
            'versions' => fn ($query) => $query->select(['id', 'maintenance_plan_id', 'version', 'change_note', 'created_by', 'created_at']),
            'versions.creator:id,name', 'cycleCommitments.approver:id,name',
            'cycleCommitments.completer:id,name',
            'cycleCommitments.billing.invoice:id,number,status,amount,paid_amount,due_date',
            'cycleCommitments.billing.preparer:id,name',
            'cycleCommitments.communications.confirmer:id,name',
            'cycleCommitments.communications.sender:id,name',
            'cycleCommitments.serviceTicket:id,number,status',
            'cycleCommitments.workOrder:id,number,status,scheduled_start,scheduled_end',
            'cycleCommitments.scheduleRevisions',
            'renewalOpportunity:id,code,title,stage',
        ])->orderByRaw('case when is_active then 0 else 1 end');
        if ($contracts) {
            $query->orderByRaw('case when contract_ends_on is null then 1 else 0 end')->orderBy('contract_ends_on');
        }

        return [$this->paginate($query->orderBy('next_due_on')->orderBy('id'), $filters), $counts, [
            'total' => (clone $scope)->count(),
            'due' => (clone $scope)->where('is_active', true)->whereDate('next_due_on', '<=', today())->count(),
            'active' => (clone $scope)->where('is_active', true)->count(),
            'renewals_due' => count($renewals),
            'annual_recurring_value' => $contracts && $user->can('view-finance')
                ? round((clone $scope)->where('is_active', true)->whereNotNull('billing_amount')->get(['id', 'billing_amount', 'billing_frequency_months'])
                    ->sum(fn (MaintenancePlan $plan) => (float) $plan->billing_amount * (12 / max(1, (int) ($plan->billing_frequency_months ?: 12)))), 2)
                : null,
        ]];
    }

    /** @return array{0: LengthAwarePaginator, 1: array<string, int>, 2: array<string, mixed>} */
    public function equipment(User $user, array $filters): array
    {
        return $this->covered($this->access->scope(InstallationAsset::query(), $user)->with('installation:id,project_reference,site_name'), $filters, ['name', 'asset_tag', 'serial_number', 'manufacturer', 'model']);
    }

    /** @return array{0: LengthAwarePaginator, 1: array<string, int>, 2: array<string, mixed>} */
    public function warranties(User $user, array $filters): array
    {
        return $this->covered($this->access->scope(SerialNumber::query(), $user)->whereNotNull('installation_id')->with(['product:id,name,sku', 'installation:id,project_reference,site_name']), $filters, ['serial_number'], 'product');
    }

    private function covered(Builder $scope, array $filters, array $columns, ?string $named = null): array
    {
        $scope->when($filters['installation'] ?? null, fn (Builder $query, $id) => $query->where('installation_id', $id));
        $query = (clone $scope)->when($filters['search'] ?? null, fn (Builder $query, $search) => $query->where(function (Builder $query) use ($columns, $named, $search): void {
            $query->whereHas('installation', fn (Builder $query) => $this->matchInstallation($query, $search));
            foreach ($columns as $column) {
                $query->orWhereSearch($column, $search);
            }
            if ($named) {
                $query->orWhereHas($named, fn (Builder $query) => $query->whereSearch('name', $search));
            }
        }));
        $states = [
            'expiring' => fn (Builder $query) => $query->whereDate('warranty_ends_on', '>=', today())->whereDate('warranty_ends_on', '<=', today()->addDays(90)),
            'expired' => fn (Builder $query) => $query->whereDate('warranty_ends_on', '<', today()),
            'undated' => fn (Builder $query) => $query->whereNull('warranty_ends_on'),
        ];
        [$counts, $query] = $this->byStatus($query, $states, $filters);
        $page = $this->paginate($query
            ->orderByRaw('case when warranty_ends_on is null then 1 else 0 end')
            ->orderBy('warranty_ends_on')->orderBy('id'), $filters);

        return [$page, $counts, ['total' => (clone $scope)->count(), 'warranties_expiring' => $states['expiring'](clone $scope)->count()]];
    }

    /** Technicians work on their own or unassigned records; commercials, on those of their projects. */
    private function ownWork(Builder $query, User $user): Builder
    {
        return $this->access->scope($query, $user)->when($user->hasRole('technician'), fn (Builder $query) => $query
            ->where(fn (Builder $query) => $query->where('assigned_user_id', $user->id)->orWhereNull('assigned_user_id')));
    }

    private function matchInstallation(Builder $query, string $search): Builder
    {
        return $query->where(fn (Builder $query) => $query->whereSearch('project_reference', $search)->orWhereSearch('site_name', $search));
    }

    /** @param array<string, callable> $states */
    private function byStatus(Builder $query, array $states, array $filters): array
    {
        $counts = ['total' => (clone $query)->count()];
        foreach ($states as $key => $apply) {
            $counts[$key] = $apply(clone $query)->count();
        }

        return [$counts, isset($filters['status']) ? $states[$filters['status']]($query) : $query];
    }

    private function paginate(Builder $query, array $filters): LengthAwarePaginator
    {
        return $query->paginate((int) ($filters['per_page'] ?? 15))->withQueryString();
    }

    /** Averages stay null until there is something to average. */
    private function ticketMetrics(Builder $scope): array
    {
        $open = fn () => (clone $scope)->whereNotIn('status', ['resolved', 'closed']);
        $average = function (string $column) use ($scope): ?int {
            $minutes = (clone $scope)->whereNotNull($column)->toBase()->get(['created_at', $column])
                ->avg(fn ($row) => Carbon::parse($row->created_at)->diffInMinutes(Carbon::parse($row->{$column})));

            return $minutes === null ? null : (int) round($minutes);
        };
        $satisfaction = (clone $scope)->whereNotNull('satisfaction_rating')->avg('satisfaction_rating');

        return [
            'total' => (clone $scope)->count(),
            'open' => $open()->count(),
            'response_breaches' => $open()->whereNull('first_responded_at')->where('first_response_due_at', '<', now())->count(),
            'resolution_breaches' => $open()->where('resolution_due_at', '<', now())->count(),
            'average_first_response_minutes' => $average('first_responded_at'),
            'average_resolution_minutes' => $average('resolved_at'),
            'recurrences' => (int) (clone $scope)->sum('reopened_count'),
            'satisfaction' => $satisfaction === null ? null : round((float) $satisfaction, 1),
        ];
    }

    /** @return array{id: int, name: string}|null */
    public function project(array $filters): ?array
    {
        $installation = isset($filters['installation']) ? Installation::find($filters['installation'], ['id', 'project_reference', 'site_name']) : null;

        return $installation ? ['id' => $installation->id, 'name' => $installation->project_reference ?: ($installation->site_name ?: '#'.$installation->id)] : null;
    }
}
