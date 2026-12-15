<?php

namespace App\Services\Store;

/** Datos comunes del escaparate: tipo de cliente, carrito, comprador y avisos de entrega. */
class Storefront
{
    private const TYPE_KEY = 'store.customer_type';

    public function __construct(private StoreCart $cart, private StoreShipping $shipping) {}

    /** retail (precios con IVA) o business (precios sin IVA). */
    public function customerType(): string
    {
        $type = session(self::TYPE_KEY) ?? ($this->cart->buyer()?->isBusiness() ? 'business' : 'retail');

        return $type === 'business' ? 'business' : 'retail';
    }

    public function setCustomerType(string $type): void
    {
        session([self::TYPE_KEY => $type === 'business' ? 'business' : 'retail']);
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
        $choices = collect($this->shipping->choices())->where('available', true);
        $zones = $choices->where('kind', 'ship')->pluck('zone')->all();
        $pickups = $choices->where('kind', 'pickup')->map(fn ($choice) => str_replace('Recogida en ', '', $choice['name']))->values()->all();

        return [
            'name' => config('store.name'),
            'base' => $this->base(),
            'customer_type' => $this->customerType(),
            'cart_count' => $this->cart->count(),
            'buyer' => $buyer ? ['name' => $buyer->name] : null,
            'delivery' => ['zones' => $zones, 'pickups' => $pickups],
        ];
    }
}
