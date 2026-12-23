<?php

namespace App\Http\Controllers;

use App\Models\Installation;
use App\Models\Product;
use App\Models\StockMovementLine;
use App\Models\StockReservation;
use App\Models\Warehouse;
use App\Models\WorkOrder;
use App\Services\Inventory\ProjectProcurement;
use App\Services\Inventory\WorkOrderKitAllocator;
use App\Services\Inventory\WorkOrderMaterialConsumer;
use App\Services\Inventory\WorkOrderMaterialRemover;
use App\Services\Operations\FinancialClearanceGuard;
use App\Services\Security\AssignedRecordAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class WorkOrderMaterialsController extends Controller
{
    public function reserveKit(Request $request, WorkOrder $workOrder, WorkOrderKitAllocator $allocator, FinancialClearanceGuard $financialClearance): RedirectResponse
    {
        $this->ensureAccess($request, $workOrder);
        $created = DB::transaction(function () use ($request, $workOrder, $allocator, $financialClearance): int {
            $installation = Installation::query()->whereKey($workOrder->installation_id);
            (DB::getDriverName() === 'pgsql' ? $installation->lock('for no key update') : $installation->lockForUpdate())->firstOrFail();
            Warehouse::query()->where('is_active', true)->where('is_usable', true)->orderBy('id')->lockForUpdate()->get(['id']);
            $locked = WorkOrder::query()->lockForUpdate()->findOrFail($workOrder->id);
            abort_unless($locked->installation_id === $workOrder->installation_id, 409);
            $this->ensureAccess($request, $locked);
            $financialClearance->assertAllows($locked->loadMissing('installation')->installation, 'reserve');

            return $allocator->reserveAvailable($locked);
        });

        return back()->with('toast', ['type' => 'success', 'message' => $created > 0
            ? __('Available kit materials reserved.')
            : __('No additional kit materials are currently available.')]);
    }

    public function procure(Request $request, WorkOrder $workOrder, ProjectProcurement $procurement): RedirectResponse
    {
        app(AssignedRecordAccess::class)->authorizeWorkOrder($request->user(), $workOrder);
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
        $this->ensureAccess($request, $workOrder);
        $data = $request->validate([
            'warehouse_id' => ['required', Rule::exists('warehouses', 'id')->where('is_usable', true)],
            'product_id' => ['required', Rule::exists('products', 'id')->where(fn ($query) => $query->where('track_stock', true)->where('is_active', true))],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'reserved_until' => ['nullable', 'date', 'after:now'],
        ]);

        DB::transaction(function () use ($data, $workOrder, $request, $financialClearance): void {
            $installation = Installation::query()->whereKey($workOrder->installation_id);
            (DB::getDriverName() === 'pgsql' ? $installation->lock('for no key update') : $installation->lockForUpdate())->firstOrFail();
            Warehouse::query()->whereKey($data['warehouse_id'])->lockForUpdate()->firstOrFail();
            $locked = WorkOrder::query()->lockForUpdate()->findOrFail($workOrder->id);
            abort_unless($locked->installation_id === $workOrder->installation_id, 409);
            $this->ensureAccess($request, $locked);
            $financialClearance->assertAllows($locked->loadMissing('installation')->installation, 'reserve');
            $product = Product::findOrFail($data['product_id']);
            if ($product->track_serials && floor((float) $data['quantity']) !== (float) $data['quantity']) {
                throw ValidationException::withMessages(['quantity' => __('Serialized products must be reserved in whole units.')]);
            }
            $onHand = (float) StockMovementLine::where('warehouse_id', $data['warehouse_id'])->where('product_id', $data['product_id'])->sum('quantity');
            $reserved = (float) StockReservation::where('warehouse_id', $data['warehouse_id'])->where('product_id', $data['product_id'])->where('status', 'active')->selectRaw('coalesce(sum(quantity - consumed_quantity), 0) total')->value('total');
            if ($onHand - $reserved < (float) $data['quantity']) {
                throw ValidationException::withMessages(['quantity' => __('The requested quantity is not available.')]);
            }

            StockReservation::create([
                ...$data,
                'installation_id' => $locked->installation_id,
                'work_order_id' => $locked->id,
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

        DB::transaction(function () use ($request, $workOrder, $reservation, $consumer, $data, $financialClearance): void {
            $installation = Installation::query()->whereKey($workOrder->installation_id);
            (DB::getDriverName() === 'pgsql' ? $installation->lock('for no key update') : $installation->lockForUpdate())->firstOrFail();
            Warehouse::query()->whereKey($reservation->warehouse_id)->lockForUpdate()->firstOrFail();
            $query = WorkOrder::query();
            $locked = (DB::getDriverName() === 'pgsql' ? $query->lock('for no key update') : $query->lockForUpdate())->findOrFail($workOrder->id);
            abort_unless($locked->installation_id === $workOrder->installation_id, 409);
            $this->ensureAccess($request, $locked);
            $financialClearance->assertAllows($locked->loadMissing('installation')->installation, 'reserve');
            $consumer->consume($locked, $reservation, (float) $data['quantity'], $data['serials'] ?? null, $request->user()->id, $data['operation_key'] ?? null);
        });

        return back()->with('toast', ['type' => 'success', 'message' => __('Material consumption recorded.')]);
    }

    public function release(Request $request, WorkOrder $workOrder, StockReservation $reservation, WorkOrderMaterialRemover $remover): RedirectResponse
    {
        $office = $request->user()->can('manage-catalog');
        abort_unless($office || $request->user()->can('manage-operations'), 403);
        $authorize = fn (WorkOrder $order) => $office
            ? app(AssignedRecordAccess::class)->authorizeWorkOrder($request->user(), $order)
            : $this->ensureAccess($request, $order);
        $authorize($workOrder);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $remover->release($workOrder, $reservation, $data['reason'] ?? null, $authorize, $office);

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
        $remover->giveBack($workOrder, $reservation, (float) $data['quantity'], $data['serials'] ?? null, $data['reason'] ?? null, $request->user()->id, fn (WorkOrder $order) => $this->ensureAccess($request, $order), $data['operation_key']);

        return back()->with('toast', ['type' => 'success', 'message' => __('Material returned to the warehouse.')]);
    }

    private function ensureAccess(Request $request, WorkOrder $workOrder): void
    {
        if (! $request->user()->hasRole('admin')) {
            abort_unless($workOrder->assigned_user_id === $request->user()->id, 403);
        }
    }
}
