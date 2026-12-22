<?php

namespace App\Services\Store;

use App\Models\Product;
use App\Models\ProductPack;
use App\Models\Store\StorePackLink;
use App\Models\Store\StoreProductLink;
use App\Models\TaxRate;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lunar\Models\CustomerGroup;
use Lunar\Models\Price;
use Lunar\Models\ProductOption;
use Lunar\Models\ProductOptionValue;
use Lunar\Models\ProductVariant;

/**
 * Formatos de venta de un artículo en la tienda: la unidad suelta (la variante
 * del artículo) y sus packs (una variante de Lunar por pack). El stock se cuenta
 * siempre en unidades en Arevantes; cada pack muestra los packs completos que
 * caben en ese stock, y el pedido de venta recibe unidades.
 */
class StoreFormats
{
    private const OPTION_HANDLE = 'formato';

    /** Unidades provisionales, fuera del máximo del formulario, mientras se reordenan los packs. */
    private const PARKED_UNITS = 1_000_000_000;

    public function __construct(private StoreSetup $setup) {}

    /**
     * Guarda si se vende suelto y la lista completa de packs, y la refleja en la tienda.
     *
     * @param  list<array{id?: ?int, type: string, units: int, length_cm?: mixed, width_cm?: mixed, height_cm?: mixed, weight_kg?: mixed, web_price?: mixed, business_price?: mixed, margin_retail?: mixed, margin_business?: mixed, is_active?: bool}>  $packs
     */
    public function save(Product $product, bool $soldIndividually, array $packs): void
    {
        $active = collect($packs)->filter(fn (array $pack) => $pack['is_active'] ?? true);
        if (! $soldIndividually && $active->isEmpty()) {
            throw ValidationException::withMessages(['packs' => __('If the product is not sold individually, it needs at least one active pack.')]);
        }

        DB::transaction(function () use ($product, $soldIndividually, $packs) {
            $product->forceFill(['store_sold_individually' => $soldIndividually])->save();
            $packs = array_values($packs);
            $matched = $this->matchPacks($product, $packs);
            // Primero se quitan los que sobran y se apartan los que cambian de tamaño: tipo y
            // unidades son únicos por artículo y el nuevo valor puede estar aún ocupado.
            foreach ($product->packs()->whereNotIn('id', collect($matched)->filter()->pluck('id'))->get() as $removed) {
                $this->retire($removed);
                $removed->delete();
            }
            foreach ($matched as $position => $pack) {
                if ($pack && ($pack->type !== $packs[$position]['type'] || $pack->units !== (int) $packs[$position]['units'])) {
                    $pack->forceFill(['units' => self::PARKED_UNITS + $pack->id])->save();
                }
            }
            foreach ($packs as $position => $data) {
                $pack = $matched[$position] ?? new ProductPack(['product_id' => $product->id]);
                $pack->fill([
                    'type' => $data['type'],
                    'units' => (int) $data['units'],
                    'length_cm' => $data['length_cm'] ?? null,
                    'width_cm' => $data['width_cm'] ?? null,
                    'height_cm' => $data['height_cm'] ?? null,
                    'weight_kg' => $data['weight_kg'] ?? null,
                    'web_price' => filled($data['web_price'] ?? null) ? $data['web_price'] : null,
                    'business_price' => filled($data['business_price'] ?? null) ? $data['business_price'] : null,
                    // Quien no ve costes no envía márgenes: se conservan los que hubiera.
                    'margin_retail' => array_key_exists('margin_retail', $data) ? $data['margin_retail'] : $pack->margin_retail,
                    'margin_business' => array_key_exists('margin_business', $data) ? $data['margin_business'] : $pack->margin_business,
                    'is_active' => (bool) ($data['is_active'] ?? true),
                    'position' => $position + 1,
                ])->save();
            }
        });

        $link = StoreProductLink::where('product_id', $product->id)->first();
        if ($link) {
            $this->sync($link);
            app(StoreStockSync::class)->sync($link);
        }
    }

    /**
     * Pack guardado que corresponde a cada fila: por su id o, si llega como nuevo (doble
     * envío, o quitado y vuelto a añadir), el que ya tiene ese tipo y esas unidades.
     *
     * @return list<?ProductPack>
     */
    private function matchPacks(Product $product, array $packs): array
    {
        $saved = $product->packs()->lockForUpdate()->get()->keyBy('id');
        $matched = array_map(fn (array $data) => filled($data['id'] ?? null) ? $product->packs()->whereKey($data['id'])->firstOrFail() : null, $packs);
        $free = $saved->except(collect($matched)->filter()->pluck('id')->all());

        return array_map(fn (?ProductPack $pack, array $data) => $pack
            ?? $free->first(fn (ProductPack $candidate) => $candidate->type === $data['type'] && $candidate->units === (int) $data['units']), $matched, $packs);
    }

    /** Crea o actualiza en Lunar las variantes de los packs del artículo enlazado, y sus precios. */
    public function sync(StoreProductLink $link): void
    {
        $product = $link->product()->with('packs')->firstOrFail();
        $taxRate = TaxRate::find($product->tax_rate_id);
        $taxClass = $taxRate ? $this->setup->taxClassFor($taxRate) : null;
        $unitVariant = $link->variant()->withTrashed()->first();

        foreach ($product->packs as $pack) {
            $packLink = StorePackLink::where('product_pack_id', $pack->id)->first();
            $variant = $packLink ? ProductVariant::withTrashed()->find($packLink->lunar_variant_id) : null;
            $attributes = array_filter([
                'sku' => $product->sku ? $product->sku.'-'.strtoupper(substr($pack->type, 0, 1)).$pack->units : null,
                'tax_class_id' => $taxClass?->id,
                'unit_quantity' => 1,
                'shippable' => true,
                'backorder' => 0,
                'purchasable' => 'in_stock',
            ], fn ($value) => $value !== null);

            if (! $variant) {
                $variant = StoreStockSync::write(fn () => ProductVariant::create(['product_id' => $link->lunar_product_id, 'stock' => 0, ...$attributes]));
                StorePackLink::create(['product_pack_id' => $pack->id, 'store_product_link_id' => $link->id, 'lunar_variant_id' => $variant->id]);
            } else {
                StoreStockSync::write(function () use ($variant, $attributes) {
                    $variant->forceFill($attributes);
                    $variant->deleted_at = null;
                    $variant->save();
                });
            }
            $variant->values()->sync([$this->optionValue($pack->label())->id]);
            $this->priceVariant($variant, $pack, $unitVariant);
        }

        if ($unitVariant) {
            $unitVariant->values()->sync($product->packs->isEmpty() ? [] : [$this->optionValue('Unidad')->id]);
        }
        $lunarProduct = $link->lunarProduct()->first();
        if ($lunarProduct) {
            $lunarProduct->productOptions()->syncWithoutDetaching($product->packs->isEmpty() ? [] : [$this->option()->id => ['position' => 1]]);
        }
    }

    /** Unidades de stock que consume una unidad de esta variante: 1 la suelta, N un pack. */
    public function resolve(int $variantId): ?array
    {
        $link = StoreProductLink::where('lunar_variant_id', $variantId)->first();
        if ($link) {
            return ['link' => $link, 'pack' => null, 'units' => 1, 'label' => null];
        }
        $packLink = StorePackLink::with(['pack', 'productLink'])->where('lunar_variant_id', $variantId)->first();
        if (! $packLink || ! $packLink->pack || ! $packLink->productLink) {
            return null;
        }

        return ['link' => $packLink->productLink, 'pack' => $packLink->pack, 'units' => $packLink->pack->units, 'label' => $packLink->pack->label()];
    }

    /** Stock de cada variante de pack: packs completos que caben en las unidades disponibles. */
    public function syncStock(StoreProductLink $link, int $units): void
    {
        foreach (StorePackLink::with('pack')->where('store_product_link_id', $link->id)->get() as $packLink) {
            $variant = ProductVariant::find($packLink->lunar_variant_id);
            $stock = $packLink->pack?->is_active ? intdiv($units, max(1, $packLink->pack->units)) : 0;
            if ($variant && $variant->stock !== $stock) {
                StoreStockSync::write(fn () => $variant->forceFill(['stock' => $stock, 'backorder' => 0, 'purchasable' => 'in_stock'])->save());
            }
        }
    }

    /** Recalcula los precios de los packs sin precio propio cuando cambian los de la unidad. */
    public function reprice(StoreProductLink $link): void
    {
        $unitVariant = $link->variant()->withTrashed()->first();
        foreach (StorePackLink::with('pack')->where('store_product_link_id', $link->id)->get() as $packLink) {
            $variant = ProductVariant::withTrashed()->find($packLink->lunar_variant_id);
            if ($variant && $packLink->pack) {
                $this->priceVariant($variant, $packLink->pack, $unitVariant);
            }
        }
    }

    /** Un pack quitado deja de venderse; la variante queda borrada (suave) para los pedidos antiguos. */
    private function retire(ProductPack $pack): void
    {
        $packLink = StorePackLink::where('product_pack_id', $pack->id)->first();
        if (! $packLink) {
            return;
        }
        $variant = ProductVariant::find($packLink->lunar_variant_id);
        if ($variant) {
            StoreStockSync::write(fn () => $variant->forceFill(['stock' => 0])->save());
            $variant->delete();
        }
    }

    /**
     * Para cada cliente manda, por este orden: el precio del pack puesto a mano, su margen
     * propio sobre el coste y, si no tiene, unidades × precio de la unidad. Sin nada propio
     * de empresa, un pack con precio de particular a mano vale lo mismo para todos.
     */
    private function priceVariant(ProductVariant $variant, ProductPack $pack, ?ProductVariant $unitVariant): void
    {
        $morph = $variant->getMorphClass();
        $unitPrices = $unitVariant
            ? Price::where('priceable_type', $morph)->where('priceable_id', $unitVariant->id)->where('min_quantity', 1)->get()
            : collect();
        $targets = $pack->web_price === null
            ? $unitPrices->mapWithKeys(fn (Price $price) => [$price->customer_group_id ?? '' => $price->getRawOriginal('price') * $pack->units])->all()
            : [];
        $retail = $this->ownCents($pack, $pack->web_price, $pack->margin_retail);
        if ($retail !== null) {
            $targets[''] = $retail;
            // Un pack rebajado para particulares no puede salirle más caro a la empresa.
            $targets = array_filter($targets, fn (int $cents, int|string $group) => $group === '' || $cents < $retail, ARRAY_FILTER_USE_BOTH);
        }
        $business = $this->ownCents($pack, $pack->business_price, $pack->margin_business);
        $businessGroup = $business === null ? null : CustomerGroup::where('handle', 'business')->value('id');
        if ($businessGroup) {
            $targets[$businessGroup] = $business;
        }

        $existing = Price::where('priceable_type', $morph)->where('priceable_id', $variant->id)->where('min_quantity', 1)->get();
        foreach ($existing as $price) {
            if (! array_key_exists($price->customer_group_id ?? '', $targets)) {
                $price->delete();
            }
        }
        foreach ($targets as $group => $cents) {
            $group = $group === '' ? null : $group;
            $price = $existing->first(fn (Price $price) => $price->customer_group_id == $group);
            if ($price) {
                $price->forceFill(['price' => $cents])->save();
            } else {
                Price::create(['price' => $cents, 'currency_id' => $this->setup->currency()->id, 'customer_group_id' => $group, 'priceable_type' => $morph, 'priceable_id' => $variant->id, 'min_quantity' => 1]);
            }
        }
    }

    private function ownCents(ProductPack $pack, mixed $price, mixed $margin): ?int
    {
        return $price !== null ? (int) round((float) $price * 100) : StoreMargins::cents($pack->product->cost_price, $margin, $pack->units);
    }

    private function option(): ProductOption
    {
        return ProductOption::where('handle', self::OPTION_HANDLE)->first() ?? ProductOption::create([
            'handle' => self::OPTION_HANDLE,
            'name' => ['es' => 'Formato'],
            'label' => ['es' => 'Formato'],
            'shared' => true,
        ]);
    }

    private function optionValue(string $label): ProductOptionValue
    {
        $option = $this->option();
        foreach ($option->values()->get() as $value) {
            if (($value->name['es'] ?? null) === $label) {
                return $value;
            }
        }

        return $option->values()->create(['name' => ['es' => $label], 'position' => $option->values()->count() + 1]);
    }

    /** Para la ficha de Arevantes. */
    public static function present(Product $product, bool $withMargins = false): array
    {
        return [
            'sold_individually' => (bool) ($product->store_sold_individually ?? true),
            'types' => ProductPack::TYPES,
            'packs' => $product->packs()->get()->map(fn (ProductPack $pack) => [
                'id' => $pack->id,
                'type' => $pack->type,
                'units' => $pack->units,
                'length_cm' => $pack->length_cm === null ? null : (float) $pack->length_cm,
                'width_cm' => $pack->width_cm === null ? null : (float) $pack->width_cm,
                'height_cm' => $pack->height_cm === null ? null : (float) $pack->height_cm,
                'weight_kg' => $pack->weight_kg === null ? null : (float) $pack->weight_kg,
                'web_price' => $pack->web_price === null ? null : (float) $pack->web_price,
                'business_price' => $pack->business_price === null ? null : (float) $pack->business_price,
                'margin_retail' => $withMargins && $pack->margin_retail !== null ? (float) $pack->margin_retail : null,
                'margin_business' => $withMargins && $pack->margin_business !== null ? (float) $pack->margin_business : null,
                'has_own_margin' => $pack->margin_retail !== null || $pack->margin_business !== null,
                'is_active' => $pack->is_active,
                'label' => $pack->label(),
                'volume_m3' => $pack->volume(),
            ])->values()->all(),
        ];
    }
}
