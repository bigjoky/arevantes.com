<?php

namespace App\Observers;

use App\Models\WorkOrder;
use App\Services\Work\WorkOrderCrew;

class WorkOrderObserver
{
    public function __construct(private WorkOrderCrew $crew) {}

    public function created(WorkOrder $workOrder): void
    {
        if ($workOrder->assigned_user_id) {
            $this->crew->notify($workOrder, [$workOrder->assigned_user_id], 'Nueva orden asignada');
            $this->crew->store($workOrder, [$workOrder->assigned_user_id], 'assigned');
        }
    }

    public function updated(WorkOrder $workOrder): void
    {
        $reassigned = $workOrder->wasChanged('assigned_user_id');
        if ($reassigned) {
            $this->crew->changeResponsible($workOrder, $workOrder->getOriginal('assigned_user_id'), $workOrder->assigned_user_id);
            if ($workOrder->assigned_user_id) {
                $this->crew->notify($workOrder, [$workOrder->assigned_user_id], 'Nueva orden asignada');
                $this->crew->store($workOrder, [$workOrder->assigned_user_id], 'assigned');
            }
        }
        if ($workOrder->wasChanged(['status', 'scheduled_start', 'scheduled_end', 'scheduled_start_utc', 'scheduled_end_utc', 'title', 'instructions'])) {
            $this->crew->notify($workOrder, $reassigned ? $workOrder->companions() : $workOrder->people(), 'Orden actualizada');
        }
        // El estado lo cambia casi siempre quien hace la orden: a la bandeja solo van reprogramaciones e instrucciones.
        if ($workOrder->wasChanged(['scheduled_start', 'scheduled_end', 'scheduled_start_utc', 'scheduled_end_utc', 'instructions'])) {
            $this->crew->store($workOrder, $reassigned ? $workOrder->companions() : $workOrder->people(), 'updated');
        }
    }
}
