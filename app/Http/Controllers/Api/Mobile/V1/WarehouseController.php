<?php

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\Inventory\StockTransferPresenter;
use App\Services\Inventory\StockTransfers;
use App\Services\Inventory\WarehouseAccess;
use App\Services\Inventory\WarehouseStock;
use App\Services\Mobile\MobileWorkContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Almacenes y furgonetas, su contenido y los traslados entre ellos (can:manage-operations). */
class WarehouseController extends Controller
{
    public function __construct(private WarehouseAccess $access) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $ownVan = $this->access->ownVan($user);
        $warehouses = Warehouse::with(['responsible:id,name', 'vehicle:id,name,registration'])->where('is_active', true)->orderByDesc('is_default')->orderBy('name')->get()
            ->sortByDesc(fn (Warehouse $warehouse) => $warehouse->isVanOf($user))->values();

        return response()->json([
            'data' => $warehouses->map(function (Warehouse $warehouse) use ($user, $ownVan): array {
                $usable = $this->access->canUse($user, $warehouse, $ownVan);

                return [
                    ...$warehouse->only(['id', 'code', 'name', 'kind', 'is_default', 'is_usable']),
                    'is_mine' => $warehouse->isVanOf($user),
                    'responsible' => $warehouse->responsible?->only(['id', 'name']),
                    'vehicle' => $warehouse->vehicle?->only(['id', 'name', 'registration']),
                    'can_transfer_from' => $usable,
                    'can_transfer_to' => $usable,
                ];
            })->all(),
            'meta' => ['can_link_barcodes' => Gate::allows('manage-catalog'), 'can_transfer_any' => Gate::allows('manage-catalog')],
        ]);
    }

    public function stock(Request $request, Warehouse $warehouse, WarehouseStock $stock): JsonResponse
    {
        abort_unless($warehouse->is_active, 404);
        $data = $request->validate(['q' => ['nullable', 'string', 'max:120'], 'limit' => ['nullable', 'integer', 'min:1', 'max:500']]);

        return response()->json($stock->list($warehouse, $request->user(), $data['q'] ?? null, (int) ($data['limit'] ?? 200)));
    }

    public function transfers(Request $request): JsonResponse
    {
        $data = $request->validate(['warehouse_id' => ['nullable', 'integer'], 'limit' => ['nullable', 'integer', 'min:1', 'max:100']]);
        $user = $request->user();
        $all = Gate::allows('manage-catalog');
        $vanId = $all ? null : $this->access->ownVan($user)?->id;
        $movements = StockMovement::where('type', 'transfer')
            ->when(! $all, fn ($query) => $query->where(fn ($own) => $own->where('created_by', $user->id)
                ->when($vanId, fn ($own) => $own->orWhereHas('lines', fn ($lines) => $lines->where('warehouse_id', $vanId)))))
            ->when($data['warehouse_id'] ?? null, fn ($query, $id) => $query->whereHas('lines', fn ($lines) => $lines->where('warehouse_id', $id)))
            ->latest('posted_at')->latest('id')->limit((int) ($data['limit'] ?? 30))->get();

        return response()->json(['data' => StockTransferPresenter::many($movements)]);
    }

    public function transfer(Request $request, StockTransfers $transfers, MobileWorkContext $context): JsonResponse
    {
        $data = $request->validate([
            'source_warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'destination_warehouse_id' => ['required', 'integer', 'different:source_warehouse_id', 'exists:warehouses,id'],
            'installation_id' => ['nullable', 'integer'],
            'work_order_id' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*' => ['array:product_id,quantity,serials'],
            'lines.*.product_id' => ['required', 'integer', 'distinct', Rule::exists('products', 'id')->where('track_stock', true)],
            'lines.*.quantity' => ['required', 'numeric', 'decimal:0,3', 'gt:0', 'max:999999'],
            'lines.*.serials' => ['nullable', 'string', 'max:20000'],
        ]);
        foreach (['source_warehouse_id', 'destination_warehouse_id', 'installation_id', 'work_order_id'] as $field) {
            $data[$field] = isset($data[$field]) ? (int) $data[$field] : null;
        }
        $movement = $transfers->post([...$context->resolve($request->user(), $data), 'operation_key' => strtolower($request->header('Idempotency-Key'))], $request->user());

        return response()->json(['data' => StockTransferPresenter::many(collect([$movement]))[0]], 201);
    }
}
