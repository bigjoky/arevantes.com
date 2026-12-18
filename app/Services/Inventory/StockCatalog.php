<?php

namespace App\Services\Inventory;

use App\Models\Product;
use App\Models\PurchaseDocumentLine;
use App\Models\StockMovementLine;
use App\Models\StockReservation;
use App\Models\Warehouse;
use Illuminate\Support\Collection;

/** Productos con control de existencias, también los agotados, con lo disponible y lo pedido. */
class StockCatalog
{
    /** @return list<array<string, mixed>> */
    public function search(?string $search = null, ?int $warehouseId = null, int $limit = 50): array
    {
        $products = Product::with('unit:id,symbol')->where('track_stock', true)->where('is_active', true)
            ->when($search, function ($query) use ($search): void {
                $like = '%'.mb_strtolower($search).'%';
                $query->where(fn ($inner) => $inner->whereRaw('lower(sku) like ?', [$like])->orWhereRaw('lower(name) like ?', [$like]));
            })
            ->orderBy('name')->orderBy('id')->limit($limit)->get(['id', 'sku', 'name', 'unit_id', 'track_serials']);

        return $this->present($products, $warehouseId);
    }

    /**
     * @param  Collection<int, Product>  $products
     * @return list<array<string, mixed>>
     */
    public function present(Collection $products, ?int $warehouseId = null): array
    {
        $products->each->loadMissing('unit:id,symbol');
        $available = $this->availability($products->pluck('id'));
        $onOrder = PurchaseDocumentLine::whereIn('product_id', $products->pluck('id'))
            ->whereHas('document', fn ($query) => $query->where('type', 'purchase_order')->whereIn('status', ['ordered', 'partially_received']))
            ->whereColumn('received_quantity', '<', 'quantity')
            ->groupBy('product_id')->selectRaw('product_id, sum(quantity - received_quantity) as total')->pluck('total', 'product_id');

        return $products->map(function (Product $product) use ($available, $onOrder, $warehouseId): array {
            $rows = ($available[$product->id] ?? collect())->when($warehouseId, fn (Collection $rows) => $rows->where('warehouse_id', $warehouseId))->values();

            return [
                ...$product->only(['id', 'sku', 'name']),
                'unit' => $product->unit?->symbol,
                'track_serials' => (bool) $product->track_serials,
                'available_total' => round((float) $rows->sum('available'), 3),
                'by_warehouse' => $rows->all(),
                'on_order' => round((float) ($onOrder[$product->id] ?? 0), 3),
            ];
        })->all();
    }

    /**
     * Disponible por producto y almacén utilizable; omite los que están a cero.
     *
     * @param  Collection<int, int>  $productIds
     * @return Collection<int, Collection<int, array{warehouse_id: int, available: float}>>
     */
    public function availability(Collection $productIds): Collection
    {
        $warehouses = Warehouse::where('is_usable', true)->where('is_active', true)->pluck('id');
        $reserved = StockReservation::where('status', 'active')->whereIn('product_id', $productIds)->whereIn('warehouse_id', $warehouses)
            ->groupBy('warehouse_id', 'product_id')->selectRaw('warehouse_id, product_id, sum(quantity - consumed_quantity) as total')
            ->get()->keyBy(fn ($row) => $row->warehouse_id.':'.$row->product_id);

        return StockMovementLine::whereIn('product_id', $productIds)->whereIn('warehouse_id', $warehouses)
            ->groupBy('warehouse_id', 'product_id')->orderBy('warehouse_id')->selectRaw('warehouse_id, product_id, sum(quantity) as total')->get()
            ->map(fn ($row) => ['product_id' => (int) $row->product_id, 'warehouse_id' => (int) $row->warehouse_id, 'available' => round((float) $row->total - (float) ($reserved[$row->warehouse_id.':'.$row->product_id]->total ?? 0), 3)])
            ->filter(fn (array $row) => $row['available'] > 0)
            ->groupBy('product_id')->map(fn (Collection $rows) => $rows->map(fn (array $row) => ['warehouse_id' => $row['warehouse_id'], 'available' => $row['available']])->values());
    }
}
