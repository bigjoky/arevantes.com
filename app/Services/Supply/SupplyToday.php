<?php

namespace App\Services\Supply;

use App\Models\MaterialRequest;
use App\Models\ReplenishmentPolicy;
use App\Models\StockCount;
use App\Models\StockWriteOff;
use App\Services\Inventory\ExpectedReceipts;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/** Lo que espera a la oficina hoy. Cada cifra abre su lista, y solo salen las que el usuario puede abrir. */
class SupplyToday
{
    public function __construct(private ExpectedReceipts $receipts) {}

    /**
     * @param  Collection<int, array<string, mixed>>  $positions
     * @return list<array{key: string, value: int, href: string}>
     */
    public function for(Collection $positions): array
    {
        $today = today()->toDateString();
        $yesterday = today()->subDay()->toDateString();
        $rows = collect();
        $add = fn (string $key, int $value, string $href) => $rows->push(compact('key', 'value', 'href'));
        if (Gate::allows('review-material-requests')) {
            $add('requests', MaterialRequest::where('status', 'pending')->count(), '/inventory/requests?status=pending');
        }
        if (Gate::allows('receive-purchases')) {
            $add('receipts_today', $this->receipts->query(['from' => $today, 'to' => $today])->count(), "/purchase-receipts?from={$today}&to={$today}");
            $add('receipts_late', $this->receipts->query(['to' => $yesterday])->count(), "/purchase-receipts?to={$yesterday}");
        }
        if (Gate::allows('manage-catalog')) {
            $add('low_stock', $this->low($positions)->count(), '/inventory?view=stock&low=1');
            $add('losses', StockWriteOff::where('status', 'quarantined')->count(), '/inventory/write-offs?status=quarantined');
            $add('counts_review', StockCount::where('status', 'review')->count(), '/inventory/counts?tab=review');
            $add('counts_overdue', StockCount::whereIn('status', ['pending', 'recount'])->whereDate('due_on', '<', $today)->count(), '/inventory/counts?tab=open&overdue=1');
        }

        return $rows->all();
    }

    /**
     * Posiciones en su mínimo o por debajo, también las que no tienen ningún movimiento todavía.
     *
     * @param  Collection<int, array<string, mixed>>  $positions
     * @return Collection<int, array<string, mixed>>
     */
    public function low(Collection $positions): Collection
    {
        $byKey = $positions->keyBy(fn (array $row) => $row['warehouse']['id'].':'.$row['product']['id']);

        return ReplenishmentPolicy::with(['warehouse:id,code,name,is_usable', 'product:id,sku,name,track_serials,unit_id', 'product.unit:id,symbol'])->where('is_active', true)->orderBy('id')->get()
            ->map(fn (ReplenishmentPolicy $policy) => [
                'position' => $byKey[$policy->warehouse_id.':'.$policy->product_id] ?? [
                    'warehouse' => $policy->warehouse->only(['id', 'code', 'name', 'is_usable']),
                    'product' => $policy->product->only(['id', 'sku', 'name', 'track_serials', 'unit']),
                    'on_hand' => 0, 'reserved' => 0, 'available' => 0, 'in_transit' => 0,
                ],
                'minimum' => (float) $policy->reorder_point,
            ])->filter(fn (array $row) => $row['position']['available'] <= $row['minimum'])->pluck('position')->values();
    }
}
