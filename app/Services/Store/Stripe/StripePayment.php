<?php

namespace App\Services\Store\Stripe;

use App\Jobs\Store\CreateStoreCreditNote;
use App\Services\Store\StoreStaffAlerts;
use Illuminate\Support\Facades\Log;
use Lunar\Base\DataTransferObjects\PaymentAuthorize;
use Lunar\Base\DataTransferObjects\PaymentCapture;
use Lunar\Base\DataTransferObjects\PaymentRefund;
use Lunar\Models\Contracts\Transaction as TransactionContract;
use Lunar\Models\Transaction;
use Lunar\PaymentTypes\AbstractPayment;
use Throwable;

/**
 * Driver `stripe` de Lunar. El cobro llega por Stripe Checkout (StoreCheckoutPayment);
 * aquí vive la devolución que se lanza desde «Pedidos web» o el panel.
 */
class StripePayment extends AbstractPayment
{
    public function __construct(private StripeGateway $stripe) {}

    public function authorize(): ?PaymentAuthorize
    {
        return new PaymentAuthorize(success: false, message: __('Stripe payments are confirmed by Stripe.'), paymentType: 'stripe');
    }

    public function refund(TransactionContract $transaction, int $amount = 0, $notes = null): PaymentRefund
    {
        if ($transaction->type !== 'capture' || ! $transaction->success || $amount <= 0) {
            return new PaymentRefund(false, __('Only a completed charge can be refunded.'));
        }
        $refunded = (int) Transaction::query()->where('parent_transaction_id', $transaction->id)->where('type', 'refund')->where('success', true)->sum('amount');
        $intent = (string) data_get($transaction->meta, 'payment_intent');
        if ($amount > $transaction->amount->value - $refunded) {
            return new PaymentRefund(false, __('The refund exceeds the amount still available to refund.'));
        }
        if ($intent === '') {
            return new PaymentRefund(false, __('Stripe did not accept the refund. Try again or refund it from the Stripe dashboard.'));
        }
        try {
            // La clave evita una segunda devolución si se repite la misma petición.
            $response = $this->stripe->refund($intent, $amount, 'arevantes-refund-'.$transaction->id.'-'.$refunded.'-'.$amount);
        } catch (Throwable $exception) {
            Log::warning('Stripe: devolución fallida.', ['transaction' => $transaction->id, 'error' => $exception->getMessage()]);

            return new PaymentRefund(false, __('Stripe did not accept the refund. Try again or refund it from the Stripe dashboard.'));
        }
        $status = (string) ($response['status'] ?? '');
        // pending: Stripe la ha aceptado y la completa en su red; se da por hecha.
        $success = in_array($status, ['succeeded', 'pending'], true);
        Transaction::create([
            'parent_transaction_id' => $transaction->id, 'order_id' => $transaction->order_id, 'success' => $success,
            'type' => 'refund', 'driver' => 'stripe', 'amount' => $amount, 'reference' => (string) ($response['id'] ?? $transaction->reference),
            'status' => $success ? 'refunded' : 'failed', 'notes' => $notes, 'card_type' => $transaction->card_type,
            'last_four' => $transaction->last_four, 'captured_at' => $success ? now() : null, 'meta' => ['stripe_status' => $status, 'payment_intent' => $intent],
        ]);
        if ($success) {
            CreateStoreCreditNote::dispatch((int) $transaction->order_id);
        }

        return new PaymentRefund($success, $success ? null : __('Stripe did not accept the refund. Try again or refund it from the Stripe dashboard.'));
    }

    public function capture(TransactionContract $transaction, $amount = 0): PaymentCapture
    {
        // Checkout en modo payment ya captura el cobro.
        return new PaymentCapture(true);
    }

    /**
     * Stripe avisa de que una devolución aceptada ha fallado después (la red de la
     * tarjeta la rechaza): la transacción deja de contar y el pedido pide atención.
     * La rectificativa ya emitida no se anula sola: es un documento fiscal.
     */
    public function applyRefundUpdate(array $refund): ?Transaction
    {
        $status = (string) ($refund['status'] ?? '');
        $transaction = Transaction::query()->where('type', 'refund')->where('driver', 'stripe')->where('reference', (string) ($refund['id'] ?? ''))->first();
        if (! $transaction || ! in_array($status, ['failed', 'canceled'], true) || ! $transaction->success) {
            return $transaction;
        }
        $transaction->update(['success' => false, 'status' => 'failed', 'notes' => $refund['failure_reason'] ?? $transaction->notes,
            'meta' => [...(array) ($transaction->meta ?? []), 'stripe_status' => $status, 'failure_reason' => $refund['failure_reason'] ?? null]]);
        $order = $transaction->order;
        $amount = number_format($transaction->amount->value / 100, 2, ',', '.').' €';
        $order->forceFill(['meta' => [...(array) ($order->meta ?? []), 'arevantes_refund_failed' => 'Stripe no pudo completar la devolución de '.$amount.' ('.($refund['failure_reason'] ?? $status).'). Devuélvelo por otra vía; la rectificativa, si se emitió, sigue vigente.']])->save();
        app(StoreStaffAlerts::class)->send('refund_failed', ['reference' => (string) $order->reference]);
        Log::warning('Stripe: devolución fallida.', ['order' => $order->reference, 'refund' => $refund['id'] ?? null]);

        return $transaction;
    }
}
