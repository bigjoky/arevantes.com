<?php

namespace App\Notifications;

use App\Models\StockCount;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Gate;

/** Avisos de un recuento. El recuento es ciego: ningún texto dice cantidades ni qué no cuadra. */
class StockCountNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly StockCount $count, private readonly string $event) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array{message: string, url: ?string, stock_count_id: int} */
    public function toArray(object $notifiable): array
    {
        $values = ['warehouse' => $this->count->warehouse->name, 'number' => $this->count->number, 'name' => $this->count->submitter?->name ?? ''];

        return [
            'message' => match ($this->event) {
                'assigned' => __('There is a stock count to do in :warehouse.', $values),
                'unassigned' => __('The stock count of :warehouse has nobody assigned.', $values),
                'recount' => __('The office asks you to repeat part of the stock count :number.', $values),
                'review' => __(':name sent the stock count :number and it needs your review.', $values),
                'confirmed' => __('The stock count :number has been confirmed.', $values),
            },
            'url' => Gate::forUser($notifiable)->allows('manage-catalog') ? route('stock-counts.show', $this->count) : null,
            'stock_count_id' => $this->count->id,
        ];
    }
}
