<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductBarcode;
use App\Services\Inventory\ProductBarcodes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Códigos de barras en la ficha del producto (can:manage-catalog). */
class ProductBarcodeController extends Controller
{
    public function store(Request $request, Product $product, ProductBarcodes $barcodes): RedirectResponse
    {
        $data = ProductBarcodes::rules($request);
        $barcodes->link($product, $request->user(), $data['code'], $data['source'] ?? null);

        return back()->with('toast', ['type' => 'success', 'message' => __('Barcode added.')]);
    }

    public function destroy(Product $product, ProductBarcode $barcode): RedirectResponse
    {
        abort_unless($barcode->product_id === $product->id, 404);
        $barcode->delete();

        return back()->with('toast', ['type' => 'success', 'message' => __('Barcode removed.')]);
    }
}
