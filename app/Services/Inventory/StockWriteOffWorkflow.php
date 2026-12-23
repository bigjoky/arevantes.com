<?php

namespace App\Services\Inventory;

use App\Models\Product;
use App\Models\PurchaseSetting;
use App\Models\StockWriteOff;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Supply\SupplyNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Damaged or lost material: quarantine first, then write off or release.
 *
 * Stock is moved through the immutable stock ledger. No journal entry is posted:
 * purchases are expensed on account 600 and the loss reaches the accounts through
 * the year-end inventory variation (ACC-PGC.04), which this register documents.
 */
class StockWriteOffWorkflow
{
    public function __construct(private readonly StockLedger $ledger, private readonly SupplyNumber $numbers) {}

    public function report(array $data, User $user): StockWriteOff
    {
        return DB::transaction(function () use ($data, $user) {
            $product = Product::findOrFail($data['product_id']);
            $origin = Warehouse::findOrFail($data['origin_warehouse_id']);
            $quarantine = $origin->is_usable ? Warehouse::find($data['quarantine_warehouse_id'] ?? null) : $origin;
            if (! $quarantine || $quarantine->is_usable || ! $quarantine->is_active) {
                throw ValidationException::withMessages(['quarantine_warehouse_id' => __('Select an active non-usable warehouse to keep the damaged material.')]);
            }
            $quantity = round((float) $data['quantity'], 3);
            $serials = $this->serials($data['serials'] ?? null);
            if ($product->track_serials && count($serials) !== (int) $quantity) {
                throw ValidationException::withMessages(['serials' => __('Provide one serial number per unit for :product.', ['product' => $product->name])]);
            }
            $unitCost = $product->cost_price !== null ? (float) $product->cost_price : null;
            $period = now()->format('Ym');
            $number = $this->numbers->next("stock_write_off:{$period}", "MERMA-{$period}-", 'stock_write_offs');

            $movement = $origin->is_usable
                ? $this->ledger->post([
                    'type' => 'quarantine',
                    'source_warehouse_id' => $origin->id,
                    'destination_warehouse_id' => $quarantine->id,
                    'installation_id' => $data['installation_id'] ?? null,
                    'material_condition' => 'damaged',
                    'reference' => $number,
                    'notes' => __('Damaged material moved to quarantine'),
                    'lines' => [['product_id' => $product->id, 'quantity' => $quantity, 'unit_cost' => $unitCost, 'serials' => implode("\n", $serials)]],
                ], $user->id)
                : null;
            if (! $origin->is_usable) {
                $this->assertAvailable($product, $quarantine, $quantity, $serials);
            }

            return StockWriteOff::create([
                'number' => $number,
                'product_id' => $product->id,
                'origin_warehouse_id' => $origin->id,
                'quarantine_warehouse_id' => $quarantine->id,
                'installation_id' => $data['installation_id'] ?? null,
                'quantity' => $quantity,
                'unit_cost' => $unitCost,
                'total_cost' => $unitCost === null ? null : round($unitCost * $quantity, 2),
                'serials' => $serials ?: null,
                'reason' => $data['reason'],
                'responsible_party' => $data['responsible_party'],
                'description' => $data['description'],
                'occurred_on' => $data['occurred_on'],
                'status' => 'quarantined',
                'reported_by' => $user->id,
                'quarantine_movement_id' => $movement?->id,
            ]);
        });
    }

    public function writeOff(StockWriteOff $writeOff, array $data, User $user): StockWriteOff
    {
        return DB::transaction(function () use ($writeOff, $data, $user) {
            $writeOff = StockWriteOff::lockForUpdate()->findOrFail($writeOff->id);
            $this->assertOpen($writeOff);
            if (! $writeOff->attachments()->where('kind', 'evidence')->exists()) {
                throw ValidationException::withMessages(['attachments' => __('Attach at least one photo or report as evidence before writing off the material.')]);
            }
            $approvalRequired = $this->requiresApproval($writeOff);
            if ($approvalRequired && ! $user->can('approve-stock-write-offs')) {
                abort(403, __('This write-off exceeds the approval threshold and must be approved by an authorized user.'));
            }
            $movement = $this->ledger->post([
                'type' => 'write_off',
                'warehouse_id' => $writeOff->quarantine_warehouse_id,
                'reference' => $writeOff->number,
                'notes' => __('Stock write-off :number', ['number' => $writeOff->number]),
                'lines' => [['product_id' => $writeOff->product_id, 'quantity' => (float) $writeOff->quantity, 'unit_cost' => $writeOff->unit_cost, 'serials' => implode("\n", $writeOff->serials ?? [])]],
            ], $user->id);
            $writeOff->update([
                'status' => 'written_off',
                'approval_required' => $approvalRequired,
                'approved_by' => $approvalRequired ? $user->id : null,
                'resolved_by' => $user->id,
                'resolved_at' => now(),
                'resolution_movement_id' => $movement->id,
                'disposal_reference' => $data['disposal_reference'] ?? null,
                'resolution_notes' => $data['resolution_notes'] ?? null,
            ]);

            return $writeOff;
        });
    }

    public function release(StockWriteOff $writeOff, array $data, User $user): StockWriteOff
    {
        return DB::transaction(function () use ($writeOff, $data, $user) {
            $writeOff = StockWriteOff::lockForUpdate()->findOrFail($writeOff->id);
            $this->assertOpen($writeOff);
            $destination = Warehouse::findOrFail($data['destination_warehouse_id']);
            $movement = $this->ledger->post([
                'type' => 'quarantine_release',
                'source_warehouse_id' => $writeOff->quarantine_warehouse_id,
                'destination_warehouse_id' => $destination->id,
                'material_condition' => 'usable',
                'reference' => $writeOff->number,
                'notes' => __('Material released from quarantine'),
                'lines' => [['product_id' => $writeOff->product_id, 'quantity' => (float) $writeOff->quantity, 'unit_cost' => $writeOff->unit_cost, 'serials' => implode("\n", $writeOff->serials ?? [])]],
            ], $user->id);
            $writeOff->update([
                'status' => 'released',
                'resolved_by' => $user->id,
                'resolved_at' => now(),
                'resolution_movement_id' => $movement->id,
                'resolution_warehouse_id' => $destination->id,
                'resolution_notes' => $data['resolution_notes'],
            ]);

            return $writeOff;
        });
    }

    public function requiresApproval(StockWriteOff $writeOff): bool
    {
        return (float) ($writeOff->total_cost ?? 0) > (float) PurchaseSetting::current()->write_off_approval_threshold;
    }

    private function assertOpen(StockWriteOff $writeOff): void
    {
        if ($writeOff->status !== 'quarantined') {
            throw ValidationException::withMessages(['status' => __('This write-off has already been resolved.')]);
        }
    }

    /** Material already returned to quarantine must still be there and not claimed by another open write-off. */
    private function assertAvailable(Product $product, Warehouse $warehouse, float $quantity, array $serials): void
    {
        $physical = (float) DB::table('stock_movement_lines')->where('warehouse_id', $warehouse->id)->where('product_id', $product->id)->sum('quantity');
        // PostgreSQL no admite FOR UPDATE con agregados: se bloquean las filas y se suman aquí.
        $claimed = (float) StockWriteOff::where('quarantine_warehouse_id', $warehouse->id)->where('product_id', $product->id)->where('status', 'quarantined')->lockForUpdate()->get(['id', 'quantity'])->sum('quantity');
        if ($quantity > $physical - $claimed + 0.0005) {
            throw ValidationException::withMessages(['quantity' => __('The quarantine warehouse does not hold enough unassigned units of :product.', ['product' => $product->name])]);
        }
        $claimedSerials = StockWriteOff::where('product_id', $product->id)->where('status', 'quarantined')->pluck('serials')->flatten()->filter()->all();
        foreach ($serials as $serial) {
            $inWarehouse = DB::table('serial_numbers')->where('product_id', $product->id)->where('warehouse_id', $warehouse->id)->where('serial_number', $serial)->where('status', 'available')->exists();
            if (! $inWarehouse || in_array($serial, $claimedSerials, true)) {
                throw ValidationException::withMessages(['serials' => __('Serial number :serial is not available in the selected warehouse.', ['serial' => $serial])]);
            }
        }
    }

    /** @return list<string> */
    private function serials(?string $value): array
    {
        return array_values(array_unique(array_filter(array_map('trim', preg_split('/[\r\n,;]+/', $value ?? '')))));
    }
}
