<?php

namespace App\Notifications\Store;

use App\Http\Controllers\Storefront\OrderInvoiceController;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Lunar\Models\Order;

/** Aviso al comprador: pedido enviado, listo para recoger o devuelto. */
class StoreOrderProgress extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $orderId, public string $kind, public ?string $documentNumber = null) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $store = (string) config('store.name', 'Suministros Arevantes');
        $order = Order::with(['shippingLines', 'shippingAddress'])->findOrFail($this->orderId);
        $reference = ['reference' => $order->reference];
        $mail = (new MailMessage)->greeting(__('Hello :name,', ['name' => data_get($order->meta, 'checkout.name', '')]));

        match ($this->kind) {
            'shipped' => $mail->subject(__('Your order :reference is on its way', $reference))
                ->line(__('Your order :reference has left our warehouse.', $reference))
                ->line(__('Delivery address: :address', ['address' => collect([$order->shippingAddress?->line_one, $order->shippingAddress?->postcode, $order->shippingAddress?->city])->filter()->implode(', ')])),
            'ready' => $mail->subject(__('Your order :reference is ready for pickup', $reference))
                ->line(__('Your order :reference is ready. You can collect it at: :place.', [...$reference, 'place' => $order->shippingLines->first()?->description]))
                ->line(__('Bring the order reference with you.')),
            'refunded' => $mail->subject(__('Refund of your order :reference', $reference))
                ->line(__('We have refunded :amount to the payment method you used. It may take a few days to appear.', ['amount' => number_format($order->total->value / 100, 2, ',', '.').' €'])),
        };
        if ($this->kind === 'refunded' && $this->documentNumber) {
            $mail->action(__('Download credit note :number', ['number' => $this->documentNumber]), OrderInvoiceController::url($order->id, 60, 'credit_note'));
        }

        return $mail->salutation($store);
    }
}
