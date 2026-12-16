<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductBrand;
use App\Services\Store\StoreCatalogPublisher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Marca y medidas del artículo y de su embalaje. */
class ProductPhysicalController extends Controller
{
    public const DIMENSIONS = ['length_cm', 'width_cm', 'height_cm', 'weight_kg', 'package_length_cm', 'package_width_cm', 'package_height_cm', 'package_weight_kg'];

    /** Datos para la ficha: marca, medidas y volúmenes calculados. */
    public static function present(Product $product): array
    {
        $values = collect(self::DIMENSIONS)->mapWithKeys(fn (string $field) => [$field => $product->{$field} === null ? null : (float) $product->{$field}])->all();

        return [
            'brand' => $product->brand?->name,
            'brands' => ProductBrand::orderBy('name')->pluck('name')->all(),
            ...$values,
            'volume_m3' => Product::volumeOf($product->length_cm, $product->width_cm, $product->height_cm),
            'package_volume_m3' => Product::volumeOf($product->package_length_cm, $product->package_width_cm, $product->package_height_cm),
        ];
    }

    public function update(Request $request, Product $product, StoreCatalogPublisher $publisher): RedirectResponse
    {
        $rules = ['brand' => ['nullable', 'string', 'max:120']];
        foreach (self::DIMENSIONS as $field) {
            $rules[$field] = ['nullable', 'numeric', 'gt:0', 'max:100000'];
        }
        $data = $request->validate($rules);

        DB::transaction(function () use ($product, $data) {
            $brand = filled($data['brand'] ?? null) ? ProductBrand::named($data['brand']) : null;
            $product->forceFill([
                'brand_id' => $brand?->id,
                ...collect(self::DIMENSIONS)->mapWithKeys(fn (string $field) => [$field => $data[$field] ?? null])->all(),
            ])->save();
        });
        // La marca se ve también en la tienda.
        $publisher->followArevantes($product->fresh());

        return back()->with('toast', ['type' => 'success', 'message' => __('Brand and dimensions saved.')]);
    }
}
