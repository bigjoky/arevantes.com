<?php

namespace App\Services\Store;

use App\Models\Store\StoreSetting;

/** Datos comunes del escaparate: tipo de cliente, carrito, comprador y avisos de entrega. */
class Storefront
{
    public function __construct(private StoreCart $cart, private StoreShipping $shipping) {}

    /**
     * Lo decide la cuenta, no el visitante: business solo con acceso de empresa
     * concedido (precios sin IVA); el resto, incluidos los invitados, retail.
     */
    public function customerType(): string
    {
        return $this->cart->buyer()?->isBusiness() ? 'business' : 'retail';
    }

    public function base(): string
    {
        return config('store.domain') ? '' : '/'.trim((string) config('store.path'), '/');
    }

    /** URL absoluta del escaparate (retornos y notificación de Redsys). */
    public function url(string $path = ''): string
    {
        $path = ltrim($path, '/');

        return config('store.domain') ? 'https://'.config('store.domain').'/'.$path : url($this->base().'/'.$path);
    }

    public function shared(): array
    {
        $buyer = $this->cart->buyer();
        $settings = StoreSetting::read();
        $choices = collect($this->shipping->choices())->where('available', true);
        $zones = $choices->where('kind', 'ship')->pluck('zone')->all();
        $pickups = $choices->where('kind', 'pickup')->map(fn ($choice) => str_replace('Recogida en ', '', $choice['name']))->values()->all();

        return [
            'name' => config('store.name'),
            'base' => $this->base(),
            'customer_type' => $this->customerType(),
            'cart_count' => $this->cart->count(),
            'buyer' => $buyer ? ['name' => $buyer->name, 'business_pending' => $buyer->businessPending()] : null,
            'delivery' => ['zones' => $zones, 'pickups' => $pickups],
            'legal' => ['terms' => $settings->hasTerms(), 'withdrawal' => $settings->hasWithdrawal()],
            'site_url' => config('store.domain') ? rtrim((string) config('app.url'), '/') : '',
        ];
    }
}
