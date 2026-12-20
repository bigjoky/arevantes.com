<?php

namespace App\Services\Store;

use App\Models\SalesDocument;
use App\Models\Store\StoreOrderLink;
use Lunar\Models\Order;

/**
 * La preparación y la expedición se hacen en Arevantes (albarán del pedido de
 * venta). Cuando el pedido de venta queda entregado del todo, el pedido web pasa
 * a «Enviado» en Lunar, donde el cliente lo ve en «Mi cuenta».
 */
class StoreFulfillmentSync
{
    public function __construct(private StoreBuyerMail $mail) {}

    public function salesDocumentUpdated(SalesDocument $document): void
    {
        if ($document->type !== 'order' || ! $document->wasChanged('fulfillment_status') || $document->fulfillment_status !== 'complete') {
            return;
        }
        $link = StoreOrderLink::where('sales_document_id', $document->id)->first();
        $order = $link ? Order::find($link->lunar_order_id) : null;
        if (! $order || $order->status === 'dispatched') {
            return;
        }
        $order->forceFill(['status' => 'dispatched', 'meta' => [...(array) ($order->meta ?? []), 'dispatched_at' => now()->toIso8601String()]])->save();
        // En una recogida, entregado es que ya se lo ha llevado: no hay nada que avisar.
        if (! StoreBuyerMail::isPickup($order)) {
            $this->mail->send($order, 'shipped');
        }
    }
}
