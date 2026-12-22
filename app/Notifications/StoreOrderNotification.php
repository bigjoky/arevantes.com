<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** Avisos de la tienda online para quien gestiona sus pedidos y clientes. */
class StoreOrderNotification extends Notification
{
    use Queueable;

    /** @param  array<string, string>  $context */
    public function __construct(private readonly string $event, private readonly array $context = []) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array{message: string, url: string, event: string} */
    public function toArray(object $notifiable): array
    {
        return [
            'message' => match ($this->event) {
                'stock_pending' => __('Web order :reference is paid but has no free stock to reserve.', $this->context),
                'invoice_pending' => __('Web order :reference needs the customer tax ID to issue its invoice.', $this->context),
                'failed' => __('Web order :reference could not be passed to Arevantes.', $this->context),
                'refund_failed' => __('Stripe could not complete a refund of web order :reference.', $this->context),
                'withdrawal' => __('A customer has withdrawn from web order :reference.', $this->context),
                'business_request' => __(':name asks for a business account in the online store.', $this->context),
            },
            'url' => $this->event === 'business_request' ? route('store.customers.index', ['filter' => 'pending'], false) : route('store.web-orders.index', ['tab' => 'attention'], false),
            'event' => $this->event,
        ];
    }
}
