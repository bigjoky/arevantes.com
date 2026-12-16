<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Store\StoreProductLink;
use App\Services\Store\StoreCatalogPublisher;
use App\Services\Store\StoreProductPricing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class StoreProductPublicationController extends Controller
{
    public function store(Request $request, Product $product, StoreCatalogPublisher $publisher): RedirectResponse
    {
        $publisher->publish($product, $request->user());

        return back()->with('toast', ['type' => 'success', 'message' => __('Product published in the online store.')]);
    }

    public function destroy(Request $request, Product $product, StoreCatalogPublisher $publisher): RedirectResponse
    {
        $publisher->withdraw($product, $request->user());

        return back()->with('toast', ['type' => 'success', 'message' => __('Product withdrawn from the online store.')]);
    }

    /** Precio web, precio de empresa y colecciones, en euros sin IVA. */
    public function prices(Request $request, Product $product, StoreProductPricing $pricing): RedirectResponse
    {
        $link = StoreProductLink::where('product_id', $product->id)->firstOrFail();
        $data = $request->validate([
            'base' => ['required', 'numeric', 'gt:0', 'decimal:0,2', 'max:1000000'],
            'business' => ['nullable', 'numeric', 'gt:0', 'decimal:0,2', 'max:1000000'],
            'collections' => ['array'],
            'collections.*' => ['integer'],
        ]);
        $pricing->update($link, (float) $data['base'], filled($data['business'] ?? null) ? (float) $data['business'] : null, array_map('intval', $data['collections'] ?? []));

        return back()->with('toast', ['type' => 'success', 'message' => __('Store prices saved.')]);
    }
}
