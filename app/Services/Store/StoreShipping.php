<?php

namespace App\Services\Store;

use App\Models\Store\StoreSetting;
use App\Models\Warehouse;
use Closure;
use Illuminate\Support\Collection;
use Lunar\Base\ShippingModifier;
use Lunar\DataTypes\Price;
use Lunar\DataTypes\ShippingOption;
use Lunar\Facades\ShippingManifest;
use Lunar\Models\Contracts\Cart;
use Lunar\Models\Currency;
use Lunar\Models\TaxClass;

/**
 * Envíos propios: tarifa a península y tarifa a Baleares (IVA incluido) y recogida en
 * los almacenes que venden en la web. La tarifa se edita en Arevantes («Envíos y
 * recogida»); si allí está vacía se usa la del servidor (`store.shipping`). Una
 * tarifa sin valor no se ofrece: la tienda no inventa precios de envío.
 */
class StoreShipping extends ShippingModifier
{
    /** Códigos postales fuera del ámbito aprobado: Canarias, Ceuta y Melilla. */
    private const NOT_SERVED = ['35', '38', '51', '52'];

    public function __construct(private StoreStockSync $stock) {}

    public function handle(Cart $cart, Closure $next)
    {
        ShippingManifest::addOptions($this->lunarOptions($cart));

        return $next($cart);
    }

    /** null: código postal fuera del ámbito (o inválido). */
    public static function zoneFor(?string $postcode): ?string
    {
        $postcode = trim((string) $postcode);
        if (! preg_match('/^\d{5}$/', $postcode) || in_array(substr($postcode, 0, 2), self::NOT_SERVED, true) || (int) substr($postcode, 0, 2) > 52 || substr($postcode, 0, 2) === '00') {
            return null;
        }

        return str_starts_with($postcode, '07') ? 'baleares' : 'peninsula';
    }

    /** Puntos de recogida: los almacenes cuyo stock se vende en la web. */
    public function pickupPoints(): Collection
    {
        return $this->stock->warehouses()->map(fn (Warehouse $warehouse) => [
            'code' => $warehouse->code,
            'name' => $warehouse->name,
            'address' => collect([$warehouse->address, trim($warehouse->postal_code.' '.$warehouse->city)])->filter()->implode(', '),
            'street' => $warehouse->address,
            'postcode' => $warehouse->postal_code,
            'city' => $warehouse->city,
        ])->values();
    }

    /**
     * Opciones para la pantalla de entrega, configuradas o no.
     *
     * @return list<array{identifier: string, kind: string, name: string, description: ?string, price: ?float, available: bool}>
     */
    public function choices(): array
    {
        $choices = [];
        $settings = StoreSetting::read();
        foreach (['peninsula' => 'Envío a península', 'baleares' => 'Envío a Baleares'] as $zone => $name) {
            $price = $this->configuredPrice($zone, $settings);
            $choices[] = ['identifier' => 'ship-'.$zone, 'kind' => 'ship', 'zone' => $zone, 'name' => $name, 'description' => null, 'price' => $price, 'available' => $price !== null];
        }
        $pickup = $this->configuredPrice('pickup', $settings);
        foreach ($this->pickupPoints() as $point) {
            $choices[] = ['identifier' => 'pickup-'.$point['code'], 'kind' => 'pickup', 'zone' => null, 'name' => 'Recogida en '.$point['name'], 'description' => $point['address'] ?: null, 'price' => $pickup, 'available' => $pickup !== null];
        }

        return $choices;
    }

    /** Opciones de Lunar para el carrito según la dirección de envío. */
    public function lunarOptions(Cart $cart): Collection
    {
        $currency = Currency::getDefault();
        $taxClass = TaxClass::getDefault() ?? TaxClass::first();
        if (! $currency || ! $taxClass) {
            return collect();
        }
        $zone = self::zoneFor($cart->shippingAddress?->postcode);

        return collect($this->choices())
            ->filter(fn (array $choice) => $choice['available'] && ($choice['kind'] === 'pickup' || $zone === null || $choice['zone'] === $zone))
            ->map(fn (array $choice) => new ShippingOption(
                name: $choice['name'],
                description: $choice['description'],
                identifier: $choice['identifier'],
                price: new Price($this->exclusiveCents($choice['price'], $taxClass), $currency, 1),
                taxClass: $taxClass,
                collect: $choice['kind'] === 'pickup',
            ))->values();
    }

    /** Tarifa vigente: la de Arevantes y, si está vacía, la del servidor. */
    public function configuredPrice(string $key, ?StoreSetting $settings = null): ?float
    {
        $value = ($settings ?? StoreSetting::read())->{StoreSetting::SHIPPING_FIELDS[$key]};
        $value = $value === null || $value === '' ? config('store.shipping.'.$key) : $value;

        return $value === null || $value === '' || ! is_numeric($value) ? null : round((float) $value, 2);
    }

    private function exclusiveCents(float $inclusive, TaxClass $taxClass): int
    {
        $rate = (float) $taxClass->taxRateAmounts()->sum('percentage');

        return (int) round($inclusive * 100 / (1 + $rate / 100));
    }
}
