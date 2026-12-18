<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\StockReservation;
use App\Models\Warehouse;
use App\Models\WorkOrder;
use App\Services\Inventory\ProjectProcurement;
use App\Services\Inventory\StockAvailability;
use App\Services\Inventory\WorkOrderKitAllocator;
use App\Services\Inventory\WorkOrderMaterialConsumer;
use App\Services\Inventory\WorkOrderMaterialRemover;
use App\Services\Operations\FinancialClearanceGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class WorkOrderMaterialsController extends Controller
{
    public function reserveKit(Request $request, WorkOrder $workOrder, WorkOrderKitAllocator $allocator, FinancialClearanceGuard $financialClearance): RedirectResponse
    {
        $financialClearance->assertAllows($workOrder->loadMissing('installation')->installation, 'reserve');
        $created = $allocator->reserveAvailable($workOrder);

        return back()->with('toast', ['type' => 'success', 'message' => $created > 0
            ? __('Available kit materials reserved.')
            : __('No additional kit materials are currently available.')]);
    }

    public function procure(Request $request, WorkOrder $workOrder, ProjectProcurement $procurement): RedirectResponse
    {
        $data = $request->validate([
            'supplier_id' => ['required', Rule::exists('suppliers', 'id')->where('is_active', true)],
        ]);
        $document = $procurement->createRfq($workOrder, (int) $data['supplier_id'], $request->user()->id);

        return back()->with('toast', [
            'type' => 'success',
            'message' => __('Purchase request :number created.', ['number' => $document->number]),
        ]);
    }

    public function reserve(Request $request, WorkOrder $workOrder, FinancialClearanceGuard $financialClearance): RedirectResponse
    {
        $financialClearance->assertAllows($workOrder->loadMissing('installation')->installation, 'reserve');
        $data = $request->validate([
            'warehouse_id' => ['required', Rule::exists('warehouses', 'id')->where('is_usable', true)],
            'product_id' => ['required', Rule::exists('products', 'id')->where(fn ($query) => $query->where('track_stock', true)->where('is_active', true))],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'reserved_until' => ['nullable', 'date', 'after:now'],
        ]);

        DB::transaction(function () use ($data, $workOrder): void {
            Warehouse::query()->whereKey($data['warehouse_id'])->lockForUpdate()->firstOrFail();
            $product = Product::findOrFail($data['product_id']);
            if ($product->track_serials && floor((float) $data['quantity']) !== (float) $data['quantity']) {
                throw ValidationException::withMessages(['quantity' => __('Serialized products must be reserved in whole units.')]);
            }
            if (app(StockAvailability::class)->available((int) $data['warehouse_id'], (int) $data['product_id']) < (float) $data['quantity']) {
                throw ValidationException::withMessages(['quantity' => __('The requested quantity is not available.')]);
            }

            StockReservation::create([
                ...$data,
                'installation_id' => $workOrder->installation_id,
                'work_order_id' => $workOrder->id,
                'consumed_quantity' => 0,
                'status' => 'active',
            ]);
        });

        return back()->with('toast', ['type' => 'success', 'message' => __('Materials reserved for the work order.')]);
    }

    public function consume(Request $request, WorkOrder $workOrder, StockReservation $reservation, WorkOrderMaterialConsumer $consumer, FinancialClearanceGuard $financialClearance): RedirectResponse
    {
        $this->ensureAccess($request, $workOrder);
        $financialClearance->assertAllows($workOrder->loadMissing('installation')->installation, 'reserve');
        abort_unless($reservation->work_order_id === $workOrder->id, 422);
        $data = $request->validate([
            'operation_key' => ['nullable', 'uuid'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'serials' => ['nullable', 'string'],
        ]);

        $consumer->consume($workOrder, $reservation, (float) $data['quantity'], $data['serials'] ?? null, $request->user()->id, $data['operation_key'] ?? null);

        return back()->with('toast', ['type' => 'success', 'message' => __('Material consumption recorded.')]);
    }

    public function release(Request $request, WorkOrder $workOrder, StockReservation $reservation, WorkOrderMaterialRemover $remover): RedirectResponse
    {
        if ($request->user()->cannot('manage-catalog')) {
            abort_unless($request->user()->can('manage-operations'), 403);
            $this->ensureAccess($request, $workOrder);
        }
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $remover->release($workOrder, $reservation, $data['reason'] ?? null);

        return back()->with('toast', ['type' => 'success', 'message' => __('Material reservation released.')]);
    }

    public function giveBack(Request $request, WorkOrder $workOrder, StockReservation $reservation, WorkOrderMaterialRemover $remover): RedirectResponse
    {
        $this->ensureAccess($request, $workOrder);
        $data = $request->validate([
            'operation_key' => ['required', 'uuid'],
            'quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,3'],
            'serials' => ['nullable', 'string', 'max:10000'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        $remover->giveBack($workOrder, $reservation, (float) $data['quantity'], $data['serials'] ?? null, $data['reason'] ?? null, $request->user()->id, $data['operation_key']);

        return back()->with('toast', ['type' => 'success', 'message' => __('Material returned to the warehouse.')]);
    }

    private function ensureAccess(Request $request, WorkOrder $workOrder): void
    {
        if ($request->user()->hasRole('technician')) {
            abort_unless($workOrder->assigned_user_id === $request->user()->id, 403);
        }
    }
}
