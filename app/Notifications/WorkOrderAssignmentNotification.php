<?php

namespace App\Notifications;

use App\Models\WorkOrder;
use Illuminate\Notifications\Notification;

/** Copia en la bandeja (canal database) de los avisos de orden asignada o reprogramada que también van por push. */
class WorkOrderAssignmentNotification extends Notification
{
    public function __construct(private WorkOrder $workOrder, private string $event) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $message = $this->event === 'assigned'
            ? __('New work order assigned: :number · :title', ['number' => $this->workOrder->number, 'title' => $this->workOrder->title])
            : __('Work order updated: :number · :title', ['number' => $this->workOrder->number, 'title' => $this->workOrder->title]);

        return [
            'kind' => 'work_order_'.$this->event,
            'work_order_id' => $this->workOrder->id,
            'installation_id' => $this->workOrder->installation_id,
            'message' => $message,
            'url' => route('work-orders.show', $this->workOrder->id, false),
        ];
    }
}
