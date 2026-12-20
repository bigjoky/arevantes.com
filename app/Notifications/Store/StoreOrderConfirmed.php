<?php

namespace App\Notifications\Store;

use App\Http\Controllers\Storefront\OrderInvoiceController;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Lunar\Models\Order;

/** Confirmación del pedido pagado al comprador, con su factura si ya está emitida. */
class StoreOrderConfirmed extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $orderId, public ?string $invoiceNumber = null) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $store = (string) config('store.name', 'Suministros Arevantes');
        $order = Order::with(['productLines', 'shippingLines'])->findOrFail($this->orderId);
        $checkout = (array) data_get($order->meta, 'checkout', []);
        $money = fn (int $cents) => number_format($cents / 100, 2, ',', '.').' €';

        $mail = (new MailMessage)
            ->subject(__('Order :reference confirmed · :store', ['reference' => $order->reference, 'store' => $store]))
            ->greeting(__('Hello :name,', ['name' => $checkout['name'] ?? '']))
            ->line(__('We have received the payment for your order :reference. These are the items:', ['reference' => $order->reference]));
        foreach ($order->productLines as $line) {
            $mail->line('· '.$line->quantity.' × '.$line->description.' — '.$money((int) $line->total->value));
        }
        $shipping = $order->shippingLines->first();
        if ($shipping) {
            $mail->line(__('Delivery: :delivery', ['delivery' => $shipping->description]).' — '.$money((int) $shipping->total->value));
        }
        $mail->line(__('Total paid: :total (VAT included)', ['total' => $money((int) $order->total->value)]));
        if ($this->invoiceNumber) {
            $mail->action(__('Download invoice :number', ['number' => $this->invoiceNumber]), OrderInvoiceController::url($order->id));
        } else {
            $mail->line(__('We will send you the invoice as soon as it is issued.'));
        }

        return $mail->salutation($store);
    }
}
