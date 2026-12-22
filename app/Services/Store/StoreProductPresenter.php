<?php

namespace App\Services\Store;

use App\Models\Product;
use App\Models\Store\StoreProductLink;
use Illuminate\Support\Facades\Gate;
use Lunar\Models\Price;
use Lunar\Models\ProductVariant;

/** Estado de un artículo en la tienda, para la ficha de Arevantes. */
class StoreProductPresenter
{
    public function __construct(private StoreCatalogPublisher $publisher, private StoreStockSync $stock, private StoreProductPricing $pricing, private StoreWebCatalog $catalog, private StoreMargins $margins) {}

    public function for(Product $product): array
    {
        $link = StoreProductLink::where('product_id', $product->id)->first();
        $price = $link ? $this->basePrice($link) : null;
        $web = $link ? $this->pricing->for($link) : null;
        $cost = $product->cost_price === null ? null : (float) $product->cost_price;

        return [
            'status' => match (true) {
                ! $link => 'not_published',
                $link->isPublished() => 'published',
                default => 'withdrawn',
            },
            'blockers' => $this->publisher->blockers($product),
            'web_stock' => $link?->synced_stock,
            'stock_synced_at' => $link?->stock_synced_at?->toIso8601String(),
            'web_price' => $price,
            'below_cost' => $price !== null && $cost !== null && $price < $cost,
            'published_at' => $link?->published_at?->toIso8601String(),
            'withdrawn_at' => $link?->withdrawn_at?->toIso8601String(),
            'business_price' => $web['business'] ?? null,
            'collections' => $web['collections'] ?? [],
            'available_collections' => $link ? $this->pricing->collections() : [],
            'panel_url' => $link ? StorePanelAccess::link('products/'.$link->lunar_product_id.'/edit') : null,
            'content' => $link ? $this->catalog->content($link) : null,
            'formats' => StoreFormats::present($product, Gate::allows('view-finance')),
            'pricing' => $link ? $this->rules($link->setRelation('product', $product), $cost) : null,
        ];
    }

    /** Cómo se calcula cada precio. El coste y los porcentajes solo los ve quien ve finanzas. */
    private function rules(StoreProductLink $link, ?float $cost): array
    {
        $visible = Gate::allows('view-finance');

        return [
            'margins_visible' => $visible,
            'cost' => $visible && $cost > 0 ? $cost : null,
            ...collect(StoreMargins::GROUPS)->mapWithKeys(fn (string $group) => [$group => [
                'mode' => $link->{$group.'_mode'},
                'margin' => $visible && $link->{'margin_'.$group} !== null ? (float) $link->{'margin_'.$group} : null,
                'inherited' => $visible ? $this->margins->inherited($link->product, $group) : null,
            ]])->all(),
        ];
    }

    /** PVP web sin IVA (precio base de la variante, unidad mínima 1, sin grupo de cliente). */
    public function basePrice(StoreProductLink $link): ?float
    {
        $price = Price::query()
            ->where('priceable_type', (new ProductVariant)->getMorphClass())
            ->where('priceable_id', $link->lunar_variant_id)
            ->whereNull('customer_group_id')
            ->where('min_quantity', 1)
            ->first();

        return $price ? $price->getRawOriginal('price') / 100 : null;
    }
}
