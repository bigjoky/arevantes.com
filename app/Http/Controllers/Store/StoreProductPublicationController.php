<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\Store\StoreCatalogPublisher;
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
}
