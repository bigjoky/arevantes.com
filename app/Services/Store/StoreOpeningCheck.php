<?php

namespace App\Services\Store;

use App\Models\CompanyProfile;
use App\Models\Store\StoreProductLink;
use App\Models\Store\StoreSetting;
use App\Services\Store\Redsys\RedsysGateway;
use App\Services\Store\Stripe\StripeGateway;

/**
 * Lista de comprobación de la apertura de la tienda, calculada con la
 * configuración real. Nada se da por bueno sin un dato que lo respalde: lo que
 * depende de una gestión externa (gestoría) solo cuenta cuando alguien lo marca.
 *
 * Estados: ok, missing (falta y bloquea), warning (revisar; bloquea solo si
 * `blocking`) e info (no bloquea).
 */
class StoreOpeningCheck
{
    public function __construct(
        private StoreShipping $shipping,
        private StoreStockSync $stock,
        private RedsysGateway $redsys,
        private StripeGateway $stripe,
    ) {}

    /**
     * @return list<array{key: string, group: string, title: string, status: string, blocking: bool, detail: string, href: ?string}>
     */
    public function items(): array
    {
        $settings = StoreSetting::read();
        $company = CompanyProfile::query()->first();
        $items = [];

        $missing = collect(['legal_name' => 'razón social', 'tax_id' => 'NIF', 'address' => 'dirección', 'email' => 'correo'])
            ->filter(fn (string $label, string $field) => blank($company?->{$field} ?? config('company.'.$field)))->values();
        $items[] = $this->item('company', 'Textos legales', 'Datos de la empresa en el aviso legal', $missing->isEmpty() ? 'ok' : 'missing',
            $missing->isEmpty() ? 'Aviso legal, privacidad y cookies se generan con los datos de la empresa.' : 'Faltan: '.$missing->implode(', ').'.', '/company/settings');
        $items[] = $this->item('terms', 'Textos legales', 'Condiciones de venta', $settings->hasTerms() ? 'ok' : 'missing',
            $settings->hasTerms() ? 'Publicadas el '.$settings->terms_updated_at?->format('d/m/Y').'.' : 'Sin texto. Sin condiciones no se puede pagar.', '/store/opening/legal');
        $items[] = $this->item('withdrawal', 'Textos legales', 'Desistimiento y devoluciones', $settings->hasWithdrawal() ? 'ok' : 'missing',
            $settings->hasWithdrawal() ? 'Publicado el '.$settings->withdrawal_updated_at?->format('d/m/Y').'.' : 'Sin texto. Sin él no se puede pagar.', '/store/opening/legal');

        $warehouses = $this->stock->warehouses();
        $items[] = $this->item('warehouse', 'Catálogo y entrega', 'Almacén que vende en la web', $warehouses->isNotEmpty() ? 'ok' : 'missing',
            $warehouses->isNotEmpty() ? $warehouses->pluck('name')->implode(', ').'.' : 'Ningún almacén activo y utilizable (ni el almacén por defecto).', null);
        $published = StoreProductLink::query()->whereNotNull('published_at')->whereNull('withdrawn_at');
        $count = (clone $published)->count();
        $withStock = (clone $published)->where('synced_stock', '>', 0)->count();
        $items[] = $this->item('catalog', 'Catálogo y entrega', 'Artículos publicados', $count === 0 ? 'missing' : ($withStock === 0 ? 'warning' : 'ok'),
            $count === 0 ? 'Ningún artículo publicado.' : $count.($count === 1 ? ' publicado, ' : ' publicados, ').$withStock.' con stock.', '/store/products', $count === 0);
        $choices = collect($this->shipping->choices())->where('available', true);
        $items[] = $this->item('shipping', 'Catálogo y entrega', 'Envíos y recogida', $choices->isNotEmpty() ? 'ok' : 'missing',
            $choices->isNotEmpty() ? $choices->map(fn (array $choice) => $choice['name'].' ('.number_format((float) $choice['price'], 2, ',', '.').' €)')->implode(', ').'.' : 'Ninguna tarifa: el comprador no puede elegir entrega.', '/store/opening/shipping');

        // Basta una pasarela en real: Redsys, Stripe o las dos.
        $redsys = $this->redsys->configured();
        $redsysLive = $redsys && config('store.redsys.environment') === 'live';
        $stripe = $this->stripe->configured();
        $stripeLive = $this->stripe->live();
        $items[] = $this->item('payment', 'Pago', 'Pasarela de pago', $redsysLive || $stripeLive ? 'ok' : ($redsys || $stripe ? 'warning' : 'missing'),
            ! $redsys && ! $stripe ? 'Ninguna configurada: Redsys (STORE_REDSYS_MERCHANT_CODE y STORE_REDSYS_SECRET) o Stripe (STORE_STRIPE_SECRET).' : ($redsysLive || $stripeLive ? 'Cobra de verdad.' : 'Solo en pruebas: no cobra de verdad. Para abrir, claves reales de Redsys (STORE_REDSYS_ENV=live) o de Stripe (sk_live_…).'), null, true);
        $items[] = $this->item('redsys', 'Pago', 'Redsys (tarjeta y Bizum)', $redsysLive ? 'ok' : 'info',
            ! $redsys ? 'Sin configurar.' : ($redsysLive ? 'Entorno real.' : 'Entorno de pruebas.'), null, false);
        $items[] = $this->item('stripe', 'Pago', 'Stripe (tarjeta, Apple Pay y Google Pay)', ! $stripe ? 'info' : ($stripe && ! $this->stripe->webhookConfigured() ? 'warning' : ($stripeLive ? 'ok' : 'info')),
            ! $stripe ? 'Sin configurar (opcional).' : (($stripeLive ? 'Entorno real.' : 'Entorno de pruebas.').($this->stripe->webhookConfigured() ? '' : ' Falta el webhook (STORE_STRIPE_WEBHOOK_SECRET): sin él, un pago se confirma solo si el comprador vuelve a la tienda.')),
            null, $stripeLive && ! $this->stripe->webhookConfigured());
        $items[] = $this->item('bizum', 'Pago', 'Bizum', $this->redsys->bizum() ? 'ok' : 'info',
            $this->redsys->bizum() ? 'Activado.' : 'Desactivado. Solo si el banco lo tiene contratado (STORE_REDSYS_BIZUM).', null, false);

        $limit = number_format((float) config('store.simplified_invoice_limit'), 0, ',', '.');
        $items[] = $this->item('invoice_limit', 'Facturación', 'Límite de la factura simplificada', $settings->simplified_limit_confirmed_at ? 'ok' : 'warning',
            $settings->simplified_limit_confirmed_at ? $limit.' € confirmado con la gestoría el '.$settings->simplified_limit_confirmed_at->format('d/m/Y').'.' : $limit.' € pendiente de confirmar con la gestoría.', null, false);

        $mailer = (string) config('mail.default');
        $realMail = ! in_array($mailer, ['log', 'array'], true);
        $items[] = $this->item('mail', 'Comunicación', 'Correo saliente', $realMail ? 'ok' : 'missing', $realMail ? 'Configurado ('.$mailer.').' : 'Sin correo real: los correos se quedan en el registro.', null);
        $mailApproved = (bool) config('automation.approved.store_customer_mail');
        $items[] = $this->item('business_mail', 'Comunicación', 'Aviso al conceder la cuenta de empresa', $mailApproved ? 'ok' : 'info',
            $mailApproved ? 'Activado.' : 'Desactivado (STORE_CUSTOMER_MAIL_APPROVED). El comprador lo ve al entrar.', null, false);
        $items[] = $this->item('withdrawal_ack', 'Comunicación', 'Acuse de recibo del desistimiento', $mailApproved && $realMail ? 'ok' : 'warning',
            $mailApproved && $realMail ? 'Se envía solo al confirmar el desistimiento.' : 'El comprador solo lo ve y descarga en pantalla. La ley exige enviárselo: activa los correos a clientes (STORE_CUSTOMER_MAIL_APPROVED).', null, false);
        $stockApproved = (bool) config('automation.approved.store_stock');
        $items[] = $this->item('stock_sync', 'Comunicación', 'Repaso nocturno del stock web', $stockApproved ? 'ok' : 'info',
            $stockApproved ? 'Activado.' : 'Desactivado (STORE_STOCK_SYNC_APPROVED). El stock se actualiza igualmente con cada movimiento.', null, false);

        $domain = config('store.domain');
        $items[] = $this->item('domain', 'Apertura', 'Dirección de la tienda', $domain ? 'ok' : 'info',
            $domain ? $domain.'.' : 'Sin subdominio: se abrirá en '.rtrim((string) config('app.url'), '/').'/'.trim((string) config('store.path'), '/').'.', null, false);
        $items[] = $this->item('enabled', 'Apertura', 'Escaparate público', config('store.enabled') ? 'ok' : 'info',
            config('store.enabled') ? 'Encendido.' : 'Apagado. Se enciende al final (STORE_ENABLED=true), con todo lo anterior listo.', null, false);

        return $items;
    }

    /** Lista para abrir: ningún punto bloqueante pendiente. */
    public function ready(?array $items = null): bool
    {
        return collect($items ?? $this->items())->every(fn (array $item) => $item['status'] === 'ok' || ! $item['blocking']);
    }

    private function item(string $key, string $group, string $title, string $status, string $detail, ?string $href, ?bool $blocking = null): array
    {
        return ['key' => $key, 'group' => $group, 'title' => $title, 'status' => $status, 'blocking' => $blocking ?? $status === 'missing', 'detail' => $detail, 'href' => $href];
    }
}
