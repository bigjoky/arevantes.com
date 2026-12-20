<?php

namespace App\Services\Store;

use App\Models\SalesDocument;
use App\Models\SalesDocumentPayment;
use App\Models\StockReservation;
use App\Models\Store\StoreOrderLink;
use App\Services\Accounting\AccountingSynchronizer;
use App\Services\Billing\SalesDocumentIssuer;
use App\Services\Documents\SalesDocumentConversion;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Lunar\Models\Order;
use Ramsey\Uuid\Uuid;
use RuntimeException;

/**
 * Factura del pedido web, emitida al cobrar: el pago con tarjeta o Bizum es un
 * cobro anticipado y el IVA se devenga con él (art. 75.Dos LIVA).
 *
 * - Empresa con acceso concedido, o particular que dio su NIF: factura completa (serie WEB).
 * - Resto de particulares: factura simplificada (serie WEBS) hasta el límite de
 *   `store.simplified_invoice_limit`; por encima queda en borrador hasta tener NIF.
 *
 * Cada paso es idempotente: la factura cuelga del enlace del pedido, el cobro
 * lleva una clave derivada de la transacción de la pasarela (Redsys o Stripe) y la emisión solo actúa
 * sobre borradores.
 */
class StoreInvoicing
{
    public const SERIES = ['complete' => 'web_invoice', 'simplified' => 'web_simplified_invoice'];

    public function __construct(
        private AccountingSynchronizer $accounting,
        private SalesDocumentIssuer $issuer,
        private SalesDocumentConversion $conversion,
    ) {}

    public function invoice(int $orderId): ?SalesDocument
    {
        [$draft, $kind] = DB::transaction(function () use ($orderId): array {
            $link = StoreOrderLink::query()->where('lunar_order_id', $orderId)->lockForUpdate()->firstOrFail();
            $order = Order::query()->with('transactions')->findOrFail($orderId);
            $capture = $order->transactions->first(fn ($transaction) => $transaction->type === 'capture' && $transaction->success);
            if (! $capture) {
                throw new RuntimeException('El pedido web no tiene un cobro confirmado.');
            }
            $invoice = $link->invoice_id ? SalesDocument::lockForUpdate()->findOrFail($link->invoice_id) : null;
            if ($invoice?->locked_at) {
                return [null, null];
            }
            $source = SalesDocument::with('lines')->lockForUpdate()->findOrFail($link->sales_document_id);
            $kind = $this->kind($order, (float) $source->amount);
            $invoice ??= $this->draft($source);
            // Sin NIF por encima del límite: factura completa que el personal emite al tener el NIF.
            $invoice->update(['invoice_kind' => $kind === 'simplified' ? 'simplified' : 'complete', 'numbering_series' => self::SERIES[$kind === 'simplified' ? 'simplified' : 'complete']]);
            $link->update(['invoice_id' => $invoice->id]);

            $paid = BigDecimal::of($capture->amount->value)->dividedBy(100, 2);
            if (! $paid->isEqualTo($invoice->amount)) {
                throw new RuntimeException(sprintf('El cobro (%s €) no coincide con la factura (%s €).', $paid, $invoice->amount));
            }
            $stripe = $capture->driver === 'stripe';
            $key = Uuid::uuid5(Uuid::NAMESPACE_URL, 'arevantes-store:'.($stripe ? 'stripe' : 'redsys').':'.$capture->id)->toString();
            if (! SalesDocumentPayment::withoutGlobalScope('active_customer_payment')->where('idempotency_key', $key)->exists()) {
                $payment = $invoice->payments()->create([
                    'idempotency_key' => $key, 'paid_at' => $capture->created_at->timezone('Europe/Madrid')->toDateString(),
                    'amount' => (string) $paid, 'method' => $capture->card_type === 'bizum' ? 'other' : 'card',
                    'reference' => $stripe ? 'Stripe '.($capture->meta['payment_intent'] ?? $capture->reference) : 'Redsys '.$capture->reference, 'notes' => 'Pedido web '.$order->reference.'.',
                ]);
                $this->accounting->syncCustomerPayment($payment);
            }

            return [$invoice, $kind];
        });
        if (! $draft) {
            return SalesDocument::find(StoreOrderLink::where('lunar_order_id', $orderId)->value('invoice_id'));
        }
        if ($kind === 'pending_tax_id') {
            // No es un fallo: el borrador espera a que el personal complete el NIF y la emita.
            $reference = (string) Order::whereKey($orderId)->value('reference');
            if (! StoreOrderLink::where('lunar_order_id', $orderId)->whereNotNull('last_error')->exists()) {
                app(StoreStaffAlerts::class)->send('invoice_pending', ['reference' => $reference]);
            }
            StoreOrderLink::where('lunar_order_id', $orderId)->update(['last_error' => 'Importe por encima del límite de la factura simplificada: falta el NIF del cliente para emitir la factura completa '.$draft->id.'.']);

            return $draft;
        }
        StoreOrderLink::where('lunar_order_id', $orderId)->update(['last_error' => null]);
        $issued = $this->issuer->issue($draft, ['issue_date' => today()->toDateString(), 'due_date' => today()->toDateString()], null);
        $order = Order::findOrFail($orderId);
        $order->forceFill(['meta' => [...(array) ($order->meta ?? []), 'arevantes_invoice' => $issued->number]])->save();

        return $issued;
    }

    /** complete | simplified | pending_tax_id */
    private function kind(Order $order, float $amount): string
    {
        $checkout = (array) data_get($order->meta, 'checkout', []);
        if (($checkout['customer_type'] ?? 'retail') === 'business' || filled($checkout['tax_identifier'] ?? null)) {
            return 'complete';
        }

        return $amount <= (float) config('store.simplified_invoice_limit') ? 'simplified' : 'pending_tax_id';
    }

    private function draft(SalesDocument $source): SalesDocument
    {
        $invoice = SalesDocument::create([
            ...$source->only(['person_id', 'installation_id', 'subtotal', 'discount_amount', 'tax_amount', 'amount', 'customer_snapshot']),
            'type' => 'invoice', 'source_document_id' => $source->id, 'number' => 'DRAFT-INV-'.Str::upper(Str::random(8)), 'status' => 'draft',
            'collect_before_invoice' => true, 'issue_date' => today(), 'due_date' => today(),
            'notes' => __('Converted from :number.', ['number' => $source->number]),
        ]);
        $invoice->lines()->createMany($source->lines->map(fn ($line) => [
            ...$line->only(['product_id', 'unit_id', 'position', 'description', 'quantity', 'unit_price', 'discount_percent', 'tax_percent', 'subtotal', 'discount_amount', 'tax_amount', 'total']),
            'source_line_id' => $line->id,
        ])->all());
        $source->update(['locked_at' => $source->locked_at ?: now()]);
        $this->conversion->refresh($source);

        return $invoice;
    }

    /**
     * Devolución total: rectificativa por toda la factura, emitida. Una devolución
     * parcial no se reparte sola entre líneas y tipos de IVA: queda anotada en el
     * pedido para que el personal prepare la rectificativa desde la factura.
     */
    public function refund(int $orderId): ?SalesDocument
    {
        $order = Order::with('transactions')->findOrFail($orderId);
        $invoice = SalesDocument::find(StoreOrderLink::where('lunar_order_id', $orderId)->value('invoice_id'));
        if (! $invoice?->locked_at) {
            throw new RuntimeException('La devolución llegó antes de emitir la factura del pedido web.');
        }
        $charged = (int) $order->transactions->where('type', 'capture')->where('success', true)->sum(fn ($transaction) => $transaction->amount->value);
        $refunded = (int) $order->transactions->where('type', 'refund')->where('success', true)->sum(fn ($transaction) => $transaction->amount->value);
        $meta = (array) ($order->meta ?? []);
        if ($refunded < $charged) {
            $order->forceFill(['meta' => [...$meta, 'arevantes_refund_pending' => number_format($refunded / 100, 2, ',', '.').' € devueltos: preparar la rectificativa parcial desde la factura '.$invoice->number.'.']])->save();

            return null;
        }
        $credit = $this->issuer->creditNoteDraft($invoice, null);
        if (! $credit->locked_at) {
            $gateway = $order->transactions->where('type', 'refund')->where('success', true)->contains('driver', 'stripe') ? 'Stripe' : 'Redsys';
            $credit->update(['notes' => trim($credit->notes."\nDevolución por ".$gateway.' del pedido web '.$order->reference.'.')]);
            $credit = $this->issuer->issue($credit, ['issue_date' => today()->toDateString()], null);
        }
        unset($meta['arevantes_refund_pending']);
        $order->forceFill(['status' => 'refunded', 'meta' => [...$meta, 'arevantes_credit_note' => $credit->number]])->save();
        $this->releaseReservations($order);
        app(StoreBuyerMail::class)->send($order->refresh(), 'refunded', $credit->number);

        return $credit;
    }

    /**
     * Devolución total: lo reservado y aún sin expedir vuelve a estar libre (y a la
     * venta en la web). Lo ya expedido no se toca: la mercancía devuelta entra por
     * almacén cuando llegue.
     */
    private function releaseReservations(Order $order): void
    {
        $documentId = StoreOrderLink::where('lunar_order_id', $order->id)->value('sales_document_id');
        if (! $documentId) {
            return;
        }
        DB::transaction(function () use ($documentId, $order): void {
            StockReservation::query()->where('sales_document_id', $documentId)->where('status', 'active')->lockForUpdate()->get()
                ->each(function (StockReservation $reservation) use ($order): void {
                    $consumed = (float) $reservation->consumed_quantity;
                    $reservation->update([
                        ...($consumed > 0 ? ['quantity' => $consumed, 'status' => 'fulfilled'] : ['status' => 'released']),
                        'release_reason' => 'Devolución total del pedido web '.$order->reference.'.',
                    ]);
                });
        });
    }
}
