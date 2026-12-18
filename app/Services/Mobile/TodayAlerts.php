<?php

namespace App\Services\Mobile;

use App\Models\CrmActivity;
use App\Models\Installation;
use App\Models\MonitoringAlert;
use App\Models\Opportunity;
use App\Models\PurchaseDocument;
use App\Models\StockCount;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Work\TechnicianSchedule;
use App\Services\Work\WorkOrderPlanningReadiness;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Avisos de la pantalla «Hoy» de la app: solo lectura y ya filtrados por el acceso del usuario.
 */
class TodayAlerts
{
    public const LIMIT = 30;

    private const SEVERITY_ORDER = ['critical' => 0, 'warning' => 1, 'info' => 2];

    public function __construct(
        private TechnicianSchedule $schedule,
        private WorkOrderPlanningReadiness $readiness,
    ) {}

    /** @return list<array<string, mixed>> */
    public function for(User $user): array
    {
        $orders = $this->openAssignedOrders($user);

        $alerts = collect()
            ->merge($this->monitoring($user))
            ->merge($this->scheduleConflicts($orders))
            ->merge($this->overdueWorkOrders($orders))
            ->merge($this->materialNotReady($orders))
            ->merge($this->overdueActivities($user))
            ->merge($this->commercialFollowUps($user))
            ->merge($this->stockCounts($user));

        return $alerts
            ->sortBy(fn (array $alert) => [
                self::SEVERITY_ORDER[$alert['severity']],
                $alert['occurred_at'] === null ? 1 : 0,
                $alert['occurred_at'] ?? '',
            ])
            ->take(self::LIMIT)
            ->values()
            ->all();
    }

    /** @return Collection<int, WorkOrder> */
    private function openAssignedOrders(User $user): Collection
    {
        return MobileInstallationAccess::withConfirmedSchedule(WorkOrder::query())
            ->with('installation:id,project_reference,site_name')
            ->where('assigned_user_id', $user->id)
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->where(fn ($query) => $query->whereNull('scheduled_start')->orWhere('scheduled_start', '<=', now()->addDays(14)))
            ->orderBy('scheduled_start')
            ->limit(200)
            ->get();
    }

    private function monitoring(User $user): Collection
    {
        $query = MonitoringAlert::query()
            ->with('installation:id,project_reference,site_name,technician_user_id,commercial_user_id')
            ->whereNull('resolved_at')
            ->latest('started_at')
            ->limit(self::LIMIT * 2);
        if (! $user->hasRole('admin')) {
            $query->whereHas('installation', fn ($installation) => $installation
                ->where('technician_user_id', $user->id)
                ->orWhere('commercial_user_id', $user->id)
                ->orWhereHas('workOrders', fn ($orders) => MobileInstallationAccess::withConfirmedSchedule($orders)->where('assigned_user_id', $user->id))
                ->orWhereHas('activities', fn ($activities) => $activities->where('assigned_user_id', $user->id)));
        }

        return $query->get()->filter(fn (MonitoringAlert $alert) => $alert->installation)->map(fn (MonitoringAlert $alert) => $this->alert(
            'monitoring-'.$alert->id,
            'monitoring',
            $alert->status === 'fault' ? 'critical' : 'warning',
            $this->installationTitle($alert->installation),
            $alert->message,
            $alert->started_at,
            ['type' => 'installation', 'id' => $alert->installation_id],
        ));
    }

    /** @param Collection<int, WorkOrder> $orders */
    private function scheduleConflicts(Collection $orders): Collection
    {
        $upcoming = $orders->filter(fn (WorkOrder $order) => $order->scheduled_start && $order->scheduled_start->gte(today()));
        $conflicts = $this->schedule->conflictIds($upcoming);

        return $upcoming->filter(fn (WorkOrder $order) => isset($conflicts[$order->id]))->map(fn (WorkOrder $order) => $this->alert(
            'schedule_conflict-'.$order->id,
            'schedule_conflict',
            'critical',
            $this->orderTitle($order),
            __('Overlaps another of your work orders'),
            $order->scheduled_start,
            ['type' => 'work_order', 'id' => $order->id],
        ));
    }

    /** @param Collection<int, WorkOrder> $orders */
    private function overdueWorkOrders(Collection $orders): Collection
    {
        return $orders->map(function (WorkOrder $order): ?array {
            $deadline = $order->scheduled_end ?? $order->scheduled_start;
            if (! $deadline || $deadline->gte(now())) {
                return null;
            }

            return $this->alert(
                'overdue_work_order-'.$order->id,
                'overdue_work_order',
                $deadline->lt(now()->subDays(2)) ? 'critical' : 'warning',
                $this->orderTitle($order),
                __('Scheduled for :date and not completed', ['date' => $deadline->format('d/m H:i')]),
                $deadline,
                ['type' => 'work_order', 'id' => $order->id],
            );
        })->filter();
    }

    /** @param Collection<int, WorkOrder> $orders */
    private function materialNotReady(Collection $orders): Collection
    {
        $soon = $orders->filter(fn (WorkOrder $order) => $order->scheduled_start
            && $order->scheduled_start->gte(today()) && $order->scheduled_start->lt(today()->addDays(3)));
        $late = PurchaseDocument::query()
            ->with('supplier:id,legal_name,trade_name')
            ->where('type', 'purchase_order')
            ->whereIn('status', ['ordered', 'partially_received'])
            ->whereIn('work_order_id', $soon->pluck('id'))
            ->get()
            ->filter(fn (PurchaseDocument $po) => ($po->supplier_confirmed_delivery_date ?: $po->expected_delivery_date)?->lt(today()))
            ->groupBy('work_order_id');

        return $soon->map(function (WorkOrder $order) use ($late): ?array {
            if ($this->readiness->for($order)['material_ready_now']) {
                return null;
            }
            $subtitle = __('Material is not ready');
            if ($po = $late->get($order->id)?->first()) {
                $eta = $po->supplier_confirmed_delivery_date ?: $po->expected_delivery_date;
                $supplier = $po->supplier?->trade_name ?: $po->supplier?->legal_name ?: $po->number;
                $subtitle = __('Delivery from :supplier is :days day(s) late', ['supplier' => $supplier, 'days' => (int) abs(today()->diffInDays($eta, false))]);
            }

            return $this->alert(
                'material_not_ready-'.$order->id,
                'material_not_ready',
                $order->scheduled_start->lt(today()->addDays(2)) ? 'critical' : 'warning',
                $this->orderTitle($order),
                $subtitle,
                $order->scheduled_start,
                ['type' => 'work_order', 'id' => $order->id],
            );
        })->filter();
    }

    private function overdueActivities(User $user): Collection
    {
        return CrmActivity::query()
            ->where('assigned_user_id', $user->id)
            ->whereIn('status', ['pending', 'in_progress'])
            ->where('due_at', '<', now())
            ->orderBy('due_at')
            ->limit(self::LIMIT)
            ->get(['id', 'title', 'type', 'due_at'])
            ->map(fn (CrmActivity $activity) => $this->alert(
                'overdue_activity-'.$activity->id,
                'overdue_activity',
                'warning',
                $activity->title,
                __('Due :date', ['date' => $activity->due_at->format('d/m H:i')]),
                $activity->due_at,
                ['type' => 'activity', 'id' => $activity->id],
            ));
    }

    /** Oportunidades propias abiertas: primera respuesta fuera de SLA (crítico) y cierre previsto vencido. */
    private function commercialFollowUps(User $user): Collection
    {
        if (! $user->can('manage-customers')) {
            return collect();
        }

        return Opportunity::query()
            ->where('owner_user_id', $user->id)
            ->whereNotIn('stage', ['won', 'lost'])
            ->where(fn ($query) => $query
                ->where(fn ($sla) => $sla->whereNull('first_responded_at')->where('first_response_due_at', '<', now()))
                ->orWhereDate('expected_close_on', '<', today()))
            ->limit(self::LIMIT)
            ->get(['id', 'code', 'title', 'first_response_due_at', 'first_responded_at', 'expected_close_on'])
            ->map(function (Opportunity $opportunity): array {
                $slaBreached = ! $opportunity->first_responded_at && $opportunity->first_response_due_at?->lt(now());
                $title = trim(($opportunity->code ? $opportunity->code.' · ' : '').$opportunity->title);

                return $this->alert(
                    'commercial_follow_up-'.$opportunity->id,
                    'commercial_follow_up',
                    $slaBreached ? 'critical' : 'warning',
                    $title,
                    $slaBreached ? __('First response outside the SLA') : __('Expected close date has passed'),
                    $slaBreached ? $opportunity->first_response_due_at : $opportunity->expected_close_on?->startOfDay(),
                    ['type' => 'opportunity', 'id' => $opportunity->id],
                );
            });
    }

    /** Recuentos por hacer del responsable: aviso desde que se crean y más grave al vencer. */
    private function stockCounts(User $user): Collection
    {
        return StockCount::with('warehouse:id,name')->whereNotNull('origin')->whereIn('status', ['pending', 'recount'])
            ->where(fn ($query) => $query->where('assigned_user_id', $user->id)
                ->orWhereHas('warehouse', fn ($warehouse) => $warehouse->where('kind', 'van')->where('responsible_user_id', $user->id)))
            ->orderBy('due_on')->limit(self::LIMIT)->get()
            ->map(fn (StockCount $count) => $this->alert(
                'stock_count_due-'.$count->id,
                'stock_count_due',
                match (true) {
                    $count->due_on === null || $count->due_on->gt(today()) => 'info',
                    $count->due_on->isSameDay(today()) => 'warning',
                    default => 'critical',
                },
                __('Stock count of :warehouse', ['warehouse' => $count->warehouse->name]),
                $count->due_on ? __('Due :date', ['date' => $count->due_on->format('d/m')]) : null,
                $count->due_on ?? $count->created_at,
                ['type' => 'stock_count', 'id' => $count->id],
            ));
    }

    private function orderTitle(WorkOrder $order): string
    {
        return trim($order->number.' · '.($order->installation ? $this->installationTitle($order->installation) : $order->title), ' ·');
    }

    private function installationTitle(Installation $installation): string
    {
        return trim(($installation->project_reference ?? '').' · '.($installation->site_name ?? ''), ' ·');
    }

    /** @param array{type: string, id: int}|null $target */
    private function alert(string $id, string $kind, string $severity, string $title, ?string $subtitle, ?CarbonInterface $occurredAt, ?array $target): array
    {
        return [
            'id' => $id,
            'kind' => $kind,
            'severity' => $severity,
            'title' => $title,
            'subtitle' => $subtitle,
            'occurred_at' => $occurredAt?->toIso8601String(),
            'target' => $target,
        ];
    }
}
