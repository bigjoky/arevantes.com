<?php

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\StockLoss;
use App\Models\WorkOrder;
use App\Rules\SafeUpload;
use App\Services\Inventory\StockLosses;
use App\Services\Mobile\MobileInstallationAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Mermas y roturas comunicadas por el usuario; la oficina las confirma. */
class StockLossController extends Controller
{
    private const RELATIONS = ['product:id,sku,name', 'warehouse:id,code,name', 'workOrder:id,number'];

    public function __construct(private StockLosses $losses) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'cursor' => ['nullable', 'string', 'max:2048'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $page = StockLoss::with(self::RELATIONS)->where('user_id', $request->user()->id)
            ->orderByDesc('created_at')->orderByDesc('id')
            ->cursorPaginate($data['limit'] ?? 30, ['*'], 'cursor', $data['cursor'] ?? null);

        return response()->json([
            'data' => collect($page->items())->map(fn (StockLoss $loss) => $this->present($loss))->all(),
            'next_cursor' => $page->nextCursor()?->encode(),
        ]);
    }

    public function show(Request $request, StockLoss $loss): JsonResponse
    {
        abort_unless($loss->user_id === $request->user()->id, 404);

        return response()->json(['data' => $this->present($loss)]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('is_usable', true)->where('is_active', true)],
            'product_id' => ['required', 'integer', Rule::exists('products', 'id')->where('track_stock', true)->where('is_active', true)],
            'quantity' => ['required', 'numeric', 'decimal:0,3', 'gt:0', 'max:999999'],
            'reason' => ['required', Rule::in(StockLoss::REASONS)],
            'notes' => ['nullable', 'string', 'max:2000'],
            'serials' => ['nullable', 'string', 'max:10000'],
            'work_order_id' => ['nullable', 'integer'],
            'photo' => ['nullable', 'file', new SafeUpload(['jpg', 'jpeg', 'png'], 10240)],
        ]);
        unset($data['photo']);
        $user = $request->user();
        if ($data['work_order_id'] ?? null) {
            $visible = MobileInstallationAccess::withConfirmedSchedule(WorkOrder::query())->whereKey($data['work_order_id'])
                ->when($user->hasRole('technician'), fn ($query) => $query->where('assigned_user_id', $user->id))->exists();
            if (! $visible) {
                throw ValidationException::withMessages(['work_order_id' => __('You cannot use this work order.')]);
            }
        }
        $data['serials'] = $this->serials(Product::findOrFail($data['product_id']), (float) $data['quantity'], $data['serials'] ?? null);

        return response()->json(['data' => $this->present($this->losses->submit($user, $data, $request->file('photo')))], 201);
    }

    public function cancel(Request $request, StockLoss $loss): JsonResponse
    {
        abort_unless($loss->user_id === $request->user()->id, 404);

        return response()->json(['data' => $this->present($this->losses->cancel($loss))]);
    }

    private function serials(Product $product, float $quantity, ?string $input): ?string
    {
        if (! $product->track_serials) {
            return null;
        }
        if (floor($quantity) !== $quantity) {
            throw ValidationException::withMessages(['quantity' => __('Serialized products must use whole quantities.')]);
        }
        $serials = array_values(array_unique(array_filter(array_map('trim', preg_split('/[\r\n,;]+/', (string) $input)))));
        if (count($serials) !== (int) $quantity) {
            throw ValidationException::withMessages(['serials' => __('Provide one serial number per unit for :product.', ['product' => $product->name])]);
        }

        return implode("\n", $serials);
    }

    /** @return array<string, mixed> */
    private function present(StockLoss $loss): array
    {
        $loss->loadMissing(self::RELATIONS);

        return [
            'id' => $loss->id,
            'product' => $loss->product->only(['id', 'sku', 'name']),
            'warehouse' => $loss->warehouse->only(['id', 'code', 'name']),
            'work_order' => $loss->workOrder?->only(['id', 'number']),
            'quantity' => (float) $loss->quantity,
            'reason' => $loss->reason,
            'notes' => $loss->notes,
            'serials' => $loss->serials ? explode("\n", $loss->serials) : [],
            'has_photo' => $loss->photo_path !== null,
            'status' => $loss->status,
            'decision_notes' => $loss->decision_notes,
            'can_cancel' => $loss->status === 'pending',
            'created_at' => $loss->created_at->toIso8601String(),
        ];
    }
}
