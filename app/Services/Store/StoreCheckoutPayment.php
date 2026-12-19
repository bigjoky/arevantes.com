<?php

namespace App\Services\Store;

use App\Jobs\Store\CreateStoreSalesOrder;
use App\Models\Store\StoreSetting;
use App\Services\Store\Redsys\RedsysGateway;
use App\Services\Store\Stripe\StripeGateway;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Lunar\Exceptions\DisallowMultipleCartOrdersException;
use Lunar\Models\Cart;
use Lunar\Models\Order;
use Lunar\Models\Transaction;
use Throwable;

/**
 * Pago del pedido web con Redsys (tarjeta y Bizum) o con Stripe Checkout. Lunar
 * guarda el pedido y sus transacciones; al confirmarse el pago se encola el
 * pedido de venta de Arevantes.
 */
class StoreCheckoutPayment
{
    public const DRIVER = 'redsys';

    public const STRIPE = 'stripe';

    /** Pasarelas cuyas transacciones son cobros de la tienda. */
    public const DRIVERS = [self::DRIVER, self::STRIPE];

    public function __construct(
        private RedsysGateway $redsys,
        private StripeGateway $stripe,
        private StoreCart $carts,
        private Storefront $storefront,
    ) {}

    public function available(): bool
    {
        return $this->unavailableReason() === null;
    }

    /** Por qué no se puede pagar todavía: TPV sin configurar o textos legales sin publicar. */
    public function unavailableReason(): ?string
    {
        return match (true) {
            ! config('store.enabled') || $this->methods() === [] => 'gateway',
            ! StoreSetting::read()->legalReady() => 'legal',
            default => null,
        };
    }

    /**
     * Formas de pago ofrecidas: card y bizum (Redsys), stripe (Stripe Checkout).
     *
     * @return list<string>
     */
    public function methods(): array
    {
        return array_values(array_filter([
            $this->redsys->configured() ? 'card' : null,
            $this->redsys->bizum() ? 'bizum' : null,
            $this->stripe->configured() ? 'stripe' : null,
        ]));
    }

    /**
     * Prepara el pedido (borrador de Lunar) y la salida a la pasarela: formulario
     * firmado hacia Redsys o dirección de la sesión de Stripe Checkout.
     *
     * @return array{order: Order, endpoint?: string, fields?: array<string, string>, redirect?: string}
     */
    public function start(Cart $cart, string $method, bool $acceptedTerms = false): array
    {
        if (! $this->available() || ! in_array($method, $this->methods(), true)) {
            throw ValidationException::withMessages(['payment' => __('Card payment is not available yet.')]);
        }
        if (! $acceptedTerms) {
            throw ValidationException::withMessages(['accept_terms' => __('Accept the terms of sale and the withdrawal policy to pay.')]);
        }
        $settings = StoreSetting::read();
        // Versión aceptada: la fecha de publicación de cada texto en ese momento.
        $acceptance = ['accepted_at' => now()->toIso8601String(), 'terms_version' => $settings->terms_updated_at?->toIso8601String(), 'withdrawal_version' => $settings->withdrawal_updated_at?->toIso8601String()];
        $checkout = (array) ($cart->meta['checkout'] ?? []);
        if ($checkout === [] || ! $cart->getShippingOption() || ! $cart->billingAddress) {
            throw ValidationException::withMessages(['payment' => __('Save your details and delivery before paying.')]);
        }
        foreach ($this->carts->summary($cart, 'retail')['lines'] as $line) {
            if (! $line['available'] || $line['quantity'] > $line['stock']) {
                throw ValidationException::withMessages(['payment' => __('Some products in your cart are no longer available in that quantity. Review the cart.')]);
            }
        }

        return DB::transaction(function () use ($cart, $method, $checkout, $acceptance): array {
            try {
                $order = $cart->createOrder();
            } catch (DisallowMultipleCartOrdersException) {
                throw ValidationException::withMessages(['payment' => __('This cart has already been paid.')]);
            }
            $order->update(['meta' => [...(array) ($order->meta ?? []), 'checkout' => $checkout, 'store_buyer_id' => $this->carts->buyer()?->id, 'legal_acceptance' => $acceptance]]);
            if ($method === 'stripe') {
                return $this->startStripe($order, $checkout);
            }
            $reference = $this->redsys->newOrderNumber();
            Transaction::create([
                'order_id' => $order->id, 'success' => false, 'type' => 'intent', 'driver' => self::DRIVER,
                'amount' => $order->total->value, 'reference' => $reference, 'status' => 'pending',
                'card_type' => $method, 'meta' => ['method' => $method],
            ]);
            $parameters = [
                'DS_MERCHANT_AMOUNT' => (string) $order->total->value,
                'DS_MERCHANT_ORDER' => $reference,
                'DS_MERCHANT_MERCHANTCODE' => (string) config('store.redsys.merchant_code'),
                'DS_MERCHANT_CURRENCY' => '978',
                'DS_MERCHANT_TRANSACTIONTYPE' => '0',
                'DS_MERCHANT_TERMINAL' => (string) config('store.redsys.terminal'),
                'DS_MERCHANT_MERCHANTURL' => $this->storefront->url('redsys/notificacion'),
                'DS_MERCHANT_URLOK' => $this->storefront->url('pedido/pago/ok'),
                'DS_MERCHANT_URLKO' => $this->storefront->url('pedido/pago/ko'),
                'DS_MERCHANT_PRODUCTDESCRIPTION' => mb_substr('Pedido '.$order->reference, 0, 125),
                'DS_MERCHANT_TITULAR' => mb_substr((string) ($checkout['name'] ?? ''), 0, 60),
                'DS_MERCHANT_MERCHANTNAME' => mb_substr((string) config('store.redsys.merchant_name'), 0, 25),
                'DS_MERCHANT_CONSUMERLANGUAGE' => '001',
            ];
            if ($method === 'bizum') {
                $parameters['DS_MERCHANT_PAYMETHODS'] = 'z';
            }

            return ['order' => $order, 'endpoint' => $this->redsys->endpoint(), 'fields' => $this->redsys->sign($parameters)];
        });
    }

    /**
     * Sesión de Stripe Checkout por el total del pedido. Si Stripe falla, la
     * transacción de la base se deshace y el comprador puede volver a intentarlo.
     *
     * @return array{order: Order, redirect: string}
     */
    private function startStripe(Order $order, array $checkout): array
    {
        try {
            $session = $this->stripe->createSession([
                'reference' => (string) $order->reference,
                'amount' => (int) $order->total->value,
                'description' => mb_substr('Pedido '.$order->reference.' · '.config('store.name'), 0, 120),
                'email' => $checkout['email'] ?? null,
                'success_url' => $this->storefront->url('pedido/pago/stripe').'?session_id={CHECKOUT_SESSION_ID}',
                'cancel_url' => $this->storefront->url('pedido/pago/ko'),
                'order_id' => $order->id,
            ]);
        } catch (Throwable $exception) {
            Log::warning('Stripe: no se pudo crear la sesión de pago.', ['order' => $order->id, 'error' => $exception->getMessage()]);
            $session = [];
        }
        if (blank($session['id'] ?? null) || blank($session['url'] ?? null)) {
            throw ValidationException::withMessages(['payment' => __('Stripe is not available right now. Try again in a few minutes.')]);
        }
        Transaction::create([
            'order_id' => $order->id, 'success' => false, 'type' => 'intent', 'driver' => self::STRIPE,
            'amount' => $order->total->value, 'reference' => $session['id'], 'status' => 'pending',
            'card_type' => 'stripe', 'meta' => ['method' => 'stripe'],
        ]);

        return ['order' => $order, 'redirect' => (string) $session['url']];
    }

    /**
     * Aplica una sesión de Stripe Checkout leída de su API o de un webhook firmado.
     * Idempotente como la de Redsys: el retorno y el webhook pueden llegar los dos.
     */
    public function applyStripe(array $session): ?Transaction
    {
        $reference = (string) ($session['id'] ?? '');
        $placed = false;
        $transaction = DB::transaction(function () use ($reference, $session, &$placed): ?Transaction {
            $intent = Transaction::query()->where('driver', self::STRIPE)->where('reference', $reference)->whereIn('type', ['intent', 'capture'])->lockForUpdate()->first();
            if (! $intent) {
                Log::warning('Stripe: sesión de un pedido desconocido.', ['session' => $reference]);

                return null;
            }
            $order = Order::query()->lockForUpdate()->findOrFail($intent->order_id);
            if ($intent->status !== 'pending') {
                return $intent;
            }
            $paymentIntent = $session['payment_intent'] ?? null;
            $charge = is_array($paymentIntent) ? ($paymentIntent['latest_charge'] ?? null) : null;
            $card = is_array($charge) ? data_get($charge, 'payment_method_details.card', []) : [];
            $meta = [
                ...(array) $intent->meta,
                'payment_intent' => is_array($paymentIntent) ? ($paymentIntent['id'] ?? null) : $paymentIntent,
                'charge' => is_array($charge) ? ($charge['id'] ?? null) : $charge,
                'card_brand' => $card['brand'] ?? null, 'card_country' => $card['country'] ?? null,
                'wallet' => data_get($card, 'wallet.type'),
            ];
            if (($session['status'] ?? null) === 'expired') {
                $intent->update(['status' => 'failed', 'meta' => $meta, 'notes' => 'Stripe: la sesión de pago caducó sin cobro.']);

                return $intent;
            }
            $amountMatches = (int) ($session['amount_total'] ?? -1) === (int) $intent->amount->value && strtolower((string) ($session['currency'] ?? '')) === 'eur';
            if (($session['payment_status'] ?? null) !== 'paid') {
                return $intent;
            }
            if (! $amountMatches) {
                $intent->update(['status' => 'failed', 'meta' => $meta, 'notes' => 'Stripe: el importe no coincide con el pedido.']);
                Log::warning('Stripe: cobro con importe distinto del pedido; revisar devolución.', ['order' => $order->id, 'session' => $reference]);

                return $intent;
            }
            $intent->update([
                'type' => 'capture', 'success' => true, 'status' => 'paid', 'captured_at' => now(), 'meta' => $meta,
                'last_four' => $card['last4'] ?? null,
            ]);
            if (! $order->placed_at) {
                $order->update(['placed_at' => now(), 'status' => 'payment-received']);
                $placed = true;
            } else {
                Log::warning('Stripe: cobro adicional sobre un pedido ya pagado; revisar devolución.', ['order' => $order->id, 'session' => $reference]);
            }

            return $intent;
        });
        if ($placed && $transaction) {
            CreateStoreSalesOrder::dispatch($transaction->order_id);
        }

        return $transaction;
    }

    /**
     * Aplica una respuesta ya verificada de Redsys. Idempotente: la notificación
     * y el retorno del comprador pueden llegar los dos, y Redsys reintenta.
     */
    public function apply(array $response): ?Transaction
    {
        $reference = (string) ($response['ds_order'] ?? '');
        $placed = false;
        $transaction = DB::transaction(function () use ($reference, $response, &$placed): ?Transaction {
            $intent = Transaction::query()->where('driver', self::DRIVER)->where('reference', $reference)->whereIn('type', ['intent', 'capture'])->lockForUpdate()->first();
            if (! $intent) {
                Log::warning('Redsys: respuesta de un pedido desconocido.', ['ds_order' => $reference]);

                return null;
            }
            $order = Order::query()->lockForUpdate()->findOrFail($intent->order_id);
            if ($intent->status !== 'pending') {
                return $intent;
            }
            $code = $response['ds_response'] ?? null;
            $amountMatches = (string) ($response['ds_amount'] ?? '') === (string) $intent->amount->value && (string) ($response['ds_currency'] ?? '') === '978';
            $meta = [...(array) $intent->meta, 'ds_response' => $code, 'authorisation_code' => trim((string) ($response['ds_authorisationcode'] ?? '')), 'card_country' => $response['ds_card_country'] ?? null, 'card_brand' => $response['ds_card_brand'] ?? null];
            if (! RedsysGateway::authorized($code) || ! $amountMatches) {
                $intent->update(['status' => 'failed', 'meta' => $meta, 'notes' => $amountMatches ? 'Redsys: pago no autorizado ('.$code.').' : 'Redsys: el importe no coincide con el pedido.']);

                return $intent;
            }
            $number = preg_replace('/\D/', '', (string) ($response['ds_card_number'] ?? ''));
            $intent->update([
                'type' => 'capture', 'success' => true, 'status' => 'paid', 'captured_at' => now(), 'meta' => $meta,
                'last_four' => $number !== '' ? substr($number, -4) : null,
            ]);
            if (! $order->placed_at) {
                $order->update(['placed_at' => now(), 'status' => 'payment-received']);
                $placed = true;
            } else {
                Log::warning('Redsys: cobro adicional sobre un pedido ya pagado; revisar devolución.', ['order' => $order->id, 'ds_order' => $reference]);
            }

            return $intent;
        });
        if ($placed && $transaction) {
            CreateStoreSalesOrder::dispatch($transaction->order_id);
        }

        return $transaction;
    }
}
