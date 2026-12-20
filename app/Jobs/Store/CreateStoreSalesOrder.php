<?php

namespace App\Jobs\Store;

use App\Models\Store\StoreOrderLink;
use App\Notifications\Store\StoreOrderConfirmed;
use App\Services\Store\StoreInvoicing;
use App\Services\Store\StoreSalesOrder;
use App\Services\Store\StoreStaffAlerts;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;
use Lunar\Models\Order;
use Throwable;

/** Crea en Arevantes el pedido de venta de un pedido web pagado (con reintentos). */
class CreateStoreSalesOrder implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(public int $orderId)
    {
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return (string) $this->orderId;
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 900, 3600];
    }

    public function handle(StoreSalesOrder $orders, StoreInvoicing $invoicing): void
    {
        try {
            $orders->create($this->orderId);
            $invoicing->invoice($this->orderId);
        } catch (Throwable $exception) {
            StoreOrderLink::updateOrCreate(['lunar_order_id' => $this->orderId], ['last_error' => mb_substr($exception->getMessage(), 0, 1000)]);
            throw $exception;
        }
        $this->confirm();
    }

    /**
     * Correo de confirmación al comprador, una sola vez y solo con los correos a
     * clientes aprobados. Si la factura queda pendiente (p. ej. falta el NIF), se
     * avisa sin ella.
     */
    private function confirm(): void
    {
        if (! config('automation.approved.store_customer_mail')) {
            return;
        }
        $order = Order::find($this->orderId);
        $email = (string) data_get($order?->meta, 'checkout.email');
        if (! $order || $email === '' || data_get($order->meta, 'confirmation_sent_at')) {
            return;
        }
        $invoice = StoreOrderLink::where('lunar_order_id', $order->id)->with('invoice')->first()?->invoice;
        $order->forceFill(['meta' => [...(array) $order->meta, 'confirmation_sent_at' => now()->toIso8601String()]])->save();
        Notification::route('mail', $email)->notify(new StoreOrderConfirmed($order->id, $invoice?->locked_at ? $invoice->number : null));
    }

    /** Agotados los reintentos: alguien tiene que mirarlo. */
    public function failed(?Throwable $exception): void
    {
        app(StoreStaffAlerts::class)->send('failed', ['reference' => (string) Order::whereKey($this->orderId)->value('reference')]);
    }
}
