<?php

namespace App\Notifications;

use App\Models\StockLoss;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** Avisa a la oficina de una merma nueva y a quien la comunicó de la decisión. */
class StockLossNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly StockLoss $loss, private readonly string $event) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array{message: string, url: ?string, stock_loss_id: int} */
    public function toArray(object $notifiable): array
    {
        $values = ['name' => $this->loss->user->name, 'product' => $this->loss->product->name];

        return [
            'message' => match ($this->event) {
                'submitted' => __(':name reported a stock loss of :product.', $values),
                'confirmed' => __('Your stock loss of :product has been confirmed.', $values),
                'rejected' => __('Your stock loss of :product has been rejected.', $values),
            },
            'url' => $this->event === 'submitted' ? route('stock-losses.index') : null,
            'stock_loss_id' => $this->loss->id,
        ];
    }
}
