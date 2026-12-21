<?php

namespace App\Services\Store\Stripe;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Stripe Checkout por su API REST (sin SDK): sesión de pago alojada en Stripe,
 * consulta de la sesión, firma de los webhooks y devoluciones. Importes en
 * céntimos de euro.
 */
class StripeGateway
{
    private const API = 'https://api.stripe.com/v1';

    /** Margen de los webhooks firmados frente a reenvíos antiguos. */
    private const TOLERANCE = 300;

    public function configured(): bool
    {
        return str_starts_with((string) config('store.stripe.secret'), 'sk_');
    }

    public function live(): bool
    {
        return str_starts_with((string) config('store.stripe.secret'), 'sk_live_');
    }

    public function webhookConfigured(): bool
    {
        return filled(config('store.stripe.webhook_secret'));
    }

    /**
     * @param  array{reference: string, amount: int, description: string, email: ?string, success_url: string, cancel_url: string, order_id: int}  $data
     * @return array<string, mixed> sesión de Checkout (id, url…)
     */
    public function createSession(array $data): array
    {
        return $this->client()->asForm()->post(self::API.'/checkout/sessions', array_filter([
            'mode' => 'payment',
            // Solo lo que anuncia la tienda: con tarjeta, Stripe incluye Apple Pay y Google Pay.
            // Sin fijarlo ofrecería también los métodos activos en la cuenta (Klarna, Bancontact…).
            'payment_method_types' => ['card'],
            'locale' => 'es',
            'client_reference_id' => $data['reference'],
            'customer_email' => $data['email'],
            'success_url' => $data['success_url'],
            'cancel_url' => $data['cancel_url'],
            'line_items' => [[
                'quantity' => 1,
                'price_data' => ['currency' => 'eur', 'unit_amount' => $data['amount'], 'product_data' => ['name' => $data['description']]],
            ]],
            'metadata' => ['lunar_order_id' => (string) $data['order_id'], 'reference' => $data['reference']],
            'payment_intent_data' => ['description' => $data['description'], 'metadata' => ['lunar_order_id' => (string) $data['order_id'], 'reference' => $data['reference']]],
        ], fn ($value) => $value !== null && $value !== ''))->throw()->json();
    }

    /** @return array<string, mixed> sesión con el pago y su cargo expandidos */
    public function session(string $id): array
    {
        if (! preg_match('/^cs_[A-Za-z0-9_]+$/', $id)) {
            throw new RuntimeException('Identificador de sesión de Stripe no válido.');
        }

        return $this->client()->get(self::API.'/checkout/sessions/'.$id, ['expand' => ['payment_intent.latest_charge']])->throw()->json();
    }

    /** @return array<string, mixed> devolución tal como la tiene Stripe ahora */
    public function refundStatus(string $id): array
    {
        if (! preg_match('/^re_[A-Za-z0-9_]+$/', $id)) {
            throw new RuntimeException('Identificador de devolución de Stripe no válido.');
        }

        return $this->client()->get(self::API.'/refunds/'.$id)->throw()->json();
    }

    /** @return array<string, mixed> devolución creada (status: succeeded, pending o failed) */
    public function refund(string $paymentIntent, int $cents, string $idempotencyKey): array
    {
        return $this->client()->asForm()->withHeaders(['Idempotency-Key' => $idempotencyKey])
            ->post(self::API.'/refunds', ['payment_intent' => $paymentIntent, 'amount' => $cents])->throw()->json();
    }

    /**
     * Comprueba la cabecera Stripe-Signature (t=…,v1=…) con la clave del webhook.
     *
     * @return array<string, mixed> evento decodificado
     *
     * @throws StripeSignatureException
     */
    public function verifyWebhook(string $payload, ?string $header, ?int $now = null): array
    {
        $secret = (string) config('store.stripe.webhook_secret');
        if ($secret === '' || blank($header)) {
            throw new StripeSignatureException('Webhook de Stripe sin firma o sin clave configurada.');
        }
        $timestamp = null;
        $signatures = [];
        foreach (explode(',', (string) $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($key === 't') {
                $timestamp = ctype_digit($value) ? (int) $value : null;
            } elseif ($key === 'v1') {
                $signatures[] = $value;
            }
        }
        if ($timestamp === null || $signatures === [] || abs(($now ?? time()) - $timestamp) > self::TOLERANCE) {
            throw new StripeSignatureException('Firma de Stripe caducada o incompleta.');
        }
        $expected = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);
        if (! collect($signatures)->contains(fn (string $signature) => hash_equals($expected, $signature))) {
            throw new StripeSignatureException('Firma de Stripe no válida.');
        }
        $event = json_decode($payload, true);
        if (! is_array($event) || ! isset($event['type'])) {
            throw new StripeSignatureException('Evento de Stripe ilegible.');
        }

        return $event;
    }

    private function client(): PendingRequest
    {
        $secret = (string) config('store.stripe.secret');
        if (! $this->configured()) {
            throw new RuntimeException('La clave de Stripe no está configurada.');
        }

        return Http::withToken($secret)->acceptJson()->timeout(30);
    }
}
