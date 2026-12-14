<?php

namespace App\Services\Inventory;

use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Cada código pertenece a un solo producto. */
class ProductBarcodes
{
    /** @return array{code: string, source?: ?string} */
    public static function rules(Request $request): array
    {
        return $request->validate(['code' => ['required', 'string', 'max:120'], 'source' => ['nullable', Rule::in(ProductBarcode::SOURCES)]]);
    }

    /** Repetir el mismo código en el mismo producto no es un error. */
    public function link(Product $product, User $user, string $code, ?string $source = null): ProductBarcode
    {
        $barcode = ProductBarcode::createOrFirst(
            ['code' => ProductBarcode::normalize($code)],
            ['product_id' => $product->id, 'source' => $source ?? 'manufacturer', 'created_by' => $user->id],
        );
        if ($barcode->product_id !== $product->id) {
            throw ValidationException::withMessages(['code' => __('This code already belongs to :product.', ['product' => $barcode->product->name])]);
        }

        return $barcode;
    }
}
