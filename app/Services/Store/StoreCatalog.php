<?php

namespace App\Services\Store;

use App\Models\Store\StoreBuyer;
use App\Models\Store\StorePackLink;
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

    /**
     * Lo que Lunar consulta al calcular cada precio y elegir la foto. Se carga de una vez
     * para todos los artículos: si no, son varias consultas por cada formato.
     */
    private const PRESENTED = [
        'lunarProduct.thumbnail',
        'variant.taxClass.taxRateAmounts', 'variant.prices.currency', 'variant.prices.priceable',
        'packLinks.pack',
        'packLinks.variant.taxClass.taxRateAmounts', 'packLinks.variant.prices.currency', 'packLinks.variant.prices.priceable',
    ];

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
        $query = $this->visible()->with([...self::PRESENTED, 'product.brand']);

        if ($search = trim((string) ($filters['q'] ?? ''))) {
            $query->whereHas('product', fn ($inner) => $inner->whereSearch('name', $search)->orWhereSearch('sku', $search)
                ->orWhereHas('brand', fn ($brand) => $brand->whereSearch('name', $search)));
        }
        if ($category = $filters['category'] ?? null) {
            $query->whereHas('lunarProduct.collections', fn ($inner) => $inner->whereKey($category));
        }

        // El catálogo de la tienda es corto: se ordena en memoria por el precio que ve el cliente.
        $items = $query->orderBy('id')->limit(1000)->get()
            ->map(fn (StoreProductLink $link) => $this->present($link, $customerType))
            ->filter(fn (array $item) => $item['price'] !== null)
            // En stock: algún formato con existencias (un pack necesita sus unidades completas).
            ->when($filters['in_stock'] ?? false, fn ($items) => $items->filter(fn (array $item) => collect($item['formats'])->contains(fn (array $format) => $format['stock'] > 0)));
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
            ->with([...self::PRESENTED, 'product.unit', 'product.brand'])->first();
    }

    public function findByVariant(int $variantId): ?StoreProductLink
    {
        return $this->visible()->where('lunar_variant_id', $variantId)
            ->with(['lunarProduct', 'variant.taxClass.taxRateAmounts', 'product'])->first();
    }

    /**
     * Formato vendible a partir de su variante: la unidad suelta o un pack activo
     * de un artículo visible. `units` es lo que consume del stock de Arevantes.
     *
     * @return array{link: StoreProductLink, variant: ProductVariant, units: int, label: ?string}|null
     */
    public function findSellable(int $variantId): ?array
    {
        $resolved = app(StoreFormats::class)->resolve($variantId);
        if (! $resolved) {
            return null;
        }
        $link = $this->visible()->whereKey($resolved['link']->id)->with(['lunarProduct', 'variant.taxClass.taxRateAmounts', 'product'])->first();
        if (! $link) {
            return null;
        }
        if ($resolved['pack'] === null) {
            return $link->product->store_sold_individually ? ['link' => $link, 'variant' => $link->variant, 'units' => 1, 'label' => null] : null;
        }
        $variant = ProductVariant::with('taxClass.taxRateAmounts')->find($variantId);

        return $resolved['pack']->is_active && $variant ? ['link' => $link, 'variant' => $variant, 'units' => $resolved['units'], 'label' => $resolved['label']] : null;
    }

    /** Ficha del escaparate. `price` es el que ve el cliente: con IVA (particular) o sin IVA (empresa). */
    public function present(StoreProductLink $link, string $customerType, bool $detail = false): array
    {
        $formats = $this->formats($link, $customerType);
        $first = $formats[0] ?? null;
        $image = $link->lunarProduct->getThumbnailImage() ?: null;

        // Lo de arriba es el primer formato (la unidad si se vende suelta); `formats` trae todos.
        $item = [
            'id' => $link->lunar_product_id,
            'variant_id' => $first['variant_id'] ?? $link->lunar_variant_id,
            'name' => (string) ($link->lunarProduct->translateAttribute('name') ?: $link->product->name),
            'brand' => $link->product->brand?->name,
            'brand_logo' => $link->product->brand?->logoUrl(),
            'sku' => $first['sku'] ?? $link->variant->sku,
            'image' => $image,
            'tax_rate' => $this->taxRate($link->variant),
            'price_excl' => $first['price_excl'] ?? null,
            'price_incl' => $first['price_incl'] ?? null,
            'price' => $first['price'] ?? null,
            'stock' => $first['stock'] ?? 0,
            'format' => $first['label'] ?? null,
            'formats' => $formats,
        ];

        if ($detail) {
            $item['description'] = trim(strip_tags((string) $link->lunarProduct->translateAttribute('description')));
            $item['unit'] = $link->product->unit?->name;
            $item['images'] = $link->lunarProduct->images->map(fn ($media) => $media->getUrl())->values()->all();
            $product = $link->product;
            $item['dimensions'] = $product->length_cm && $product->width_cm && $product->height_cm
                ? ['length_cm' => (float) $product->length_cm, 'width_cm' => (float) $product->width_cm, 'height_cm' => (float) $product->height_cm]
                : null;
            $item['weight_kg'] = $product->weight_kg === null ? null : (float) $product->weight_kg;
        }

        return $item;
    }

    /**
     * Formatos que puede comprar el cliente: la unidad suelta (si se vende así)
     * y los packs activos, con su precio y los que hay en stock.
     *
     * @return list<array{variant_id: int, label: string, units: int, sku: ?string, price_excl: ?float, price_incl: ?float, price: ?float, stock: int}>
     */
    private function formats(StoreProductLink $link, string $customerType): array
    {
        $row = function (ProductVariant $variant, string $label, int $units) use ($customerType): array {
            $excl = $this->unitPriceCents($variant);
            $incl = $excl === null ? null : (int) round($excl * (100 + $this->taxRate($variant)) / 100);

            return [
                'variant_id' => $variant->id,
                'label' => $label,
                'units' => $units,
                'sku' => $variant->sku,
                'price_excl' => $excl === null ? null : $excl / 100,
                'price_incl' => $incl === null ? null : $incl / 100,
                'price' => $excl === null ? null : ($customerType === 'business' ? $excl : $incl) / 100,
                'stock' => max(0, (int) $variant->stock),
            ];
        };
        $formats = [];
        if ($link->product->store_sold_individually ?? true) {
            $formats[] = $row($link->variant, 'Unidad', 1);
        }
        $packs = $link->packLinks->filter(fn (StorePackLink $packLink) => $packLink->pack?->is_active)
            ->sortBy(fn (StorePackLink $packLink) => [$packLink->pack->position, $packLink->pack->units]);
        foreach ($packs as $packLink) {
            if ($packLink->variant) {
                $formats[] = $row($packLink->variant, $packLink->pack->label(), $packLink->pack->units);
            }
        }

        return array_values(array_filter($formats, fn (array $format) => $format['price'] !== null));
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
