<?php

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Models\Warehouse;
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
}
