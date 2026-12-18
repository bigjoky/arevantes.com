<?php

namespace App\Services\Inventory;

use App\Models\Installation;
use App\Models\Product;
use App\Models\ReplenishmentPolicy;
use App\Models\SerialNumber;
use App\Models\StockMovementLine;
use App\Models\StockReservation;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Mobile\MobileInstallationAccess;
use Illuminate\Support\Collection;

/** Lo que hay en un almacén o furgoneta, con para quién está reservado. Sin precios. */
class WarehouseStock
{
    public function __construct(private MobileInstallationAccess $installations) {}

    /** @return array{data: list<array<string, mixed>>, meta: array{total: int}} */
    public function list(Warehouse $warehouse, User $viewer, ?string $search = null, int $limit = 200): array
    {
        $onHand = StockMovementLine::where('warehouse_id', $warehouse->id)->groupBy('product_id')
            ->selectRaw('product_id, sum(quantity) as total')->pluck('total', 'product_id')
            ->map(fn ($total) => round((float) $total, 3))->filter(fn (float $total) => $total > 0);
        $reservations = StockReservation::with('workOrder:id,number')->where('warehouse_id', $warehouse->id)->where('status', 'active')
            ->whereColumn('quantity', '>', 'consumed_quantity')->orderBy('id')->get()->groupBy('product_id');
        $query = Product::whereIn('id', $onHand->keys()->merge($reservations->keys())->unique())
            ->when($search, function ($query) use ($search): void {
                $like = '%'.mb_strtolower($search).'%';
                $query->where(fn ($any) => $any->whereRaw('lower(sku) like ?', [$like])->orWhereRaw('lower(name) like ?', [$like]));
            });
        $total = $query->count();
        $products = $query->with('unit:id,symbol')->orderBy('name')->orderBy('id')->limit($limit)->get(['id', 'sku', 'name', 'unit_id', 'track_serials']);
        $serials = SerialNumber::where('warehouse_id', $warehouse->id)->where('status', 'available')->whereIn('product_id', $products->pluck('id'))
            ->orderBy('serial_number')->get(['product_id', 'serial_number'])->groupBy('product_id');
        $minimums = ReplenishmentPolicy::where('warehouse_id', $warehouse->id)->where('is_active', true)->whereIn('product_id', $products->pluck('id'))->pluck('reorder_point', 'product_id');
        $visible = $this->installations->visible($viewer)->whereIn('id', $reservations->flatten()->pluck('installation_id')->filter()->unique())
            ->get(['id', 'project_reference', 'site_name'])->keyBy('id');

        return [
            'data' => $products->map(function (Product $product) use ($warehouse, $onHand, $reservations, $serials, $minimums, $visible): array {
                $rows = $reservations[$product->id] ?? collect();
                $reserved = round((float) $rows->sum($this->pending(...)), 3);
                $physical = $onHand[$product->id] ?? 0.0;

                return [
                    'product' => [...$product->only(['id', 'sku', 'name']), 'unit' => $product->unit?->symbol, 'track_serials' => (bool) $product->track_serials],
                    'on_hand' => $physical,
                    'reserved' => $reserved,
                    'available' => $warehouse->is_usable ? round($physical - $reserved, 3) : 0.0,
                    'minimum' => isset($minimums[$product->id]) ? (float) $minimums[$product->id] : null,
                    'reserved_for' => $this->reservedFor($rows, $visible),
                    'serials' => ($serials[$product->id] ?? collect())->pluck('serial_number')->all(),
                ];
            })->all(),
            'meta' => ['total' => $total],
        ];
    }

    /**
     * @param  Collection<int, StockReservation>  $rows
     * @param  Collection<int, Installation>  $visible
     * @return list<array<string, mixed>>
     */
    private function reservedFor(Collection $rows, Collection $visible): array
    {
        return $rows->filter(fn (StockReservation $row) => $visible->has($row->installation_id))
            ->groupBy(fn (StockReservation $row) => $row->installation_id.':'.$row->work_order_id)
            ->map(fn (Collection $group) => [
                'installation' => ['id' => $group[0]->installation_id, 'reference' => self::reference($visible[$group[0]->installation_id])],
                'work_order' => $group[0]->workOrder?->only(['id', 'number']),
                'quantity' => round((float) $group->sum($this->pending(...)), 3),
            ])->values()->all();
    }

    private function pending(StockReservation $row): float
    {
        return (float) $row->quantity - (float) $row->consumed_quantity;
    }

    public static function reference(Installation $installation): string
    {
        return $installation->project_reference ?: $installation->site_name ?: '#'.$installation->id;
    }
}
