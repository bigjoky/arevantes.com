<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Services\Store\Redsys\RedsysGateway;
use App\Services\Store\Redsys\RedsysSignatureException;
use App\Services\Store\StoreCart;
use App\Services\Store\StoreCheckoutPayment;
use App\Services\Store\Storefront;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Lunar\Models\Order;
use Lunar\Models\Transaction;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Pago con Redsys: salida al TPV, retornos del comprador y notificación del banco. */
class PaymentController extends Controller
{
    private const PENDING_ORDER = 'store.pending_order';

    public function __construct(
        private StoreCheckoutPayment $payments,
        private RedsysGateway $redsys,
        private StoreCart $cart,
        private Storefront $storefront,
    ) {}

    public function start(Request $request): Response|RedirectResponse
    {
        $data = $request->validate(['method' => ['required', 'in:card,bizum'], 'accept_terms' => ['nullable', 'boolean']]);
        $cart = $this->cart->current();
        if (! $cart || ! $cart->lines()->exists()) {
            return redirect($this->storefront->base().'/carrito');
        }
        $payment = $this->payments->start($cart, $data['method'], (bool) ($data['accept_terms'] ?? false));
        session([self::PENDING_ORDER => $payment['order']->id]);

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
        $transactions = $order->transactions->where('driver', StoreCheckoutPayment::DRIVER);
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
