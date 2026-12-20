<?php

namespace App\Services\Store;

use App\Notifications\Store\StoreOrderProgress;
use Illuminate\Support\Facades\Notification;
use Lunar\Models\Order;

/**
 * Avisos al comprador sobre su pedido (enviado, listo para recoger, devuelto):
 * cada uno una sola vez y solo con los correos a clientes aprobados.
 */
class StoreBuyerMail
{
    public function enabled(): bool
    {
        return (bool) config('automation.approved.store_customer_mail');
    }

    /** @return bool si se ha enviado ahora */
    public function send(Order $order, string $kind, ?string $documentNumber = null): bool
    {
        $email = (string) data_get($order->meta, 'checkout.email');
        if (! $this->enabled() || $email === '' || data_get($order->meta, 'buyer_mail.'.$kind)) {
            return false;
        }
        $meta = (array) $order->meta;
        $meta['buyer_mail'] = [...(array) ($meta['buyer_mail'] ?? []), $kind => now()->toIso8601String()];
        $order->forceFill(['meta' => $meta])->save();
        Notification::route('mail', $email)->notify(new StoreOrderProgress($order->id, $kind, $documentNumber));

        return true;
    }

    public static function isPickup(Order $order): bool
    {
        return str_starts_with((string) $order->shippingLines()->value('identifier'), 'pickup-');
    }
}
