<?php

namespace App\Services\Ai;

use App\Models\CrmActivity;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Mobile\MobileInstallationAccess;
use App\Support\Time\BusinessTime;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Trabajo del propio usuario: órdenes y actividades abiertas hasta dentro de siete días. */
class AreviaWorkContext
{
    private const INSTALLATION = ['installation:id,person_id,project_reference,site_name,site_city', 'installation.customer:id,first_name,last_name,company_name'];

    public function __construct(private CustomerPrivacyShield $shield) {}

    /** @return Collection<int, string> */
    public function sections(User $user, bool $mobile, ?string $contextType = null, ?int $contextId = null): Collection
    {
        $until = BusinessTime::now()->addDays(7)->endOfDay();
        $sections = collect();
        $orders = $this->orders($mobile)->with([...self::INSTALLATION, 'activities:id,work_order_id,blocked_reason', 'stockReservations.product:id,name'])
            ->where('assigned_user_id', $user->id)->whereNotIn('status', ['completed', 'cancelled'])
            ->where(fn ($query) => $query->whereNull('scheduled_start')->orWhere(fn ($dated) => $dated->whereInstant('scheduled_start', '<=', $until)))
            ->orderByRaw('case when scheduled_start is null then 1 else 0 end')->orderBy('scheduled_start')->limit(20)->get();
        if ($orders->isNotEmpty()) {
            $sections->push("The user's own open work orders (overdue and next 7 days):\n".$orders->map(fn (WorkOrder $order) => $this->order($order))->implode("\n"));
        }
        $activities = CrmActivity::with(self::INSTALLATION)->where('assigned_user_id', $user->id)->whereNull('work_order_id')->whereNotIn('status', ['completed', 'cancelled'])
            ->where(fn ($query) => $query->where(fn ($undated) => $undated->whereNull('starts_at')->whereNull('due_at'))
                ->orWhere(fn ($dated) => $dated->whereInstant('starts_at', '<=', $until))
                ->orWhere(fn ($dated) => $dated->whereInstant('due_at', '<=', $until)))
            ->orderByRaw('case when due_at is null then 1 else 0 end')->orderBy('due_at')->limit(20)->get();
        if ($activities->isNotEmpty()) {
            $sections->push("The user's own open activities (overdue and next 7 days):\n".$activities->map(fn (CrmActivity $activity) => $this->activity($activity))->implode("\n"));
        }
        if ($contextType === 'work_order' && ($order = $this->orders($mobile)->whereKey($contextId)->when($user->hasRole('technician'), fn ($query) => $query->where('assigned_user_id', $user->id))->first())) {
            $order->load([...self::INSTALLATION, 'activities:id,work_order_id,blocked_reason', 'stockReservations.product:id,name', 'checklistItems']);
            $sections->push("Work order the user is asking about:\n".$this->order($order)
                ."\nInstructions: ".($order->instructions ? Str::limit($order->instructions, 4000) : 'none')
                ."\nChecklist:\n".($order->checklistItems->map(fn ($item) => sprintf('- [%s] %s%s', $item->completed_at ? 'done' : 'pending', $item->label, $item->is_required ? ' (required)' : ''))->implode("\n") ?: '- none'));
        }
        if ($contextType === 'activity' && ($activity = CrmActivity::with(self::INSTALLATION)->whereKey($contextId)->where('assigned_user_id', $user->id)->first())) {
            $sections->push("Activity the user is asking about:\n".$this->activity($activity)."\nNotes: ".($activity->notes ? Str::limit($activity->notes, 4000) : 'none'));
        }

        return $sections;
    }

    private function orders(bool $mobile)
    {
        return $mobile ? MobileInstallationAccess::withConfirmedSchedule(WorkOrder::query()) : WorkOrder::query();
    }

    private function order(WorkOrder $order): string
    {
        $materials = $order->stockReservations->where('status', 'active')
            ->map(fn ($reservation) => [$reservation->product?->name, round((float) $reservation->quantity - (float) $reservation->consumed_quantity, 3)])
            ->filter(fn (array $row) => $row[1] > 0)->map(fn (array $row) => "{$row[0]} × {$row[1]}")->implode(', ');

        return sprintf('- %s %s · %s · %s to %s · installation %s · blocked: %s · reserved material not yet used: %s',
            $order->number, $order->title, $order->status, $this->time($order->scheduled_start), $this->time($order->scheduled_end),
            $this->place($order->installation), $order->activities->first()?->blocked_reason ?: 'no', $materials ?: 'none');
    }

    private function activity(CrmActivity $activity): string
    {
        return sprintf('- activity #%d %s · %s · %s · %s to %s · installation %s · blocked: %s',
            $activity->id, $activity->title, $activity->type, $activity->status, $this->time($activity->starts_at), $this->time($activity->due_at),
            $this->place($activity->installation), $activity->blocked_reason ?: 'no');
    }

    private function place($installation): string
    {
        return $installation
            ? sprintf('#%d %s, %s, customer %s', $installation->id, $installation->project_reference ?: $installation->site_name ?: 'unnamed', $installation->site_city ?: 'no city', $this->shield->label($installation->customer))
            : 'none';
    }

    private function time($value): string
    {
        return $value ? BusinessTime::parse($value)->format('Y-m-d H:i') : 'not scheduled';
    }
}
