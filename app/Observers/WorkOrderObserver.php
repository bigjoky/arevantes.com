<?php

namespace App\Observers;

use App\Jobs\SendWorkOrderPush;
use App\Models\User;
use App\Models\WorkOrder;
use App\Notifications\WorkOrderAssignmentNotification;

class WorkOrderObserver
{
    public function created(WorkOrder $workOrder): void
    {
        if ($workOrder->assigned_user_id) {
            $this->dispatch($workOrder, 'Nueva orden asignada', "{$workOrder->number} · {$workOrder->title}");
            $this->store($workOrder, 'assigned');
        }
    }

    public function updated(WorkOrder $workOrder): void
    {
        if (! $workOrder->assigned_user_id) {
            return;
        }
        if ($workOrder->wasChanged('assigned_user_id')) {
            $this->dispatch($workOrder, 'Nueva orden asignada', "{$workOrder->number} · {$workOrder->title}");
            $this->store($workOrder, 'assigned');

            return;
        }
        if ($workOrder->wasChanged(['status', 'scheduled_start', 'scheduled_end', 'scheduled_start_utc', 'scheduled_end_utc', 'title', 'instructions'])) {
            $this->dispatch($workOrder, 'Orden actualizada', "{$workOrder->number} · {$workOrder->title}");
        }
        // El cambio de estado lo hace casi siempre el propio técnico: a la bandeja solo van reprogramaciones e instrucciones.
        if ($workOrder->wasChanged(['scheduled_start', 'scheduled_end', 'scheduled_start_utc', 'scheduled_end_utc', 'instructions'])) {
            $this->store($workOrder, 'updated');
        }
    }

    /** Bandeja de la app y la web; no depende de la aprobación del push ni avisa de lo que hace el propio técnico. */
    private function store(WorkOrder $workOrder, string $event): void
    {
        if (auth()->id() === $workOrder->assigned_user_id || ! ($user = User::find($workOrder->assigned_user_id))) {
            return;
        }
        $user->notify(new WorkOrderAssignmentNotification($workOrder, $event));
    }

    private function dispatch(WorkOrder $workOrder, string $title, string $body): void
    {
        if (! config('automation.approved.push', false)) {
            return;
        }

        SendWorkOrderPush::dispatch($workOrder->assigned_user_id, $workOrder->id, $title, $body)->afterCommit();
    }
}
