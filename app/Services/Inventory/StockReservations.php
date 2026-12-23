<?php

namespace App\Services\Inventory;

use App\Models\Installation;
use App\Models\StockBalance;
use App\Models\StockMovementLine;
use App\Models\StockReservation;
use App\Models\Warehouse;
use App\Services\Operations\FinancialClearanceGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Reserva material disponible de un almacén para una instalación. */
class StockReservations
{
    public function __construct(private FinancialClearanceGuard $financialClearance) {}

    /** @param  array{installation_id: int, warehouse_id: int, product_id: int, quantity: float|string, work_order_id?: ?int, reserved_until?: ?string}  $data */
    public function reserve(array $data): StockReservation
    {
        $this->financialClearance->assertAllows(Installation::findOrFail($data['installation_id']), 'reserve');

        return DB::transaction(function () use ($data): StockReservation {
            abort_unless(Warehouse::whereKey($data['warehouse_id'])->lockForUpdate()->firstOrFail()->is_usable, 422);
            $ledgerQuantity = $this->onHand($data);
            StockBalance::query()->insertOrIgnore([
                'warehouse_id' => $data['warehouse_id'],
                'product_id' => $data['product_id'],
                'quantity' => $ledgerQuantity,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $balance = StockBalance::where('warehouse_id', $data['warehouse_id'])
                ->where('product_id', $data['product_id'])
                ->lockForUpdate()
                ->firstOrFail();
            $ledgerQuantity = $this->onHand($data);
            if (abs((float) $balance->quantity - $ledgerQuantity) > 0.0005) {
                $balance->update(['quantity' => $ledgerQuantity]);
            }
            $reserved = (float) StockReservation::where('warehouse_id', $data['warehouse_id'])->where('product_id', $data['product_id'])->where('status', 'active')->selectRaw('coalesce(sum(quantity - consumed_quantity), 0) total')->value('total');
            if ($ledgerQuantity - $reserved < (float) $data['quantity'] - 0.0005) {
                throw ValidationException::withMessages(['quantity' => __('The requested quantity is not available.')]);
            }

            return StockReservation::create([...$data, 'status' => 'active']);
        });
    }

    /** @param  array<string, mixed>  $data */
    private function onHand(array $data): float
    {
        return (float) StockMovementLine::where('warehouse_id', $data['warehouse_id'])->where('product_id', $data['product_id'])->sum('quantity');
    }
}
