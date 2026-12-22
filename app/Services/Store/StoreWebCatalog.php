<?php

namespace App\Services\Store;

use App\Models\Store\StoreProductLink;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Lunar\FieldTypes\Text;
use Lunar\FieldTypes\TranslatedText;
use Lunar\Models\Collection;
use Lunar\Models\CollectionGroup;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

/**
 * Catálogo web del día a día desde Arevantes: textos e imágenes de la ficha web,
 * lista de artículos de la tienda y colecciones (las categorías del escaparate).
 */
class StoreWebCatalog
{
    public function __construct(private StoreProductPricing $pricing, private StoreProductImage $images) {}

    /** @return array{name: string, description: string, images: list<array{id: int, url: string, primary: bool}>} */
    public function content(StoreProductLink $link): array
    {
        $product = $link->lunarProduct()->with('images')->firstOrFail();

        return [
            'name' => (string) $product->translateAttribute('name'),
            'description' => trim(strip_tags((string) $product->translateAttribute('description'))),
            'images' => $product->images->sortBy('order_column')->map(fn (Media $media) => [
                'id' => $media->id,
                'url' => $media->getUrl('small'),
                'primary' => (bool) $media->getCustomProperty('primary'),
            ])->values()->all(),
        ];
    }

    public function updateContent(StoreProductLink $link, string $name, ?string $description): void
    {
        $product = $link->lunarProduct()->firstOrFail();
        $data = $product->attribute_data ?? collect();
        $data['name'] = new TranslatedText(collect(['es' => new Text($name)]));
        if (filled($description)) {
            // Lunar guarda la descripción como HTML: se escapa y se respetan los saltos de línea.
            $data['description'] = new TranslatedText(collect(['es' => new Text(nl2br(e($description), false))]));
        } else {
            unset($data['description']);
        }
        $product->attribute_data = $data;
        $product->save();
    }

    public function addImage(StoreProductLink $link, UploadedFile $file): void
    {
        try {
            $contents = $this->images->encode($file->getContent());
        } catch (StoreImageTooLarge) {
            throw ValidationException::withMessages(['image' => __('This photo is too large. Reload the page and try again.')]);
        } catch (Throwable) {
            throw ValidationException::withMessages(['image' => __('This image could not be processed. Use a JPG, PNG or WebP.')]);
        }
        $product = $link->lunarProduct()->firstOrFail();
        $first = ! $product->images()->exists();
        $product->addMediaFromString($contents)
            ->usingFileName(Str::random(24).'.webp')
            ->withCustomProperties(['primary' => $first, StoreProductImage::PROPERTY => StoreProductImage::FORMAT])
            ->toMediaCollection(config('lunar.media.collection'));
    }

    public function makePrimary(StoreProductLink $link, int $mediaId): void
    {
        $product = $link->lunarProduct()->firstOrFail();
        $image = $product->images()->whereKey($mediaId)->firstOrFail();
        DB::transaction(function () use ($product, $image) {
            foreach ($product->images()->get() as $media) {
                $media->setCustomProperty('primary', $media->is($image))->save();
            }
        });
    }

    public function removeImage(StoreProductLink $link, int $mediaId): void
    {
        $product = $link->lunarProduct()->firstOrFail();
        $image = $product->images()->whereKey($mediaId)->firstOrFail();
        $wasPrimary = (bool) $image->getCustomProperty('primary');
        $image->delete();
        if ($wasPrimary && $next = $product->images()->orderBy('order_column')->first()) {
            $next->setCustomProperty('primary', true)->save();
        }
    }

    /** Artículos enlazados con la tienda, publicados o retirados. */
    public function products(string $filter, string $search): array
    {
        return StoreProductLink::query()
            ->with(['product:id,name,sku', 'lunarProduct.thumbnail', 'variant'])
            ->when($filter === 'published', fn ($query) => $query->whereNotNull('published_at')->whereNull('withdrawn_at'))
            ->when($filter === 'withdrawn', fn ($query) => $query->whereNotNull('withdrawn_at'))
            ->when($search !== '', fn ($query) => $query->whereHas('product', fn ($inner) => $inner
                ->whereSearch('name', $search)->orWhereSearch('sku', $search)))
            ->get()
            ->map(function (StoreProductLink $link) {
                $prices = $this->pricing->for($link);

                return [
                    'product_id' => $link->product_id,
                    'name' => (string) ($link->lunarProduct?->translateAttribute('name') ?: $link->product?->name),
                    'sku' => $link->product?->sku,
                    'image' => $link->lunarProduct?->thumbnail?->getUrl('small'),
                    'published' => $link->isPublished(),
                    'stock' => $link->synced_stock,
                    'price' => $prices['base'],
                    'business_price' => $prices['business'],
                    'collections' => count($prices['collections']),
                ];
            })
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
    }

    public function collections(): array
    {
        return Collection::with('group')->withCount('products')->get()
            ->map(fn (Collection $collection) => [
                'id' => $collection->id,
                'name' => (string) $collection->translateAttribute('name'),
                'group' => $collection->group?->name,
                'products' => $collection->products_count,
                'children' => $collection->children()->count(),
            ])
            ->sortBy(fn (array $row) => ($row['group'] ?? '').' '.$row['name'], SORT_NATURAL | SORT_FLAG_CASE)
            ->values()->all();
    }

    public function createCollection(string $name): Collection
    {
        $group = CollectionGroup::orderBy('id')->first() ?? CollectionGroup::create(['name' => 'Tienda', 'handle' => 'tienda']);

        return Collection::create([
            'collection_group_id' => $group->id,
            'type' => 'static',
            'attribute_data' => collect(['name' => new TranslatedText(collect(['es' => new Text($name)]))]),
        ]);
    }

    public function renameCollection(Collection $collection, string $name): void
    {
        $data = $collection->attribute_data ?? collect();
        $data['name'] = new TranslatedText(collect(['es' => new Text($name)]));
        $collection->attribute_data = $data;
        $collection->save();
    }

    /** Solo se borran colecciones vacías: así ningún artículo ni promoción pierde su categoría sin verlo. */
    public function deleteCollection(Collection $collection): void
    {
        if ($collection->products()->exists() || $collection->children()->exists() || $collection->discounts()->exists()) {
            throw ValidationException::withMessages(['collection' => __('Only empty collections can be deleted. Remove its products first.')]);
        }
        $collection->delete();
    }
}
