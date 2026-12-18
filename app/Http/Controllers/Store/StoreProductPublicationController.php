<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductPack;
use App\Models\Store\StoreProductLink;
use App\Services\Store\StoreCatalogPublisher;
use App\Services\Store\StoreFormats;
use App\Services\Store\StoreProductPricing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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

    /** Si se vende suelto en la tienda y sus packs (tipo, unidades, medidas y precio web). */
    public function formats(Request $request, Product $product, StoreFormats $formats): RedirectResponse
    {
        $dimension = ['nullable', 'numeric', 'gt:0', 'max:100000'];
        $data = $request->validate([
            'sold_individually' => ['required', 'boolean'],
            'packs' => ['array', 'max:20'],
            'packs.*.id' => ['nullable', 'integer'],
            'packs.*.type' => ['required', Rule::in(array_keys(ProductPack::TYPES))],
            'packs.*.units' => ['required', 'integer', 'min:2', 'max:100000'],
            'packs.*.length_cm' => $dimension,
            'packs.*.width_cm' => $dimension,
            'packs.*.height_cm' => $dimension,
            'packs.*.weight_kg' => $dimension,
            'packs.*.web_price' => ['nullable', 'numeric', 'gt:0', 'decimal:0,2', 'max:1000000'],
            'packs.*.is_active' => ['boolean'],
        ]);
        $packs = $data['packs'] ?? [];
        $keys = collect($packs)->map(fn (array $pack) => $pack['type'].'-'.$pack['units']);
        if ($keys->duplicates()->isNotEmpty()) {
            throw ValidationException::withMessages(['packs' => __('Each pack type and size can only appear once.')]);
        }
        $formats->save($product, (bool) $data['sold_individually'], $packs);

        return back()->with('toast', ['type' => 'success', 'message' => __('Sales formats saved.')]);
    }
}
