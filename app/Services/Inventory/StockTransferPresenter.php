<?php

namespace App\Services\Inventory;

use App\Models\SerialNumberEvent;
use App\Models\StockMovement;
use App\Models\StockMovementLine;
use Illuminate\Support\Collection;

class StockTransferPresenter
{
    public const RELATIONS = ['creator:id,name', 'lines.warehouse:id,name', 'lines.product:id,sku,name,unit_id', 'lines.product.unit:id,symbol'];

    /**
     * @param  Collection<int, StockMovement>  $movements
     * @return list<array<string, mixed>>
     */
    public static function many(Collection $movements): array
    {
        $movements->each->loadMissing(self::RELATIONS);
        $events = SerialNumberEvent::with('serialNumber:id,product_id,serial_number')->whereIn('stock_movement_id', $movements->pluck('id'))->orderBy('id')->get()->groupBy('stock_movement_id');

        return $movements->map(function (StockMovement $movement) use ($events): array {
            $serials = ($events[$movement->id] ?? collect())->pluck('serialNumber')->filter()->groupBy('product_id');

            return [
                'id' => $movement->id,
                'number' => $movement->number,
                'posted_at' => $movement->posted_at->toIso8601String(),
                'notes' => $movement->notes,
                'created_by' => $movement->creator?->only(['id', 'name']),
                'source' => $movement->lines->firstWhere('quantity', '<', 0)?->warehouse?->only(['id', 'name']),
                'destination' => $movement->lines->firstWhere('quantity', '>', 0)?->warehouse?->only(['id', 'name']),
                'lines' => $movement->lines->where('quantity', '>', 0)->map(fn (StockMovementLine $line) => [
                    'product' => [...$line->product->only(['id', 'sku', 'name']), 'unit' => $line->product->unit?->symbol],
                    'quantity' => (float) $line->quantity,
                    'serials' => ($serials[$line->product_id] ?? collect())->pluck('serial_number')->values()->all(),
                ])->values()->all(),
            ];
        })->values()->all();
    }
}
