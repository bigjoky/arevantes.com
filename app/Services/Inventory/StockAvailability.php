<?php

namespace App\Services\Inventory;

use App\Models\StockMovementLine;
use App\Models\StockReservation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Stock disponible = existencias del libro de movimientos menos reservas activas pendientes de consumir. */
class StockAvailability
{
    public function available(int $warehouseId, int $productId): float
    {
        $onHand = (float) StockMovementLine::where('warehouse_id', $warehouseId)->where('product_id', $productId)->sum('quantity');
        $reserved = (float) StockReservation::where('warehouse_id', $warehouseId)->where('product_id', $productId)->where('status', 'active')
            ->selectRaw('coalesce(sum(quantity - consumed_quantity), 0) total')->value('total');

        return round($onHand - $reserved, 3);
    }

    /**
     * Filas producto × almacén utilizable con disponible > 0.
     *
     * @return Collection<int, object{warehouse_id:int, product_id:int, available:float}>
     */
    public function list(?int $warehouseId = null, ?string $search = null, int $limit = 50): Collection
    {
        $reserved = StockReservation::query()->where('status', 'active')
            ->selectRaw('warehouse_id, product_id, sum(quantity - consumed_quantity) as reserved')
            ->groupBy('warehouse_id', 'product_id');

        return DB::table('stock_movement_lines as l')
            ->join('warehouses as w', 'w.id', '=', 'l.warehouse_id')
            ->join('products as p', 'p.id', '=', 'l.product_id')
            ->leftJoinSub($reserved, 'r', fn ($join) => $join->on('r.warehouse_id', '=', 'l.warehouse_id')->on('r.product_id', '=', 'l.product_id'))
            ->where('w.is_usable', true)->where('w.is_active', true)
            ->where('p.track_stock', true)->where('p.is_active', true)
            ->when($warehouseId, fn ($query) => $query->where('l.warehouse_id', $warehouseId))
            ->when($search, function ($query) use ($search): void {
                $like = '%'.mb_strtolower($search).'%';
                $query->where(fn ($inner) => $inner->whereRaw('lower(p.sku) like ?', [$like])->orWhereRaw('lower(p.name) like ?', [$like]));
            })
            ->groupBy('l.warehouse_id', 'l.product_id', 'r.reserved')
            ->havingRaw('sum(l.quantity) - coalesce(r.reserved, 0) > 0')
            ->orderBy('l.product_id')->orderBy('l.warehouse_id')
            ->limit($limit)
            ->get(['l.warehouse_id', 'l.product_id', DB::raw('sum(l.quantity) - coalesce(r.reserved, 0) as available')])
            ->map(fn ($row) => (object) ['warehouse_id' => (int) $row->warehouse_id, 'product_id' => (int) $row->product_id, 'available' => round((float) $row->available, 3)]);
    }
}
