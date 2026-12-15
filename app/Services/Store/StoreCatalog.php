<?php

namespace App\Services\Store;

use App\Models\Store\StoreBuyer;
use App\Models\Store\StoreProductLink;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Lunar\Facades\Pricing;
use Lunar\Models\Collection as LunarCollection;
use Lunar\Models\Product;
use Lunar\Models\ProductVariant;

/**
 * Catálogo público: solo artículos publicados desde Arevantes y vivos en Lunar.
 * El nombre, la descripción, la foto y el precio vienen de Lunar; el stock, de
 * Arevantes (sincronizado en la variante).
 */
class StoreCatalog
{
    public const PER_PAGE = 24;

    /** Consulta base de lo que se ve en el escaparate. */
    public function visible(): Builder
    {
        return StoreProductLink::query()
            ->whereNotNull('published_at')->whereNull('withdrawn_at')
            ->whereHas('lunarProduct', fn ($query) => $query->where('status', 'published'))
            ->whereHas('product', fn ($query) => $query->where('is_active', true));
    }

    /**
     * @param  array{q?: ?string, category?: ?int, in_stock?: bool, sort?: ?string, page?: int}  $filters
     */
    public function search(array $filters, string $customerType): LengthAwarePaginator
    {
        $query = $this->visible()->with(['lunarProduct.media', 'variant.taxClass.taxRateAmounts', 'product']);

        if ($search = trim((string) ($filters['q'] ?? ''))) {
            $like = '%'.mb_strtolower($search).'%';
            $query->whereHas('product', fn ($inner) => $inner->whereRaw('lower(name) like ?', [$like])->orWhereRaw('lower(sku) like ?', [$like]));
        }
        if ($category = $filters['category'] ?? null) {
            $query->whereHas('lunarProduct.collections', fn ($inner) => $inner->whereKey($category));
        }
        if ($filters['in_stock'] ?? false) {
            $query->whereHas('variant', fn ($inner) => $inner->where('stock', '>', 0));
        }

        // El catálogo de la tienda es corto: se ordena en memoria por el precio que ve el cliente.
        $items = $query->orderBy('id')->limit(1000)->get()
            ->map(fn (StoreProductLink $link) => $this->present($link, $customerType))
            ->filter(fn (array $item) => $item['price'] !== null);
        $items = match ($filters['sort'] ?? null) {
            'price_asc' => $items->sortBy('price_excl'),
            'price_desc' => $items->sortByDesc('price_excl'),
            default => $items->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE),
        };

        $page = max(1, (int) ($filters['page'] ?? 1));

        return new LengthAwarePaginator($items->slice(($page - 1) * self::PER_PAGE, self::PER_PAGE)->values(), $items->count(), self::PER_PAGE, $page);
    }

    /** Categorías (colecciones de Lunar) que contienen algo visible. */
    public function categories(): Collection
    {
        $productIds = $this->visible()->pluck('lunar_product_id');

        return LunarCollection::query()
            ->whereHas('products', fn ($query) => $query->whereIn((new Product)->getTable().'.id', $productIds))
            ->get()
            ->map(fn (LunarCollection $collection) => ['id' => $collection->id, 'name' => (string) $collection->translateAttribute('name')])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    public function find(int $lunarProductId): ?StoreProductLink
    {
        return $this->visible()->where('lunar_product_id', $lunarProductId)
            ->with(['lunarProduct.media', 'variant.taxClass.taxRateAmounts', 'product.unit'])->first();
    }

    public function findByVariant(int $variantId): ?StoreProductLink
    {
        return $this->visible()->where('lunar_variant_id', $variantId)
            ->with(['lunarProduct', 'variant.taxClass.taxRateAmounts', 'product'])->first();
    }

    /** Ficha del escaparate. `price` es el que ve el cliente: con IVA (particular) o sin IVA (empresa). */
    public function present(StoreProductLink $link, string $customerType, bool $detail = false): array
    {
        $variant = $link->variant;
        $excl = $this->unitPriceCents($variant);
        $rate = $this->taxRate($variant);
        $incl = $excl === null ? null : (int) round($excl * (100 + $rate) / 100);
        $image = $link->lunarProduct->getThumbnailImage() ?: null;

        $item = [
            'id' => $link->lunar_product_id,
            'variant_id' => $link->lunar_variant_id,
            'name' => (string) ($link->lunarProduct->translateAttribute('name') ?: $link->product->name),
            'sku' => $variant->sku,
            'image' => $image,
            'tax_rate' => $rate,
            'price_excl' => $excl === null ? null : $excl / 100,
            'price_incl' => $incl === null ? null : $incl / 100,
            'price' => $excl === null ? null : ($customerType === 'business' ? $excl : $incl) / 100,
            'stock' => max(0, (int) $variant->stock),
        ];

        if ($detail) {
            $item['description'] = trim(strip_tags((string) $link->lunarProduct->translateAttribute('description')));
            $item['unit'] = $link->product->unit?->name;
            $item['images'] = $link->lunarProduct->images->map(fn ($media) => $media->getUrl())->values()->all();
        }

        return $item;
    }

    /** Precio unitario sin IVA en céntimos, según la política de precios de Lunar. */
    /** Grupos de cliente del comprador (precios y descuentos de empresa); null = grupo por defecto. */
    private function customerGroups(): ?Collection
    {
        $buyer = Auth::guard('store')->user();

        return $buyer instanceof StoreBuyer ? $buyer->customer?->customerGroups : null;
    }

    public function unitPriceCents(ProductVariant $variant): ?int
    {
        $matched = Pricing::for($variant)->customerGroups($this->customerGroups())->qty(1)->get()->matched;

        return $matched ? (int) $matched->price->value : null;
    }

    public function taxRate(ProductVariant $variant): float
    {
        return (float) ($variant->taxClass?->taxRateAmounts->sum('percentage') ?? 0);
    }
}
