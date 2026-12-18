<?php

namespace App\Notifications;

use App\Models\OperationalVehicleBlock;
use App\Support\Time\BusinessTime;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class VehicleReservationCancelledNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly OperationalVehicleBlock $reservation) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array{message: string, url: null, vehicle_reservation_id: int} */
    public function toArray(object $notifiable): array
    {
        return [
            'message' => __('Your reservation of :vehicle for :date has been cancelled: :reason', [
                'vehicle' => $this->reservation->vehicle->name,
                'date' => $this->reservation->starts_at_utc->setTimezone(BusinessTime::zone())->format('d/m/Y H:i'),
                'reason' => $this->reservation->cancellation_reason,
            ]),
            'url' => null,
            'vehicle_reservation_id' => $this->reservation->id,
        ];
    }
}
