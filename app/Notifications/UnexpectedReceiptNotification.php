<?php

namespace App\Notifications;

use App\Models\UnexpectedReceipt;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class UnexpectedReceiptNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly UnexpectedReceipt $receipt, private readonly string $event) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array{message: string, url: ?string, unexpected_receipt_id: int} */
    public function toArray(object $notifiable): array
    {
        return [
            'message' => match ($this->event) {
                'submitted' => __(':name reported material that arrived without an order.', ['name' => $this->receipt->user->name]),
                'registered' => __('The material you reported without an order has been registered.'),
                'dismissed' => __('The office closed your report of material without an order.'),
            },
            'url' => $this->event === 'submitted' ? route('purchase-receipts.index', ['view' => 'unexpected']) : null,
            'unexpected_receipt_id' => $this->receipt->id,
        ];
    }
}
