<?php

namespace App\Services\Inventory;

use App\Models\Product;
use App\Models\StockCount;
use App\Models\StockCountPlan;
use App\Models\StockMovementLine;
use App\Models\User;
use App\Models\Warehouse;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Qué toca contar en cada almacén: la última cuenta cerrada allí más la frecuencia, la del producto si es más corta. */
class StockCountSchedule
{
    /**
     * Productos con existencias en el almacén; primero los nunca contados y después los más atrasados.
     *
     * @return Collection<int, array{product_id: int, last: ?CarbonImmutable, due_on: ?CarbonImmutable}>
     */
    public function products(Warehouse $warehouse, ?int $everyDays = null, bool $activeOnly = true): Collection
    {
        $stocked = StockMovementLine::where('warehouse_id', $warehouse->id)->groupBy('product_id')
            ->selectRaw('product_id, sum(quantity) as total')->pluck('total', 'product_id')
            ->filter(fn ($total) => abs((float) $total) > 0.0005)->keys();
        $last = DB::table('stock_count_lines')->join('stock_counts', 'stock_counts.id', '=', 'stock_count_lines.stock_count_id')
            ->where('stock_counts.warehouse_id', $warehouse->id)->where('stock_counts.status', 'posted')->whereIn('product_id', $stocked)
            ->groupBy('product_id')->selectRaw('product_id, max(coalesce(stock_count_lines.counted_at, stock_counts.posted_at)) as last')->pluck('last', 'product_id');

        return Product::whereIn('id', $stocked)->where('track_stock', true)->when($activeOnly, fn ($query) => $query->where('is_active', true))
            ->orderBy('name')->orderBy('id')->get(['id', 'count_every_days'])
            ->map(function (Product $product) use ($last, $everyDays): array {
                $date = isset($last[$product->id]) ? CarbonImmutable::parse($last[$product->id]) : null;
                $days = min(array_filter([$everyDays, $product->count_every_days]) ?: [0]);

                return ['product_id' => $product->id, 'last' => $date, 'due_on' => $date?->startOfDay()->addDays($days)];
            })->sortBy(fn (array $row) => $row['due_on']?->getTimestamp() ?? 0)->values();
    }

    /** @return Collection<int, array{product_id: int, last: ?CarbonImmutable, due_on: ?CarbonImmutable}> */
    public function due(StockCountPlan $plan): Collection
    {
        return $this->products($plan->warehouse, $plan->every_days)
            ->filter(fn (array $row) => $row['due_on'] === null || $row['due_on']->lte(today()))->values();
    }

    /** Productos que ya están en otro recuento corto abierto del almacén. @return Collection<int, int> */
    public function busy(int $warehouseId, ?int $exceptCountId = null): Collection
    {
        return DB::table('stock_count_lines')->join('stock_counts', 'stock_counts.id', '=', 'stock_count_lines.stock_count_id')
            ->where('stock_counts.warehouse_id', $warehouseId)->whereIn('stock_counts.status', StockCount::OPEN)
            ->when($exceptCountId, fn ($query) => $query->where('stock_counts.id', '!=', $exceptCountId))->pluck('product_id')->unique()->values();
    }

    /**
     * La periodicidad que enseña la app: con manage-catalog, toda; si no, la de lo que cuenta el usuario.
     *
     * @return list<array<string, mixed>>
     */
    public function for(User $user): array
    {
        return StockCountPlan::with(['warehouse.responsible:id,name', 'assignee:id,name'])->where('is_active', true)
            ->whereHas('warehouse', fn ($query) => $query->where('is_active', true))->orderBy('id')->get()
            ->filter(fn (StockCountPlan $plan) => Gate::forUser($user)->allows('manage-catalog') || $plan->counter()?->id === $user->id || $plan->warehouse->isVanOf($user))
            ->map($this->present(...))->values()->all();
    }

    /** @return array<string, mixed> */
    public function present(StockCountPlan $plan): array
    {
        $rows = $this->products($plan->warehouse, $plan->every_days);
        $next = $rows->map(fn (array $row) => $row['due_on'] ?? CarbonImmutable::today())->min();

        return [
            'warehouse' => $plan->warehouse->only(['id', 'name']),
            'every_days' => $plan->every_days,
            'assigned' => $plan->counter()?->only(['id', 'name']),
            'last_counted_on' => $rows->pluck('last')->filter()->max()?->toDateString(),
            'next_on' => $next ? max($next, CarbonImmutable::today())->toDateString() : null,
            'products_due' => $rows->filter(fn (array $row) => $row['due_on'] === null || $row['due_on']->lte(today()))->count(),
        ];
    }
}
