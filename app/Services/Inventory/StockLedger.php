<?php

namespace App\Services\Inventory;

use App\Models\Product;
use App\Models\SerialNumber;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\StockMovementLine;
use App\Models\StockReservation;
use App\Models\Warehouse;
use App\Services\Supply\SupplyNumber;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockLedger
{
    /** Movements that leave one warehouse and enter another. */
    private const TRANSFER_TYPES = ['transfer', 'delivery', 'internal_return', 'quarantine', 'quarantine_release'];

    public function __construct(private readonly SupplyNumber $numbers) {}

    public function post(array $data, int $userId): StockMovement
    {
        return DB::transaction(function () use ($data, $userId) {
            // Serialize each transport/consumption on its real origin, including retries.
            if (! empty($data['source_movement_id'])) {
                StockMovement::whereKey($data['source_movement_id'])->lockForUpdate()->firstOrFail();
            }
            if (! empty($data['operation_key'])) {
                $existing = StockMovement::where('operation_key', $data['operation_key'])->first();
                if ($existing) {
                    abort_unless($existing->created_by === $userId && $existing->installation_id === ($data['installation_id'] ?? null) && $existing->type === $data['type'] && $existing->operation_hash === SupplyOperationFingerprint::for($data), 409);

                    return $existing;
                }
            }
            // Material de una orden que vuelve al almacén: una salida en positivo.
            $returned = $data['type'] === 'issue' && ($data['returned'] ?? false);
            if (in_array($data['type'], self::TRANSFER_TYPES, true)) {
                abort_if($data['source_warehouse_id'] === $data['destination_warehouse_id'], 422);
            }
            $balances = $this->lockBalances($data);
            $date = now()->format('Ymd');
            $number = $this->numbers->next("stock_movement:{$date}", "MOV-{$date}-", 'stock_movements');
            $movement = StockMovement::create(['operation_key' => $data['operation_key'] ?? null, 'operation_hash' => ! empty($data['operation_key']) ? SupplyOperationFingerprint::for($data) : null, 'material_condition' => $data['material_condition'] ?? null, 'source_movement_id' => $data['source_movement_id'] ?? null, 'stock_reservation_id' => $data['stock_reservation_id'] ?? null, 'recipient_id' => $data['recipient_id'] ?? null, 'created_by' => $userId, 'sales_document_id' => $data['sales_document_id'] ?? null, 'purchase_document_id' => $data['purchase_document_id'] ?? null, 'installation_id' => $data['installation_id'] ?? null, 'work_order_id' => $data['work_order_id'] ?? null, 'number' => $number, 'type' => $data['type'], 'reference' => $data['reference'] ?? null, 'notes' => $data['notes'] ?? null, 'posted_at' => now()]);
            foreach ($data['lines'] as $input) {
                $product = Product::findOrFail($input['product_id']);
                if (! $product->track_stock) {
                    throw ValidationException::withMessages(['lines' => __(':product does not track stock.', ['product' => $product->name])]);
                }
                $quantity = abs((float) $input['quantity']);
                $serials = array_values(array_filter(array_map('trim', preg_split('/[\r\n,;]+/', $input['serials'] ?? ''))));
                if ($product->track_serials && floor($quantity) !== $quantity) {
                    throw ValidationException::withMessages(['lines' => __('Serialized products must use whole quantities.')]);
                }
                if ($product->track_serials && count($serials) !== (int) $quantity) {
                    throw ValidationException::withMessages(['lines' => __('Provide one serial number per unit for :product.', ['product' => $product->name])]);
                }

                if (in_array($data['type'], self::TRANSFER_TYPES, true)) {
                    $this->line($movement, $data['source_warehouse_id'], $product->id, -$quantity, $input['unit_cost'] ?? null);
                    $this->applyBalance($balances[$this->balanceKey($data['source_warehouse_id'], $product->id)], -$quantity);
                    $this->line($movement, $data['destination_warehouse_id'], $product->id, $quantity, $input['unit_cost'] ?? null);
                    $this->applyBalance($balances[$this->balanceKey($data['destination_warehouse_id'], $product->id)], $quantity);
                    $this->transferSerials($movement, $product->id, $data['source_warehouse_id'], $data['destination_warehouse_id'], $serials);
                } else {
                    $signed = match ($data['type']) {
                        'receipt' => $quantity,
                        'issue' => $returned ? $quantity : -$quantity,
                        'write_off' => -$quantity,
                        default => (float) $input['quantity'],
                    };
                    $line = $this->line($movement, $data['warehouse_id'], $product->id, $signed, $input['unit_cost'] ?? null);
                    $this->applyBalance(
                        $balances[$this->balanceKey($data['warehouse_id'], $product->id)],
                        $signed,
                        $data['installation_id'] ?? null,
                        $data['reservation_sales_document_id'] ?? null,
                    );
                    if ($signed < 0) {
                        if ($data['type'] === 'write_off') {
                            $this->writeOffSerials($movement, $product->id, $data['warehouse_id'], $serials, $line);
                        } elseif ($data['type'] === 'purchase_return') {
                            $this->returnSerials($movement, $product->id, $data['warehouse_id'], $serials, $line);
                        } elseif ($data['type'] === 'adjustment' && $product->track_serials) {
                            $this->markMissingSerials($movement, $product->id, $data['warehouse_id'], $serials, $line);
                        } else {
                            $this->issueSerials($movement, $product->id, $data['warehouse_id'], $serials, $line, $data['installation_id'] ?? null);
                        }
                    }
                    if ($signed > 0 && $product->track_serials && $returned) {
                        $this->restoreSerials($movement, $product->id, $data['warehouse_id'], $serials);
                    } elseif ($signed > 0 && $product->track_serials) {
                        $this->receiveSerials($movement, $product->id, $data['warehouse_id'], $serials, $line);
                    }
                }
            }

            return $movement;
        });
    }

    private function line(StockMovement $movement, int $warehouseId, int $productId, float $quantity, mixed $cost): StockMovementLine
    {
        return $movement->lines()->create(['warehouse_id' => $warehouseId, 'product_id' => $productId, 'quantity' => $quantity, 'unit_cost' => $cost]);
    }

    /** @return Collection<string, StockBalance> */
    private function lockBalances(array $data): Collection
    {
        $warehouseIds = in_array($data['type'], self::TRANSFER_TYPES, true) ? [$data['source_warehouse_id'], $data['destination_warehouse_id']] : [$data['warehouse_id']];
        $warehouses = Warehouse::whereIn('id', $warehouseIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $source = $data['source_warehouse_id'] ?? $data['warehouse_id'] ?? null;
        if (in_array($data['type'], ['issue', 'transfer', 'delivery'], true) && ! ($data['returned'] ?? false) && ! $warehouses[$source]->is_usable) {
            throw ValidationException::withMessages(['lines' => __('Quarantined material cannot be delivered or consumed.')]);
        }
        if ($data['type'] === 'quarantine' && ($warehouses[$data['destination_warehouse_id']]->is_usable || ! $warehouses[$source]->is_usable)) {
            throw ValidationException::withMessages(['lines' => __('Quarantine moves material from a usable warehouse to a non-usable one.')]);
        }
        if ($data['type'] === 'quarantine_release' && ($warehouses[$source]->is_usable || ! $warehouses[$data['destination_warehouse_id']]->is_usable)) {
            throw ValidationException::withMessages(['lines' => __('Released material must leave quarantine for a usable warehouse.')]);
        }
        if ($data['type'] === 'write_off' && $warehouses[$source]->is_usable) {
            throw ValidationException::withMessages(['lines' => __('Only quarantined material can be written off.')]);
        }
        $positions = collect($data['lines'])->flatMap(function (array $line) use ($data): array {
            $warehouseIds = in_array($data['type'], self::TRANSFER_TYPES, true)
                ? [$data['source_warehouse_id'], $data['destination_warehouse_id']]
                : [$data['warehouse_id']];

            return collect($warehouseIds)->map(fn (int $warehouseId) => [
                'warehouse_id' => $warehouseId,
                'product_id' => (int) $line['product_id'],
            ])->all();
        })->unique(fn (array $position) => $this->balanceKey($position['warehouse_id'], $position['product_id']))
            ->sortBy(fn (array $position) => sprintf('%020d:%020d', $position['warehouse_id'], $position['product_id']));

        return $positions->mapWithKeys(function (array $position): array {
            $ledgerQuantity = (float) StockMovementLine::where('warehouse_id', $position['warehouse_id'])
                ->where('product_id', $position['product_id'])
                ->sum('quantity');
            StockBalance::query()->insertOrIgnore([
                ...$position,
                'quantity' => $ledgerQuantity,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $balance = StockBalance::where('warehouse_id', $position['warehouse_id'])
                ->where('product_id', $position['product_id'])
                ->lockForUpdate()
                ->firstOrFail();

            $ledgerQuantity = (float) StockMovementLine::where('warehouse_id', $position['warehouse_id'])
                ->where('product_id', $position['product_id'])
                ->sum('quantity');
            if (abs((float) $balance->quantity - $ledgerQuantity) > 0.0005) {
                $balance->update(['quantity' => $ledgerQuantity]);
            }

            return [$this->balanceKey($position['warehouse_id'], $position['product_id']) => $balance];
        });
    }

    private function applyBalance(StockBalance $balance, float $quantity, ?int $installationId = null, ?int $salesDocumentId = null): void
    {
        $newQuantity = round((float) $balance->quantity + $quantity, 3);
        $reserved = StockReservation::where('warehouse_id', $balance->warehouse_id)->where('product_id', $balance->product_id)->where('status', 'active')->get()
            ->reject(fn ($reservation) => ($salesDocumentId && $reservation->sales_document_id === $salesDocumentId)
                || (! $reservation->sales_document_id && $installationId && $reservation->installation_id === $installationId))
            ->sum(fn ($reservation) => (float) $reservation->quantity - (float) $reservation->consumed_quantity);
        if ($quantity < 0 && $newQuantity - $reserved < -0.0005) {
            throw ValidationException::withMessages(['lines' => __('Insufficient available stock for this movement.')]);
        }

        $balance->update(['quantity' => $newQuantity]);
    }

    private function balanceKey(int $warehouseId, int $productId): string
    {
        return "{$warehouseId}:{$productId}";
    }

    private function receiveSerials(StockMovement $movement, int $productId, int $warehouseId, array $serials, StockMovementLine $line): void
    {
        foreach ($serials as $serial) {
            $existing = SerialNumber::where('serial_number', $serial)->first();
            if ($existing) {
                if ($existing->product_id !== $productId || $existing->status !== 'missing') {
                    throw ValidationException::withMessages(['lines' => __('Serial number :serial is already registered and cannot be received.', ['serial' => $serial])]);
                }
                $existing->update(['origin_purchase_document_id' => $existing->origin_purchase_document_id ?? $movement->purchase_document_id, 'warehouse_id' => $warehouseId, 'installation_id' => null, 'received_line_id' => $line->id, 'issued_line_id' => null, 'status' => 'available', 'received_at' => now(), 'issued_at' => null]);
                $this->recordSerialEvent($existing, $movement, 'recovered', null, $warehouseId);

                continue;
            }
            $item = SerialNumber::create(['product_id' => $productId, 'origin_purchase_document_id' => $movement->purchase_document_id, 'warehouse_id' => $warehouseId, 'received_line_id' => $line->id, 'serial_number' => $serial, 'status' => 'available', 'received_at' => now()]);
            $this->recordSerialEvent($item, $movement, 'received', null, $warehouseId);
        }
    }

    private function markMissingSerials(StockMovement $movement, int $productId, int $warehouseId, array $serials, StockMovementLine $line): void
    {
        foreach ($serials as $serial) {
            $item = SerialNumber::where('product_id', $productId)->where('warehouse_id', $warehouseId)->where('serial_number', $serial)->where('status', 'available')->first();
            if (! $item) {
                throw ValidationException::withMessages(['lines' => __('Serial number :serial is not available for the stock-count adjustment.', ['serial' => $serial])]);
            }
            $item->update(['warehouse_id' => null, 'issued_line_id' => $line->id, 'status' => 'missing', 'issued_at' => now()]);
            $this->recordSerialEvent($item, $movement, 'missing', $warehouseId);
        }
    }

    private function writeOffSerials(StockMovement $movement, int $productId, int $warehouseId, array $serials, StockMovementLine $line): void
    {
        foreach ($serials as $serial) {
            $item = SerialNumber::where('product_id', $productId)->where('warehouse_id', $warehouseId)->where('serial_number', $serial)->where('status', 'available')->first();
            if (! $item) {
                throw ValidationException::withMessages(['lines' => __('Serial number :serial is not available in the selected warehouse.', ['serial' => $serial])]);
            }
            $item->update(['warehouse_id' => null, 'issued_line_id' => $line->id, 'status' => 'written_off', 'issued_at' => now()]);
            $this->recordSerialEvent($item, $movement, 'written_off', $warehouseId);
        }
    }

    private function issueSerials(StockMovement $movement, int $productId, int $warehouseId, array $serials, StockMovementLine $line, ?int $installationId): void
    {
        foreach ($serials as $serial) {
            $item = SerialNumber::where('product_id', $productId)->where('warehouse_id', $warehouseId)->where('serial_number', $serial)->where('status', 'available')->first();
            if (! $item) {
                throw ValidationException::withMessages(['lines' => __('Serial number :serial is not available in the selected warehouse.', ['serial' => $serial])]);
            } $item->update(['warehouse_id' => null, 'installation_id' => $installationId, 'issued_line_id' => $line->id, 'status' => $installationId ? 'installed' : 'issued', 'issued_at' => now()]);
            $this->recordSerialEvent($item, $movement, $installationId ? 'installed' : 'issued', $warehouseId, null, $installationId);
        }
    }

    private function restoreSerials(StockMovement $movement, int $productId, int $warehouseId, array $serials): void
    {
        foreach ($serials as $serial) {
            $item = SerialNumber::where('product_id', $productId)->where('serial_number', $serial)->whereIn('status', ['installed', 'issued'])->first();
            if (! $item) {
                throw ValidationException::withMessages(['lines' => __('Serial number :serial was not used with this material.', ['serial' => $serial])]);
            }
            $installationId = $item->installation_id;
            $item->update(['warehouse_id' => $warehouseId, 'installation_id' => null, 'issued_line_id' => null, 'status' => 'available', 'issued_at' => null]);
            $this->recordSerialEvent($item, $movement, 'restocked', null, $warehouseId, $installationId);
        }
    }

    private function returnSerials(StockMovement $movement, int $productId, int $warehouseId, array $serials, StockMovementLine $line): void
    {
        if (! $movement->purchase_document_id) {
            throw ValidationException::withMessages(['lines' => __('A purchase order is required to return serialized stock.')]);
        }

        foreach ($serials as $serial) {
            $item = SerialNumber::where('product_id', $productId)
                ->where('origin_purchase_document_id', $movement->purchase_document_id)
                ->where('warehouse_id', $warehouseId)
                ->where('serial_number', $serial)
                ->where('status', 'available')
                ->first();
            if (! $item) {
                throw ValidationException::withMessages(['lines' => __('Serial number :serial is not available for return against this purchase order.', ['serial' => $serial])]);
            }
            $item->update(['warehouse_id' => null, 'issued_line_id' => $line->id, 'status' => 'returned', 'issued_at' => now()]);
            $this->recordSerialEvent($item, $movement, 'returned', $warehouseId);
        }
    }

    private function transferSerials(StockMovement $movement, int $productId, int $source, int $destination, array $serials): void
    {
        foreach ($serials as $serial) {
            $item = SerialNumber::where('product_id', $productId)->where('warehouse_id', $source)->where('serial_number', $serial)->where('status', 'available')->first();
            if (! $item) {
                throw ValidationException::withMessages(['lines' => __('Serial number :serial is not available in the selected warehouse.', ['serial' => $serial])]);
            }
            $item->update(['warehouse_id' => $destination]);
            $this->recordSerialEvent($item, $movement, 'transferred', $source, $destination);
        }
    }

    private function recordSerialEvent(SerialNumber $serial, StockMovement $movement, string $type, ?int $fromWarehouseId = null, ?int $toWarehouseId = null, ?int $installationId = null): void
    {
        $serial->events()->create([
            'stock_movement_id' => $movement->id,
            'from_warehouse_id' => $fromWarehouseId,
            'to_warehouse_id' => $toWarehouseId,
            'installation_id' => $installationId,
            'event_type' => $type,
            'occurred_at' => $movement->posted_at,
        ]);
    }
}
