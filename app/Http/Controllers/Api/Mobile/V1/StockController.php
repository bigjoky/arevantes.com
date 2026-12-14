<?php

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\Inventory\StockAvailability;
use App\Services\Inventory\StockCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StockController extends Controller
{
    /** Catálogo para pedir material: incluye los productos agotados. */
    public function products(Request $request, StockCatalog $catalog): JsonResponse
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:120'], 'warehouse_id' => ['nullable', 'integer'], 'limit' => ['nullable', 'integer', 'min:1', 'max:200']]);

        return response()->json([
            'data' => $catalog->search($data['q'] ?? null, isset($data['warehouse_id']) ? (int) $data['warehouse_id'] : null, (int) ($data['limit'] ?? 50)),
            'warehouses' => Warehouse::where('is_usable', true)->where('is_active', true)->orderByDesc('is_default')->orderBy('name')->get(['id', 'code', 'name', 'is_default']),
        ]);
    }

    /** Stock disponible (existencias menos reservas activas) por producto y almacén utilizable. */
    public function available(Request $request, StockAvailability $availability): JsonResponse
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'warehouse_id' => ['nullable', 'integer'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);
        $rows = $availability->list($data['warehouse_id'] ?? null, $data['q'] ?? null, (int) ($data['limit'] ?? 50));
        $products = Product::whereIn('id', $rows->pluck('product_id')->unique())->get(['id', 'sku', 'name', 'track_serials'])->keyBy('id');
        $warehouses = Warehouse::where('is_usable', true)->where('is_active', true)->orderByDesc('is_default')->orderBy('name')->get(['id', 'code', 'name', 'is_default']);

        return response()->json([
            'data' => $rows->map(fn ($row) => [
                'product' => [...$products[$row->product_id]->only(['id', 'sku', 'name']), 'track_serials' => (bool) $products[$row->product_id]->track_serials],
                'warehouse_id' => $row->warehouse_id,
                'available_quantity' => $row->available,
            ])->values()->all(),
            'warehouses' => $warehouses->map(fn (Warehouse $warehouse) => [...$warehouse->only(['id', 'code', 'name']), 'is_default' => (bool) $warehouse->is_default])->all(),
        ]);
    }
}
