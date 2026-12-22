<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Store\StoreProductLink;
use App\Services\Store\StoreWebCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Lunar\Models\Collection;

/** Catálogo de la tienda en Arevantes: artículos, colecciones y ficha web. */
class StoreWebCatalogController extends Controller
{
    private const FILTERS = ['published', 'withdrawn', 'all'];

    public function products(Request $request, StoreWebCatalog $catalog): Response
    {
        $data = $request->validate(['filter' => ['nullable', Rule::in(self::FILTERS)], 'search' => ['nullable', 'string', 'max:100']]);
        $filter = $data['filter'] ?? 'published';
        $search = trim((string) ($data['search'] ?? ''));

        return Inertia::render('store-products/index', [
            'products' => $catalog->products($filter, $search),
            'counts' => [
                'published' => StoreProductLink::whereNotNull('published_at')->whereNull('withdrawn_at')->count(),
                'withdrawn' => StoreProductLink::whereNotNull('withdrawn_at')->count(),
                'all' => StoreProductLink::count(),
            ],
            'filter' => $filter,
            'search' => $search,
        ]);
    }

    public function collections(StoreWebCatalog $catalog): Response
    {
        return Inertia::render('store-collections/index', ['collections' => $catalog->collections()]);
    }

    public function storeCollection(Request $request, StoreWebCatalog $catalog): RedirectResponse
    {
        $catalog->createCollection($request->validate(['name' => ['required', 'string', 'max:120']])['name']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Collection created.')]);

        return back();
    }

    public function updateCollection(Request $request, int $collection, StoreWebCatalog $catalog): RedirectResponse
    {
        $catalog->renameCollection(Collection::findOrFail($collection), $request->validate(['name' => ['required', 'string', 'max:120']])['name']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Collection renamed.')]);

        return back();
    }

    public function destroyCollection(int $collection, StoreWebCatalog $catalog): RedirectResponse
    {
        $catalog->deleteCollection(Collection::findOrFail($collection));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Collection deleted.')]);

        return back();
    }

    public function updateContent(Request $request, Product $product, StoreWebCatalog $catalog): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:255'], 'description' => ['nullable', 'string', 'max:5000']]);
        $catalog->updateContent($this->link($product), $data['name'], $data['description'] ?? null);

        return back()->with('toast', ['type' => 'success', 'message' => __('Web texts saved.')]);
    }

    public function storeImage(Request $request, Product $product, StoreWebCatalog $catalog): RedirectResponse
    {
        $data = $request->validate(['image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:15360']]);
        $catalog->addImage($this->link($product), $data['image']);

        return back()->with('toast', ['type' => 'success', 'message' => __('Image added.')]);
    }

    public function primaryImage(Product $product, int $media, StoreWebCatalog $catalog): RedirectResponse
    {
        $catalog->makePrimary($this->link($product), $media);

        return back();
    }

    public function destroyImage(Product $product, int $media, StoreWebCatalog $catalog): RedirectResponse
    {
        $catalog->removeImage($this->link($product), $media);

        return back()->with('toast', ['type' => 'success', 'message' => __('Image removed.')]);
    }

    private function link(Product $product): StoreProductLink
    {
        return StoreProductLink::where('product_id', $product->id)->firstOrFail();
    }
}
