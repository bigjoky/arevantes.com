<?php

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\SerialNumber;
use App\Models\Warehouse;
use App\Services\Inventory\ProductBarcodes;
use App\Services\Inventory\StockAvailability;
use App\Services\Inventory\StockCatalog;
use App\Services\Inventory\WarehouseStock;
use App\Services\Mobile\MobileInstallationAccess;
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

    /** Identifica un código leído: serie, código de barras o referencia, en ese orden. */
    public function scan(Request $request, StockCatalog $catalog, MobileInstallationAccess $access): JsonResponse
    {
        $code = trim($request->validate(['code' => ['required', 'string', 'max:255']])['code']);
        $serial = SerialNumber::with(['product', 'warehouse:id,name', 'installation'])->where('serial_number', $code)->first();
        $product = $serial?->product;
        $match = 'serial';
        if (! $product) {
            $product = ProductBarcode::with('product')->where('code', ProductBarcode::normalize($code))->first()?->product;
            $match = 'barcode';
        }
        if (! $product) {
            $product = Product::whereRaw('lower(sku) = ?', [mb_strtolower($code)])->orderByDesc('is_active')->orderBy('id')->first();
            $match = 'sku';
        }
        if (! $product) {
            return response()->json(['message' => __('No product matches this code.'), 'code' => 'code_not_found'], 404);
        }
        $installation = $serial?->installation;

        return response()->json(['data' => [
            'match' => $match,
            'product' => $catalog->present(collect([$product]))[0],
            'serial' => $serial ? [
                'serial_number' => $serial->serial_number,
                'status' => $serial->status,
                'warehouse' => $serial->warehouse?->only(['id', 'name']),
                'installation' => $installation && $access->allows($request->user(), $installation) ? ['id' => $installation->id, 'reference' => WarehouseStock::reference($installation)] : null,
            ] : null,
        ]]);
    }

    public function linkBarcode(Request $request, Product $product, ProductBarcodes $barcodes): JsonResponse
    {
        $data = ProductBarcodes::rules($request);
        $barcode = $barcodes->link($product, $request->user(), $data['code'], $data['source'] ?? null);

        return response()->json(['data' => $barcode->only(['id', 'product_id', 'code', 'source'])], 201);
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
