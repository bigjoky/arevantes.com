<?php

namespace App\Notifications;

use App\Models\MaterialRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** Avisa a quien decide de una solicitud nueva, y a quien la pidió de la decisión y de la llegada. */
class MaterialRequestNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly MaterialRequest $request, private readonly string $event) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array{message: string, url: ?string, material_request_id: int} */
    public function toArray(object $notifiable): array
    {
        return [
            'message' => match (true) {
                $this->event === 'submitted' && $this->request->urgency === 'urgent' => __(':name has an urgent material request.', ['name' => $this->request->user->name]),
                $this->event === 'submitted' => __(':name requested material.', ['name' => $this->request->user->name]),
                $this->event === 'approved' => __('Your material request #:id has been approved.', ['id' => $this->request->id]),
                $this->event === 'rejected' => __('Your material request #:id has been rejected.', ['id' => $this->request->id]),
                $this->request->status === 'fulfilled' => __('All the material of your request #:id has arrived.', ['id' => $this->request->id]),
                default => __('Part of the material of your request #:id has arrived.', ['id' => $this->request->id]),
            },
            'url' => $this->event === 'submitted' ? route('material-requests.index') : null,
            'material_request_id' => $this->request->id,
        ];
    }
}
