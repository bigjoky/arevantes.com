<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Services\Store\Redsys\RedsysGateway;
use App\Services\Store\Redsys\RedsysSignatureException;
use App\Services\Store\StoreCart;
use App\Services\Store\StoreCheckoutPayment;
use App\Services\Store\Storefront;
use App\Services\Store\Stripe\StripeGateway;
use App\Services\Store\Stripe\StripePayment;
use App\Services\Store\Stripe\StripeSignatureException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Lunar\Models\Order;
use Lunar\Models\Transaction;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Throwable;

/** Pago con Redsys: salida al TPV, retornos del comprador y notificación del banco. */
class PaymentController extends Controller
{
    private const PENDING_ORDER = 'store.pending_order';

    public function __construct(
        private StoreCheckoutPayment $payments,
        private RedsysGateway $redsys,
        private StripeGateway $stripe,
        private StoreCart $cart,
        private Storefront $storefront,
    ) {}

    public function start(Request $request): Response|RedirectResponse|HttpResponse
    {
        $data = $request->validate(['method' => ['required', 'in:card,bizum,stripe'], 'accept_terms' => ['nullable', 'boolean']]);
        $cart = $this->cart->current();
        if (! $cart || ! $cart->lines()->exists()) {
            return redirect($this->storefront->base().'/carrito');
        }
        $payment = $this->payments->start($cart, $data['method'], (bool) ($data['accept_terms'] ?? false));
        session([self::PENDING_ORDER => $payment['order']->id]);
        if (isset($payment['redirect'])) {
            // Stripe Checkout: página de pago alojada en Stripe.
            return Inertia::location($payment['redirect']);
        }

        return Inertia::render('store/pay', [
            'store' => $this->storefront->shared(),
            'endpoint' => $payment['endpoint'],
            'fields' => $payment['fields'],
            'method' => $data['method'],
        ]);
    }

    public function ok(Request $request): RedirectResponse
    {
        $this->applyReturn($request);

        return redirect($this->storefront->base().'/pedido/confirmado');
    }

    /** Vuelta de Stripe Checkout: la sesión se lee de la API de Stripe, no del navegador. */
    public function stripeReturn(Request $request): RedirectResponse
    {
        $id = (string) $request->query('session_id', '');
        try {
            $transaction = $this->payments->applyStripe($this->stripe->session($id));
            if ($transaction instanceof Transaction) {
                session([self::PENDING_ORDER => $transaction->order_id]);
            }
        } catch (Throwable $exception) {
            // El webhook confirmará el cobro igualmente; la pantalla lo mostrará pendiente.
            Log::warning('Stripe: no se pudo leer la sesión al volver.', ['error' => $exception->getMessage()]);
        }

        return redirect($this->storefront->base().'/pedido/confirmado');
    }

    /** Webhook de Stripe: sin sesión ni CSRF, validado por su firma. */
    public function stripeWebhook(Request $request): HttpResponse
    {
        try {
            $event = $this->stripe->verifyWebhook($request->getContent(), $request->header('Stripe-Signature'));
        } catch (StripeSignatureException $exception) {
            Log::warning('Stripe: webhook rechazado.', ['error' => $exception->getMessage(), 'ip' => $request->ip()]);

            return response('KO', 400);
        }
        $handled = ['checkout.session.completed', 'checkout.session.async_payment_succeeded', 'checkout.session.async_payment_failed', 'checkout.session.expired'];
        if (in_array($event['type'], $handled, true)) {
            $object = (array) data_get($event, 'data.object', []);
            // Se vuelve a leer la sesión para tener el pago y su cargo completos.
            $session = filled($object['id'] ?? null) && $this->stripe->configured() ? $this->stripe->session((string) $object['id']) : $object;
            $this->payments->applyStripe($session);
        }
        if (in_array($event['type'], ['refund.updated', 'refund.failed', 'charge.refund.updated'], true)) {
            $id = (string) data_get($event, 'data.object.id', '');
            $refund = $id !== '' && $this->stripe->configured() ? $this->stripe->refundStatus($id) : (array) data_get($event, 'data.object', []);
            app(StripePayment::class)->applyRefundUpdate($refund);
        }

        return response('OK');
    }

    public function ko(Request $request): RedirectResponse
    {
        $this->applyReturn($request);

        return redirect($this->storefront->base().'/pedido')->with('toast', ['type' => 'error', 'message' => __('The payment was not completed. Nothing has been charged; you can try again.')]);
    }

    /** Notificación en línea de Redsys: sin sesión ni CSRF, validada por su firma. */
    public function notify(Request $request): HttpResponse
    {
        try {
            $response = $this->redsys->verify($request->input('Ds_SignatureVersion'), $request->input('Ds_MerchantParameters'), $request->input('Ds_Signature'));
        } catch (RedsysSignatureException $exception) {
            Log::warning('Redsys: notificación rechazada.', ['error' => $exception->getMessage(), 'ip' => $request->ip()]);

            return response('KO', 400);
        }
        $this->payments->apply($response);

        return response('OK');
    }

    public function complete(): Response|RedirectResponse
    {
        $order = ($id = session(self::PENDING_ORDER)) ? Order::with(['lines', 'transactions'])->find($id) : null;
        if (! $order) {
            return redirect($this->storefront->base() ?: '/');
        }
        $transactions = $order->transactions->whereIn('driver', StoreCheckoutPayment::DRIVERS);
        $status = $order->placed_at ? 'paid' : ($transactions->contains('status', 'pending') ? 'pending' : 'failed');

        return Inertia::render('store/order-complete', [
            'store' => $this->storefront->shared(),
            'order' => [
                'reference' => $order->reference,
                'status' => $status,
                'email' => $order->meta['checkout']['email'] ?? null,
                'total' => $order->total->value / 100,
                'delivery' => $order->shippingLines->first()?->description,
                'lines' => $order->productLines->map(fn ($line) => ['description' => $line->description, 'quantity' => (int) $line->quantity, 'total' => $line->total->value / 100])->values(),
            ],
        ]);
    }

    /** Redsys suele añadir la respuesta firmada al retorno: se aplica igual que la notificación. */
    private function applyReturn(Request $request): void
    {
        if (! $request->filled('Ds_MerchantParameters')) {
            return;
        }
        try {
            $response = $this->redsys->verify($request->query('Ds_SignatureVersion'), $request->query('Ds_MerchantParameters'), $request->query('Ds_Signature'));
        } catch (RedsysSignatureException $exception) {
            Log::warning('Redsys: retorno con firma no válida.', ['error' => $exception->getMessage()]);

            return;
        }
        $transaction = $this->payments->apply($response);
        if ($transaction instanceof Transaction) {
            session([self::PENDING_ORDER => $transaction->order_id]);
        }
    }
}
