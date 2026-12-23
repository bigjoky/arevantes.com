<?php

namespace App\Services\Operations;

use App\Models\MaintenancePlan;
use App\Models\ServiceTicket;
use App\Models\User;
use App\Services\Supply\CriticalMaterialRisk;
use Illuminate\Database\Eloquent\Builder;

/** Incidents, maintenance and missing material that may stop the planned work. */
class OperationsAlerts
{
    public function __construct(private CriticalMaterialRisk $materialRisk) {}

    /** @return array<int, array<string, mixed>> */
    public function for(User $user): array
    {
        $materialRisk = $this->materialRisk->forecast(today(), 45, $user);
        $tickets = ServiceTicket::query()
            ->with('installation:id,project_reference,site_name')
            ->whereIn('status', ['open', 'in_progress'])
            ->when(! $user->hasRole('admin'), fn (Builder $query) => $query->where(fn (Builder $query) => $query->where('assigned_user_id', $user->id)
                ->orWhereHas('installation', fn (Builder $query) => $query->where('commercial_user_id', $user->id)->orWhere('technician_user_id', $user->id))))
            ->orderByRaw("case when priority = 'high' then 0 else 1 end")
            ->oldest()
            ->limit(6)
            ->get()
            ->map(fn (ServiceTicket $ticket) => [
                'id' => 'ticket-'.$ticket->id,
                'kind' => 'incident',
                'title' => $ticket->number.' · '.$ticket->title,
                'detail' => ($ticket->installation?->project_reference ?: $ticket->installation?->site_name ?: __('Installation')).' · '.__('After-sales'),
                'href' => '/after-sales?ticket='.$ticket->id,
                'severity' => $ticket->priority === 'high' ? 'critical' : 'warning',
                'sort_at' => $ticket->created_at?->toIso8601String(),
            ]);

        $maintenance = MaintenancePlan::query()
            ->with('installation:id,project_reference,site_name,technician_user_id')
            ->where('is_active', true)
            ->whereDate('next_due_on', '<=', today()->addDays(30))
            ->when(! $user->hasRole('admin'), fn (Builder $query) => $query->whereHas('installation', fn (Builder $query) => $query->where('technician_user_id', $user->id)->orWhere('commercial_user_id', $user->id)))
            ->orderBy('next_due_on')
            ->limit(6)
            ->get()
            ->map(fn (MaintenancePlan $plan) => [
                'id' => 'maintenance-'.$plan->id,
                'kind' => 'maintenance',
                'title' => $plan->name,
                'detail' => ($plan->installation?->project_reference ?: $plan->installation?->site_name ?: __('Installation')).' · '.__('Due :date', ['date' => $plan->next_due_on->format('d/m/Y')]),
                'href' => '/maintenance?plan='.$plan->id,
                'severity' => $plan->next_due_on->isPast() ? 'critical' : 'warning',
                'sort_at' => $plan->next_due_on->startOfDay()->toIso8601String(),
            ]);

        $materials = collect($materialRisk['rows'])
            ->whereIn('severity', ['blocked', 'critical', 'warning'])
            ->take(6)
            ->map(fn (array $risk) => [
                'id' => 'materials-'.$risk['work_order_id'].'-'.$risk['product_id'],
                'kind' => 'materials',
                'title' => $risk['work_order_number'].' · '.$risk['product'],
                'detail' => $user->can('view-finance')
                    ? __('Shortage :quantity · exposure :amount', [
                        'quantity' => $risk['shortage_quantity'],
                        'amount' => number_format($risk['shortage_exposure'], 2).' EUR',
                    ])
                    : __('Shortage :quantity', ['quantity' => $risk['shortage_quantity']]),
                'href' => '/work-orders/'.$risk['work_order_id'],
                'severity' => in_array($risk['severity'], ['blocked', 'critical'], true) ? 'critical' : 'warning',
                'sort_at' => $risk['scheduled_start'],
            ]);

        return $tickets->concat($maintenance)->concat($materials)
            ->sortBy(fn (array $item) => ($item['severity'] === 'critical' ? '0-' : '1-').($item['sort_at'] ?? '9999'))
            ->take(12)
            ->values()
            ->map(fn (array $item) => collect($item)->except('sort_at')->all())
            ->all();
    }
}
