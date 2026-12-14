<?php

namespace App\Services\Inventory;

use App\Models\Product;
use App\Models\SerialNumber;
use App\Models\StockMovement;
use App\Models\StockMovementLine;
use App\Models\StockReservation;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Traslado de varias líneas entre almacenes. Las reservas de la instalación viajan con el material. */
class StockTransfers
{
    public function __construct(private StockLedger $ledger, private WarehouseAccess $access) {}

    /** @param  array{operation_key: string, source_warehouse_id: int, destination_warehouse_id: int, installation_id?: ?int, work_order_id?: ?int, notes?: ?string, lines: list<array{product_id: int, quantity: float|string, serials?: ?string}>}  $data */
    public function post(array $data, User $user): StockMovement
    {
        return DB::transaction(function () use ($data, $user): StockMovement {
            $ids = [$data['source_warehouse_id'], $data['destination_warehouse_id']];
            $warehouses = Warehouse::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $movement = ['type' => 'transfer', 'installation_id' => null, 'work_order_id' => null, ...$data];
            // Una repetición ya movió las reservas: el libro comprueba que sea la misma y la devuelve.
            if (StockMovement::where('operation_key', $data['operation_key'])->exists()) {
                return $this->ledger->post($movement, $user->id);
            }
            foreach (['source_warehouse_id', 'destination_warehouse_id'] as $field) {
                $warehouse = $warehouses[$data[$field]] ?? null;
                if (! $warehouse?->is_active || ! $warehouse->is_usable) {
                    throw ValidationException::withMessages([$field => __('Select an active and usable warehouse.')]);
                }
            }
            abort_unless($this->access->canTransfer($user, $warehouses[$ids[0]], $warehouses[$ids[1]]), 403, __('You can only move material between your van and a warehouse.'));

            $reservations = StockReservation::where('warehouse_id', $ids[0])->whereIn('product_id', array_column($data['lines'], 'product_id'))
                ->where('status', 'active')->orderBy('id')->lockForUpdate()->get();
            // Con orden viajan sus reservas y las de la instalación sin orden; las de otras órdenes siguen comprometidas.
            $own = $movement['installation_id']
                ? $reservations->where('installation_id', $movement['installation_id'])
                    ->filter(fn (StockReservation $row) => ! $movement['work_order_id'] || in_array($row->work_order_id, [$movement['work_order_id'], null], true))
                    ->sortBy(fn (StockReservation $row) => [$row->work_order_id === $movement['work_order_id'] ? 0 : 1, $row->id])
                : new Collection;
            $this->validateLines($data['lines'], $ids[0], $reservations->diff($own));

            $moved = [];
            foreach ($data['lines'] as $line) {
                array_push($moved, ...$this->release($own->where('product_id', $line['product_id']), (float) $line['quantity'], $ids[1]));
            }
            $posted = $this->ledger->post($movement, $user->id);
            foreach ($moved as $reservation) {
                StockReservation::create($reservation);
            }

            return $posted;
        });
    }

    /**
     * @param  list<array{product_id: int, quantity: float|string, serials?: ?string}>  $lines
     * @param  Collection<int, StockReservation>  $committed  reservas que no viajan con este traslado
     */
    private function validateLines(array $lines, int $sourceId, Collection $committed): void
    {
        $products = Product::whereIn('id', array_column($lines, 'product_id'))->get()->keyBy('id');
        $onHand = StockMovementLine::where('warehouse_id', $sourceId)->whereIn('product_id', $products->keys())
            ->groupBy('product_id')->selectRaw('product_id, sum(quantity) as total')->pluck('total', 'product_id');
        $errors = [];
        foreach ($lines as $index => $line) {
            $product = $products[$line['product_id']];
            $quantity = round((float) $line['quantity'], 3);
            $available = max(0, round((float) ($onHand[$product->id] ?? 0) - (float) $committed->where('product_id', $product->id)->sum(fn ($row) => (float) $row->quantity - (float) $row->consumed_quantity), 3));
            if ($quantity > $available + 0.0005) {
                $errors["lines.{$index}.quantity"] = __('Only :quantity of :product can be moved.', ['quantity' => $available, 'product' => $product->name]);
            }
            $serials = self::serials($line['serials'] ?? null);
            if (! $product->track_serials) {
                if ($serials !== []) {
                    $errors["lines.{$index}.serials"] = __(':product does not use serial numbers.', ['product' => $product->name]);
                }

                continue;
            }
            if (floor($quantity) !== $quantity) {
                $errors["lines.{$index}.quantity"] = __('Serialized products must use whole quantities.');
            } elseif (count(array_unique($serials)) !== (int) $quantity || count($serials) !== (int) $quantity) {
                $errors["lines.{$index}.serials"] = __('Provide one serial number per unit for :product.', ['product' => $product->name]);
            } else {
                $found = SerialNumber::where('product_id', $product->id)->where('warehouse_id', $sourceId)->where('status', 'available')->whereIn('serial_number', $serials)->pluck('serial_number')->all();
                if ($missing = array_diff($serials, $found)) {
                    $errors["lines.{$index}.serials"] = __('Serial number :serial is not available in the selected warehouse.', ['serial' => implode(', ', $missing)]);
                }
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Descuenta las reservas en el origen y devuelve las que hay que crear en el destino.
     *
     * @param  Collection<int, StockReservation>  $reservations
     * @return list<array<string, mixed>>
     */
    private function release(Collection $reservations, float $remaining, int $destinationId): array
    {
        $moved = [];
        foreach ($reservations as $reservation) {
            $quantity = round(min($remaining, (float) $reservation->quantity - (float) $reservation->consumed_quantity), 3);
            if ($quantity <= 0) {
                continue;
            }
            $left = round((float) $reservation->quantity - $quantity, 3);
            $reservation->update(['quantity' => $left, 'status' => $left <= (float) $reservation->consumed_quantity ? 'released' : 'active']);
            $moved[] = [...$reservation->only(['planning_scenario_request_id', 'sales_document_id', 'reserved_until', 'installation_id', 'work_order_id', 'product_id']), 'warehouse_id' => $destinationId, 'quantity' => $quantity, 'status' => 'active'];
            $remaining = round($remaining - $quantity, 3);
        }

        return $moved;
    }

    /** @return list<string> */
    private static function serials(?string $serials): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[\r\n,;]+/', $serials ?? ''))));
    }
}
