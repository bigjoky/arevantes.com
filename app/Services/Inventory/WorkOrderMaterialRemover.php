<?php

namespace App\Services\Inventory;

use App\Models\Installation;
use App\Models\SerialNumber;
use App\Models\StockMovement;
use App\Models\StockMovementLine;
use App\Models\StockReservation;
use App\Models\Warehouse;
use App\Models\WorkOrder;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Quita material de una orden abierta: libera lo que no se ha usado o devuelve al almacén lo que se apuntó como usado. */
class WorkOrderMaterialRemover
{
    public function __construct(private StockLedger $ledger) {}

    public static function canRelease(WorkOrder $order, StockReservation $reservation): bool
    {
        return self::isOpen($order) && $reservation->status === 'active';
    }

    public static function canReturn(WorkOrder $order, StockReservation $reservation): bool
    {
        return self::isOpen($order) && (float) $reservation->consumed_quantity > 0;
    }

    /**
     * No mueve existencias. Lo ya usado sigue en la orden. La oficina también libera lo que quedó
     * reservado en una orden cerrada: cerrarla no lo libera.
     *
     * @param  Closure(WorkOrder): void  $authorize  se comprueba con la orden bloqueada
     */
    public function release(WorkOrder $order, StockReservation $reservation, ?string $reason, Closure $authorize, bool $evenClosed = false): StockReservation
    {
        return DB::transaction(function () use ($order, $reservation, $reason, $authorize, $evenClosed): StockReservation {
            $locked = $this->lock($order, $reservation, $authorize, $evenClosed);
            if ($locked->status !== 'active') {
                throw ValidationException::withMessages(['status' => __('This material is no longer reserved.')]);
            }
            $consumed = (float) $locked->consumed_quantity;
            $locked->update([
                ...($consumed > 0 ? ['quantity' => $consumed, 'status' => 'consumed'] : ['status' => 'released']),
                'release_reason' => $reason,
            ]);

            return $locked;
        });
    }

    /**
     * La devolución es una salida en positivo, con el coste de la original: así todo lo que suma
     * el consumo de una orden o de una instalación queda neto.
     *
     * @param  Closure(WorkOrder): void  $authorize  se comprueba con la orden bloqueada
     */
    public function giveBack(WorkOrder $order, StockReservation $reservation, float $quantity, ?string $serials, ?string $reason, int $userId, Closure $authorize, ?string $operationKey = null): StockReservation
    {
        return DB::transaction(function () use ($order, $reservation, $quantity, $serials, $reason, $userId, $authorize, $operationKey): StockReservation {
            $existing = $operationKey ? StockMovement::where('operation_key', $operationKey)->first() : null;
            $locked = $this->lock($order, $reservation, $authorize, $existing !== null);
            // Un reintento simultáneo puede haberla guardado mientras se esperaba el bloqueo.
            if ($operationKey && ($existing ??= StockMovement::where('operation_key', $operationKey)->first())) {
                abort_unless($existing->created_by === $userId && $existing->stock_reservation_id === $locked->id && abs((float) $existing->lines()->sum('quantity') - $quantity) < 0.0005, 409);

                return $locked;
            }
            if ($quantity > (float) $locked->consumed_quantity + 0.0005) {
                throw ValidationException::withMessages(['quantity' => __('The returned quantity exceeds the quantity used in this work order.')]);
            }
            $lines = $locked->product->track_serials
                ? $this->serialLines($order, $locked, $quantity, $serials)
                : $this->costLines($order, $locked, $quantity);
            $this->ledger->post([
                'type' => 'issue',
                'returned' => true,
                'operation_key' => $operationKey,
                'source_movement_id' => $this->movements($order, $locked)->whereHas('lines', fn (Builder $query) => $query->where('quantity', '<', 0))->max('id'),
                'stock_reservation_id' => $locked->id,
                'warehouse_id' => $locked->warehouse_id,
                'installation_id' => $order->installation_id,
                'work_order_id' => $order->id,
                'reference' => $order->number,
                'notes' => $reason ?? __('Material returned from work order :number.', ['number' => $order->number]),
                'lines' => $lines,
            ], $userId);

            $consumed = max(0, round((float) $locked->consumed_quantity - $quantity, 3));
            $left = max(0, round((float) $locked->quantity - $quantity, 3));
            $locked->update(['consumed_quantity' => $consumed, 'quantity' => $left, 'status' => $left <= 0 ? 'released' : $locked->status]);

            return $locked;
        });
    }

    /** @return list<string> Series que salieron con esta reserva y siguen fuera. */
    public function consumedSerials(WorkOrder $order, StockReservation $reservation): array
    {
        return (float) $reservation->consumed_quantity > 0 && $reservation->product?->track_serials
            ? $this->serials($order, $reservation)->pluck('serial_number')->sort()->values()->all()
            : [];
    }

    public static function assertOpen(WorkOrder $order): void
    {
        if (! self::isOpen($order)) {
            throw ValidationException::withMessages(['status' => __('The work order is closed, so its material can no longer be changed.')]);
        }
    }

    private static function isOpen(WorkOrder $order): bool
    {
        return ! in_array($order->status, ['completed', 'cancelled'], true);
    }

    /** Bloquea en el mismo orden que el consumo: instalación, almacén, orden y reserva. */
    private function lock(WorkOrder $order, StockReservation $reservation, Closure $authorize, bool $evenClosed): StockReservation
    {
        abort_unless($reservation->work_order_id === $order->id, 404);
        $pgsql = DB::getDriverName() === 'pgsql';
        $installation = Installation::query()->whereKey($order->installation_id);
        ($pgsql ? $installation->lock('for no key update') : $installation->lockForUpdate())->firstOrFail();
        Warehouse::whereKey($reservation->warehouse_id)->lockForUpdate()->firstOrFail();
        $query = WorkOrder::query();
        $current = ($pgsql ? $query->lock('for no key update') : $query->lockForUpdate())->findOrFail($order->id);
        abort_unless($current->installation_id === $order->installation_id, 409);
        $authorize($current);
        $locked = StockReservation::with(['product:id,sku,name,track_serials', 'warehouse:id,code,name'])->lockForUpdate()->findOrFail($reservation->id);
        abort_unless($locked->work_order_id === $order->id && $locked->warehouse_id === $reservation->warehouse_id, 409);
        if (! $evenClosed) {
            self::assertOpen($current);
        }

        return $locked;
    }

    /** Los consumos antiguos no guardan su reserva: se reconocen por orden, almacén y producto. */
    private function movements(WorkOrder $order, StockReservation $reservation): Builder
    {
        return StockMovement::query()->where('type', 'issue')->where('work_order_id', $order->id)
            ->where(fn (Builder $query) => $query->where('stock_reservation_id', $reservation->id)
                ->orWhere(fn (Builder $query) => $query->whereNull('stock_reservation_id')
                    ->whereIn('reference', [$order->number, $order->number.' / '.$reservation->id])
                    ->whereHas('lines', fn (Builder $query) => $query->where('warehouse_id', $reservation->warehouse_id)->where('product_id', $reservation->product_id))));
    }

    /** @return Collection<int, SerialNumber> */
    private function serials(WorkOrder $order, StockReservation $reservation): Collection
    {
        return SerialNumber::with(['issuedLine:id,unit_cost', 'installationAsset:id,serial_number_id'])
            ->where('product_id', $reservation->product_id)->whereIn('status', ['installed', 'issued'])
            ->whereHas('issuedLine', fn (Builder $query) => $query->where('warehouse_id', $reservation->warehouse_id)
                ->whereIn('stock_movement_id', $this->movements($order, $reservation)->select('id')))
            ->get()->toBase();
    }

    /** @return list<array<string, mixed>> */
    private function serialLines(WorkOrder $order, StockReservation $reservation, float $quantity, ?string $input): array
    {
        $requested = array_values(array_unique(array_filter(array_map('trim', preg_split('/[\r\n,;]+/', $input ?? '')))));
        if ((float) count($requested) !== $quantity) {
            throw ValidationException::withMessages(['serials' => __('Provide one serial number per unit for :product.', ['product' => $reservation->product->name])]);
        }
        $available = $this->serials($order, $reservation)->keyBy('serial_number');
        foreach ($requested as $serial) {
            if (! $available->has($serial)) {
                throw ValidationException::withMessages(['serials' => __('Serial number :serial was not used with this material.', ['serial' => $serial])]);
            }
            if ($available[$serial]->installationAsset) {
                throw ValidationException::withMessages(['serials' => __('Serial number :serial is registered as equipment of the installation. Ask the office to remove it first.', ['serial' => $serial])]);
            }
        }

        return $available->only($requested)->groupBy(fn (SerialNumber $serial) => (string) $serial->issuedLine->unit_cost)
            ->map(fn (Collection $serials, string $cost) => ['product_id' => $reservation->product_id, 'quantity' => $serials->count(), 'unit_cost' => $cost === '' ? null : $cost, 'serials' => $serials->pluck('serial_number')->implode("\n")])
            ->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private function costLines(WorkOrder $order, StockReservation $reservation, float $quantity): array
    {
        $groups = StockMovementLine::whereIn('stock_movement_id', $this->movements($order, $reservation)->select('id'))
            ->where('warehouse_id', $reservation->warehouse_id)->where('product_id', $reservation->product_id)
            ->orderByDesc('id')->get()->groupBy(fn (StockMovementLine $line) => (string) $line->unit_cost);
        $lines = [];
        foreach ($groups as $cost => $rows) {
            $taken = round(min($quantity, -(float) $rows->sum('quantity')), 3);
            if ($taken > 0) {
                $lines[] = ['product_id' => $reservation->product_id, 'quantity' => $taken, 'unit_cost' => $cost === '' ? null : $cost];
                $quantity = round($quantity - $taken, 3);
            }
        }
        if ($quantity > 0) {
            throw ValidationException::withMessages(['quantity' => __('The returned quantity exceeds the quantity used in this work order.')]);
        }

        return $lines;
    }
}
