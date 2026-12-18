<?php

namespace App\Services\Store;

use App\Models\Store\StorePackLink;
use App\Models\Store\StoreProductLink;
use Lunar\Models\ProductVariant;

/**
 * Observador de las variantes de Lunar. Arevantes es la fuente de verdad de la
 * referencia, el IVA y el stock: los cambios hechos desde el panel o desde
 * código ajeno se descartan. Una variante sin artículo de Arevantes enlazado
 * no se puede vender (stock 0 y solo con stock), porque no tendría factura,
 * asiento ni salida de almacén.
 */
class StoreVariantGuard
{
    private const OWNED_BY_AREVANTES = ['sku', 'tax_class_id', 'stock', 'backorder', 'purchasable'];

    public function saving(ProductVariant $variant): void
    {
        if (StoreStockSync::isWriting()) {
            return;
        }

        $linked = $variant->exists && (StoreProductLink::where('lunar_variant_id', $variant->getKey())->exists()
            || StorePackLink::where('lunar_variant_id', $variant->getKey())->exists());
        if (! $linked) {
            $variant->forceFill(['stock' => 0, 'backorder' => 0, 'purchasable' => 'in_stock']);

            return;
        }

        foreach (self::OWNED_BY_AREVANTES as $attribute) {
            if ($variant->isDirty($attribute)) {
                $variant->setAttribute($attribute, $variant->getOriginal($attribute));
            }
        }
    }
}
