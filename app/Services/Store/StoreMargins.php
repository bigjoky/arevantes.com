<?php

namespace App\Services\Store;

use App\Models\Product;
use App\Models\Store\StoreProductLink;
use App\Models\Store\StoreSetting;

/**
 * Márgenes de la tienda: porcentaje que se suma al precio de compra sin IVA.
 * Manda el más concreto: el del artículo, el de su marca y el general.
 */
class StoreMargins
{
    /** Particular (cliente general) y empresa (instaladores). */
    public const GROUPS = ['retail', 'business'];

    public const RULE = ['nullable', 'numeric', 'min:0', 'max:1000', 'decimal:0,2'];

    /** @return array{margin: float, source: 'product'|'brand'|'general'}|null */
    public function effective(StoreProductLink $link, string $group): ?array
    {
        $own = $link->{'margin_'.$group};

        return $own !== null ? ['margin' => (float) $own, 'source' => 'product'] : $this->inherited($link->product, $group);
    }

    /** Margen que se aplica si el artículo no tiene uno propio. */
    public function inherited(?Product $product, string $group): ?array
    {
        $column = 'margin_'.$group;
        $brand = $product?->brand?->{$column};
        if ($brand !== null) {
            return ['margin' => (float) $brand, 'source' => 'brand'];
        }
        $general = StoreSetting::read()->{$column};

        return $general !== null ? ['margin' => (float) $general, 'source' => 'general'] : null;
    }

    /** Céntimos sin IVA de `units` unidades con el margen, o null si el artículo no tiene coste. */
    public static function cents(mixed $cost, mixed $margin, int $units = 1): ?int
    {
        $cost = (int) round((float) $cost * 100);
        if ($cost <= 0 || $margin === null) {
            return null;
        }

        // Con enteros (margen en centésimas de punto) para que el medio céntimo redondee siempre hacia arriba.
        return intdiv($cost * $units * (10000 + (int) round((float) $margin * 100)) * 2 + 10000, 20000);
    }
}
