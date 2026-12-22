<?php

namespace App\Services\Store;

use App\Models\Store\StoreProductLink;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lunar\Models\Collection;
use Lunar\Models\CustomerGroup;
use Lunar\Models\Price;
use Lunar\Models\ProductVariant;

/**
 * Precios web y colecciones de un artículo publicado, desde la ficha de Arevantes.
 * Importes en euros sin IVA; Lunar los guarda en céntimos por grupo de cliente.
 */
class StoreProductPricing
{
    public function __construct(private StoreSetup $setup, private StoreMargins $margins) {}

    /** @return array{base: ?float, business: ?float, collections: list<int>} */
    public function for(StoreProductLink $link): array
    {
        $business = $this->businessGroup();

        return [
            'base' => $this->price($link, null)?->getRawOriginal('price') / 100 ?: null,
            'business' => $business ? ($this->price($link, $business->id)?->getRawOriginal('price') / 100 ?: null) : null,
            'collections' => $link->lunarProduct()->first()?->collections()->pluck((new Collection)->getTable().'.id')->map(fn ($id) => (int) $id)->all() ?? [],
        ];
    }

    /** @return list<array{id: int, name: string, group: ?string}> */
    public function collections(): array
    {
        return Collection::with('group')->get()
            ->map(fn (Collection $collection) => [
                'id' => $collection->id,
                'name' => (string) ($collection->translateAttribute('name') ?: '#'.$collection->id),
                'group' => $collection->group?->name,
            ])
            ->sortBy(fn (array $collection) => ($collection['group'] ?? '').' '.$collection['name'])
            ->values()->all();
    }

    /**
     * Cada precio va a mano o con margen sobre el coste, según `rules`.
     *
     * @param  list<int>  $collections
     * @param  array{retail_mode?: string, business_mode?: string, margin_retail?: ?float, margin_business?: ?float}  $rules  Lo que no viene se conserva
     */
    public function update(StoreProductLink $link, ?float $base, ?float $business, array $collections, array $rules = []): void
    {
        DB::transaction(function () use ($link, $base, $business, $collections, $rules) {
            $link->forceFill(['retail_mode' => 'manual', 'business_mode' => 'manual', ...$rules])->save();
            foreach (StoreMargins::GROUPS as $group) {
                if ($link->{$group.'_mode'} === 'margin') {
                    $this->ensureCalculable($link, $group);
                }
            }
            if ($link->retail_mode === 'manual') {
                $this->setPrice($link, null, (float) $base);
            }
            $group = $this->businessGroup();
            if ($group && $link->business_mode === 'manual') {
                $business === null ? $this->price($link, $group->id)?->delete() : $this->setPrice($link, $group->id, $business);
            }
            $this->applyMargins($link);
            $link->lunarProduct()->firstOrFail()->collections()->sync(
                Collection::whereIn('id', $collections)->pluck('id')->mapWithKeys(fn ($id) => [$id => ['position' => 1]])->all()
            );
            // Los packs sin precio propio siguen al precio de la unidad.
            app(StoreFormats::class)->reprice($link);
        });
    }

    /**
     * Recalcula los precios con margen de la unidad. Sin coste o sin margen se conserva
     * el precio anterior; sin margen de empresa, la empresa paga el de particular.
     */
    public function applyMargins(StoreProductLink $link): void
    {
        $link->loadMissing('product.brand');
        if ($link->retail_mode === 'margin') {
            $cents = $this->marginCents($link, 'retail');
            if ($cents !== null) {
                $this->setPrice($link, null, $cents / 100);
            }
        }
        $group = $link->business_mode === 'margin' ? $this->businessGroup() : null;
        if ($group) {
            $cents = $this->marginCents($link, 'business');
            if ($cents !== null) {
                $this->setPrice($link, $group->id, $cents / 100);
            } elseif ($this->margins->effective($link, 'business') === null) {
                $this->price($link, $group->id)?->delete();
            }
        }
    }

    /** Tras un cambio de coste que no pasa por los eventos del artículo (compuestos). */
    public function recalculateProduct(int $productId): void
    {
        $link = StoreProductLink::with('product.brand')->where('product_id', $productId)->first();
        if ($link) {
            $this->applyMargins($link);
            app(StoreFormats::class)->reprice($link);
        }
    }

    /** Tras cambiar un margen general o de marca: todos los artículos afectados y sus packs. */
    public function recalculateAll(?int $brandId = null): void
    {
        $links = StoreProductLink::query()->with('product.brand')
            ->when($brandId, fn ($query) => $query->whereHas('product', fn ($inner) => $inner->where('brand_id', $brandId)))->get();
        foreach ($links as $link) {
            $this->applyMargins($link);
            app(StoreFormats::class)->reprice($link);
        }
    }

    /**
     * Pone el artículo a seguir los márgenes, si se puede calcular. El precio de empresa
     * puesto a mano solo se sustituye si hay un margen de empresa.
     */
    public function followMargins(StoreProductLink $link): bool
    {
        if ($this->marginCents($link, 'retail') === null) {
            return false;
        }
        DB::transaction(function () use ($link) {
            $follows = $this->margins->effective($link, 'business') !== null || $this->for($link)['business'] === null;
            $link->forceFill(['retail_mode' => 'margin', ...($follows ? ['business_mode' => 'margin'] : [])])->save();
            $this->applyMargins($link);
            app(StoreFormats::class)->reprice($link);
        });

        return true;
    }

    /** Coste, márgenes y precios de cada artículo de la tienda, para la pantalla de márgenes. */
    public function overview(): array
    {
        return StoreProductLink::with(['product.brand', 'lunarProduct'])->get()->map(function (StoreProductLink $link) {
            $prices = $this->for($link);
            $cost = (float) $link->product->cost_price;
            $row = fn (string $group, ?float $price) => [
                'mode' => $link->{$group.'_mode'},
                ...($this->margins->effective($link, $group) ?? ['margin' => null, 'source' => null]),
                'price' => $price,
            ];

            return [
                'product_id' => $link->product_id,
                'name' => (string) ($link->lunarProduct?->translateAttribute('name') ?: $link->product->name),
                'sku' => $link->product->sku,
                'brand' => $link->product->brand?->name,
                'published' => $link->isPublished(),
                'cost' => $cost > 0 ? $cost : null,
                'retail' => $row('retail', $prices['base']),
                'business' => $row('business', $prices['business']),
            ];
        })->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
    }

    private function marginCents(StoreProductLink $link, string $group): ?int
    {
        return StoreMargins::cents($link->product->cost_price, $this->margins->effective($link, $group)['margin'] ?? null);
    }

    private function ensureCalculable(StoreProductLink $link, string $group): void
    {
        if ((float) $link->product->cost_price <= 0) {
            throw ValidationException::withMessages([$group.'_mode' => __('The product has no purchase price, so its margin cannot be applied.')]);
        }
        if ($this->margins->effective($link, $group) === null) {
            throw ValidationException::withMessages(['margin_'.$group => __('Enter a margin: neither the brand nor the store has one.')]);
        }
    }

    private function businessGroup(): ?CustomerGroup
    {
        return CustomerGroup::where('handle', 'business')->first();
    }

    private function price(StoreProductLink $link, ?int $group): ?Price
    {
        return Price::query()
            ->where('priceable_type', (new ProductVariant)->getMorphClass())
            ->where('priceable_id', $link->lunar_variant_id)
            ->where('customer_group_id', $group)
            ->where('min_quantity', 1)
            ->first();
    }

    private function setPrice(StoreProductLink $link, ?int $group, float $euros): void
    {
        $cents = (int) round($euros * 100);
        $price = $this->price($link, $group);
        if ($price) {
            $price->forceFill(['price' => $cents])->save();

            return;
        }
        Price::create([
            'price' => $cents,
            'currency_id' => $this->setup->currency()->id,
            'customer_group_id' => $group,
            'priceable_type' => (new ProductVariant)->getMorphClass(),
            'priceable_id' => $link->lunar_variant_id,
            'min_quantity' => 1,
        ]);
    }
}
