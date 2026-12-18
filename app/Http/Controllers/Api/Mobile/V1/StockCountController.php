<?php

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Models\StockCount;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\StockCountPresenter;
use App\Services\Inventory\StockCounts;
use App\Services\Inventory\StockCountSchedule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Recuentos cortos de existencias (can:manage-operations). Los completos de la web no salen aquí. */
class StockCountController extends Controller
{
    public function __construct(private StockCounts $counts, private StockCountPresenter $presenter) {}

    public function index(Request $request, StockCountSchedule $schedule): JsonResponse
    {
        $data = $request->validate([
            'scope' => ['nullable', Rule::in(['mine', 'review'])],
            'status' => ['nullable', Rule::in(StockCount::STATUSES)],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $user = $request->user();
        $office = Gate::allows('manage-catalog');
        $review = ($data['scope'] ?? 'mine') === 'review';
        abort_if($review && ! $office, 403);
        $query = $review ? StockCount::whereNotNull('origin')->where('status', 'review') : $this->mine($user, $office);
        $counts = $query->with(StockCountPresenter::RELATIONS)->when($data['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->orderByRaw("case when status in ('pending', 'recount') then 0 else 1 end")->latest()->latest('id')->limit((int) ($data['limit'] ?? 50))->get();

        return response()->json([
            'data' => $counts->map(fn (StockCount $count) => $this->presenter->summary($count, $user))->all(),
            'meta' => ['can_review' => $office, 'schedule' => $schedule->for($user)],
        ]);
    }

    public function show(Request $request, StockCount $count): JsonResponse
    {
        $this->authorizeCount($request->user(), $count);

        return response()->json(['data' => $this->presenter->detail($count, $request->user())]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'product_ids' => ['nullable', 'array', 'min:1', 'max:'.StockCounts::MAX_PRODUCTS],
            'product_ids.*' => ['integer', 'distinct', Rule::exists('products', 'id')->where('track_stock', true)],
        ]);
        $warehouse = Warehouse::findOrFail($data['warehouse_id']);
        abort_unless($warehouse->isVanOf($request->user()) || Gate::allows('manage-catalog'), 403);
        $count = $this->counts->start($request->user(), $warehouse, isset($data['product_ids']) ? array_map(intval(...), $data['product_ids']) : null);

        return response()->json(['data' => $this->presenter->detail($count, $request->user())], 201);
    }

    public function submit(Request $request, StockCount $count): JsonResponse
    {
        $this->authorizeCount($request->user(), $count);
        $data = $request->validate([
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1', 'max:400'],
            'lines.*' => ['array:product_id,quantity,serials,counted_at'],
            'lines.*.product_id' => ['required', 'integer', 'distinct', Rule::exists('products', 'id')->where('track_stock', true)],
            'lines.*.quantity' => ['required', 'numeric', 'decimal:0,3', 'min:0', 'max:999999'],
            'lines.*.serials' => ['nullable', 'array', 'max:2000'],
            'lines.*.serials.*' => ['string', 'max:255'],
            'lines.*.counted_at' => ['required', 'date'],
        ]);
        // Quien ya no puede contar un recuento abierto recibe 403; uno cerrado, 422.
        abort_if(in_array($count->status, ['pending', 'recount'], true) && ! $this->counts->canCount($request->user(), $count), 403);

        return response()->json(['data' => $this->presenter->detail($this->counts->submit($count, $request->user(), $data['lines'], $data['notes'] ?? null), $request->user())]);
    }

    public function approve(Request $request, StockCount $count): JsonResponse
    {
        $this->authorizeCount($request->user(), $count);
        $notes = $request->validate(['notes' => ['nullable', 'string', 'max:2000']])['notes'] ?? null;

        return response()->json(['data' => $this->presenter->detail($this->counts->approve($count, $request->user(), $notes), $request->user())]);
    }

    public function recount(Request $request, StockCount $count): JsonResponse
    {
        $this->authorizeCount($request->user(), $count);
        $data = $request->validate([
            'product_ids' => ['required', 'array', 'min:1'],
            'product_ids.*' => ['integer', 'distinct'],
            'notes' => ['required', 'string', 'min:3', 'max:2000'],
        ]);

        return response()->json(['data' => $this->presenter->detail($this->counts->recount($count, $request->user(), array_map(intval(...), $data['product_ids']), $data['notes']), $request->user())]);
    }

    /** Asignados al usuario, de su furgoneta o enviados por él; la oficina ve además los que no tienen a nadie. @return Builder<StockCount> */
    private function mine(User $user, bool $office): Builder
    {
        return StockCount::whereNotNull('origin')->where(fn ($query) => $query->where('assigned_user_id', $user->id)->orWhere('submitted_by', $user->id)
            ->orWhereHas('warehouse', fn ($warehouse) => $warehouse->where('kind', 'van')->where('responsible_user_id', $user->id))
            ->when($office, fn ($query) => $query->orWhereNull('assigned_user_id')));
    }

    private function authorizeCount(User $user, StockCount $count): void
    {
        abort_unless($count->origin !== null && (Gate::forUser($user)->allows('manage-catalog') || $this->mine($user, false)->whereKey($count->id)->exists()), 404);
    }
}
