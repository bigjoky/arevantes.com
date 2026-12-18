<?php

namespace App\Services\Store\Redsys;

use App\Jobs\Store\CreateStoreCreditNote;
use Illuminate\Support\Facades\Log;
use Lunar\Base\DataTransferObjects\PaymentAuthorize;
use Lunar\Base\DataTransferObjects\PaymentCapture;
use Lunar\Base\DataTransferObjects\PaymentRefund;
use Lunar\Models\Contracts\Transaction as TransactionContract;
use Lunar\Models\Transaction;
use Lunar\PaymentTypes\AbstractPayment;
use Throwable;

/**
 * Driver `redsys` de Lunar. El cobro llega por redirección y notificación
 * (StoreCheckoutPayment); aquí vive la devolución que lanza el panel.
 */
class RedsysPayment extends AbstractPayment
{
    public function __construct(private RedsysGateway $redsys) {}

    public function authorize(): ?PaymentAuthorize
    {
        // El pago se autoriza en Redsys: no hay autorización desde el servidor.
        return new PaymentAuthorize(success: false, message: __('Redsys payments are confirmed by the bank notification.'), paymentType: 'redsys');
    }

    public function refund(TransactionContract $transaction, int $amount = 0, $notes = null): PaymentRefund
    {
        if ($transaction->type !== 'capture' || ! $transaction->success || $amount <= 0) {
            return new PaymentRefund(false, __('Only a completed charge can be refunded.'));
        }
        $refunded = (int) Transaction::query()->where('parent_transaction_id', $transaction->id)->where('type', 'refund')->where('success', true)->sum('amount');
        if ($amount > $transaction->amount->value - $refunded) {
            return new PaymentRefund(false, __('The refund exceeds the amount still available to refund.'));
        }
        try {
            $response = $this->redsys->refund($transaction->reference, $amount);
        } catch (Throwable $exception) {
            Log::warning('Redsys: devolución fallida.', ['transaction' => $transaction->id, 'error' => $exception->getMessage()]);

            return new PaymentRefund(false, __('Redsys did not accept the refund. Try again or refund it from the bank console.'));
        }
        $code = (string) ($response['ds_response'] ?? '');
        $success = $code === '0900';
        Transaction::create([
            'parent_transaction_id' => $transaction->id, 'order_id' => $transaction->order_id, 'success' => $success,
            'type' => 'refund', 'driver' => 'redsys', 'amount' => $amount, 'reference' => $transaction->reference,
            'status' => $success ? 'refunded' : 'failed', 'notes' => $notes, 'card_type' => $transaction->card_type,
            'last_four' => $transaction->last_four, 'captured_at' => $success ? now() : null, 'meta' => ['ds_response' => $code],
        ]);

        if ($success) {
            CreateStoreCreditNote::dispatch((int) $transaction->order_id);
        }

        return new PaymentRefund($success, $success ? null : __('Redsys did not accept the refund. Try again or refund it from the bank console.'));
    }

    public function capture(TransactionContract $transaction, $amount = 0): PaymentCapture
    {
        // La operación 0 de Redsys ya autoriza y captura a la vez.
        return new PaymentCapture(true);
    }
}
