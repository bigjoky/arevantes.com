<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\SerialNumber;
use App\Models\StockCount;
use App\Models\StockCountPlan;
use App\Models\StockLoss;
use App\Models\StockMovementLine;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\StockCountPresenter;
use App\Services\Inventory\StockCounts;
use App\Services\Inventory\StockCountSchedule;
use App\Services\Inventory\StockLedger;
use App\Services\Security\PermissionResolver;
use App\Services\Supply\SupplyNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class StockCountController extends Controller
{
    private const TABS = ['review' => ['review'], 'open' => ['draft', 'pending', 'recount'], 'history' => ['posted', 'cancelled'], 'schedule' => []];

    public function index(Request $request, StockCountSchedule $schedule, PermissionResolver $permissions): Response
    {
        $data = $request->validate(['tab' => ['nullable', Rule::in(array_keys(self::TABS))], 'overdue' => ['nullable', 'boolean']]);
        $totals = StockCount::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $tab = $data['tab'] ?? ($totals->get('review') ? 'review' : 'open');
        $overdue = $tab === 'open' && ($data['overdue'] ?? false);
        $warehouses = Warehouse::with('responsible:id,name')->where('is_active', true)->orderByDesc('is_default')->orderBy('name')->get(['id', 'code', 'name', 'kind', 'responsible_user_id']);

        return Inertia::render('inventory/counts/index', [
            'tab' => $tab,
            'overdue' => $overdue,
            'totals' => collect(self::TABS)->except('schedule')->map(fn (array $statuses) => (int) $totals->only($statuses)->sum()),
            'counts' => $tab === 'schedule' ? null : StockCount::with(['warehouse:id,code,name', 'creator:id,name', 'assignee:id,name', 'submitter:id,name', 'movement:id,number'])
                ->withCount(['lines', 'lines as discrepancy_lines_count' => fn ($query) => $query->where('discrepancy_count', '>', 0)])
                ->whereIn('status', self::TABS[$tab])
                ->when($overdue, fn ($query) => $query->whereIn('status', ['pending', 'recount'])->whereDate('due_on', '<', today()))
                ->latest('started_at')->latest('id')->paginate(30)->withQueryString()
                // El recuento es ciego mientras se cuenta.
                ->through(fn (StockCount $count) => [...$count->toArray(), 'discrepancy_lines_count' => in_array($count->status, ['pending', 'recount'], true) ? null : $count->discrepancy_lines_count]),
            'warehouses' => $warehouses->map(fn (Warehouse $warehouse) => $warehouse->only(['id', 'code', 'name', 'kind', 'responsible'])),
            'schedule' => $tab === 'schedule' ? $this->schedule($warehouses, $schedule, $permissions) : null,
        ]);
    }

    /**
     * @param  Collection<int, Warehouse>  $warehouses
     * @return array<string, mixed>
     */
    private function schedule(Collection $warehouses, StockCountSchedule $schedule, PermissionResolver $permissions): array
    {
        return [
            'automatic' => (bool) config('automation.approved.stock_counts'),
            'plans' => StockCountPlan::with(['warehouse.responsible:id,name', 'assignee:id,name'])->whereIn('warehouse_id', $warehouses->pluck('id'))->get()
                ->mapWithKeys(fn (StockCountPlan $plan) => [$plan->warehouse_id => [...$plan->only(['every_days', 'assigned_user_id', 'max_products', 'days_to_complete', 'is_active']), 'status' => $plan->is_active ? $schedule->present($plan) : null]]),
            'people' => User::with(['permissionProfile.permissions', 'permissionOverrides'])->orderBy('name')->get()->filter(fn (User $user) => $permissions->allows($user, 'manage-operations'))->map(fn (User $user) => $user->only(['id', 'name']))->values(),
            'products' => Product::where('track_stock', true)->where(fn ($query) => $query->where('is_active', true)->orWhereNotNull('count_every_days'))->orderBy('name')->get(['id', 'sku', 'name', 'count_every_days']),
        ];
    }

    public function store(Request $request, SupplyNumber $numbers): RedirectResponse
    {
        $data = $request->validate([
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'mode' => ['required', Rule::in(['quantity', 'serial'])],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $count = DB::transaction(function () use ($request, $data, $numbers) {
            abort_if(StockCount::where('warehouse_id', $data['warehouse_id'])->where('status', 'draft')->lockForUpdate()->exists(), 422, __('This warehouse already has an open stock count.'));
            $products = Product::where('track_stock', true)
                ->where('track_serials', $data['mode'] === 'serial')
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'cost_price']);
            abort_if($products->isEmpty(), 422, $data['mode'] === 'serial' ? __('There are no serialized products to audit.') : __('There are no quantity-tracked products to count.'));
            $balances = StockMovementLine::where('warehouse_id', $data['warehouse_id'])
                ->whereIn('product_id', $products->pluck('id'))
                ->selectRaw('product_id, sum(quantity) as quantity')
                ->groupBy('product_id')
                ->pluck('quantity', 'product_id');
            $serials = $data['mode'] === 'serial'
                ? SerialNumber::where('warehouse_id', $data['warehouse_id'])
                    ->where('status', 'available')
                    ->whereIn('product_id', $products->pluck('id'))
                    ->orderBy('serial_number')
                    ->get(['product_id', 'serial_number'])
                    ->groupBy('product_id')
                : collect();
            if ($data['mode'] === 'serial') {
                foreach ($products as $product) {
                    $ledgerQuantity = round((float) ($balances[$product->id] ?? 0), 3);
                    $serialQuantity = $serials->get($product->id, collect())->count();
                    abort_if(abs($ledgerQuantity - $serialQuantity) > 0.0005, 422, __('The stock ledger and available serial registry differ for :product.', ['product' => $product->name]));
                }
            }
            $prefix = $data['mode'] === 'serial' ? 'SCOUNT' : 'COUNT';
            $period = now()->format('Ym');
            $number = $numbers->next("stock_count:{$prefix}:{$period}", "{$prefix}-{$period}-", 'stock_counts');
            $count = StockCount::create([
                ...$data,
                'created_by' => $request->user()->id,
                'number' => $number,
                'status' => 'draft',
                'started_at' => now(),
            ]);
            $count->lines()->createMany($products->map(fn (Product $product) => [
                'product_id' => $product->id,
                'system_quantity' => round((float) ($balances[$product->id] ?? 0), 3),
                'unit_cost' => $product->cost_price,
                'snapshot_serials' => $data['mode'] === 'serial' ? $serials->get($product->id, collect())->pluck('serial_number')->values()->all() : null,
            ])->all());

            return $count;
        });

        return to_route('stock-counts.show', $count)->with('toast', ['type' => 'success', 'message' => __('Stock count started.')]);
    }

    public function show(Request $request, StockCount $stockCount, StockCountPresenter $presenter): Response
    {
        if ($stockCount->origin !== null) {
            return $this->review($request, $stockCount, $presenter);
        }
        $stockCount->load(['warehouse:id,code,name', 'creator:id,name', 'poster:id,name', 'movement:id,number', 'lines.product:id,sku,name,cost_price']);

        return Inertia::render('inventory/counts/show', ['count' => $stockCount]);
    }

    private function review(Request $request, StockCount $stockCount, StockCountPresenter $presenter): Response
    {
        $detail = $presenter->detail($stockCount, $request->user());
        $productIds = array_column(array_column($detail['lines'], 'product'), 'id');
        $reviewing = $stockCount->status === 'review';
        $finance = Gate::allows('view-finance') && in_array($stockCount->status, ['review', 'posted'], true);

        return Inertia::render('inventory/counts/review', [
            'count' => [...$detail, 'movement' => $stockCount->movement?->only(['id', 'number']), 'reviewer' => $stockCount->reviewer?->only(['id', 'name'])],
            'costs' => $finance ? $stockCount->lines()->pluck('unit_cost', 'product_id') : null,
            // Para decidir: lo que dice el libro ahora y las mermas que aún no se han descontado.
            'current' => $reviewing ? StockMovementLine::where('warehouse_id', $stockCount->warehouse_id)->whereIn('product_id', $productIds)->groupBy('product_id')->selectRaw('product_id, sum(quantity) as total')->pluck('total', 'product_id') : [],
            'pendingLosses' => $reviewing ? StockLoss::where('warehouse_id', $stockCount->warehouse_id)->whereIn('product_id', $productIds)->where('status', 'pending')->groupBy('product_id')->selectRaw('product_id, sum(quantity) as total')->pluck('total', 'product_id') : [],
        ]);
    }

    public function approve(Request $request, StockCount $stockCount, StockCounts $counts): RedirectResponse
    {
        $counts->approve($stockCount, $request->user(), $request->validate(['notes' => ['nullable', 'string', 'max:2000']])['notes'] ?? null);

        return back()->with('toast', ['type' => 'success', 'message' => __('Stock count posted.')]);
    }

    public function recount(Request $request, StockCount $stockCount, StockCounts $counts): RedirectResponse
    {
        $data = $request->validate([
            'product_ids' => ['required', 'array', 'min:1'],
            'product_ids.*' => ['integer', 'distinct'],
            'notes' => ['required', 'string', 'min:3', 'max:2000'],
        ]);
        $counts->recount($stockCount, $request->user(), array_map(intval(...), $data['product_ids']), $data['notes']);

        return back()->with('toast', ['type' => 'success', 'message' => __('Recount requested.')]);
    }

    public function update(Request $request, StockCount $stockCount): RedirectResponse
    {
        abort_unless($stockCount->status === 'draft', 422);
        if ($stockCount->mode === 'serial') {
            return $this->updateSerials($request, $stockCount);
        }
        $data = $request->validate([
            'quantities' => ['required', 'array', 'min:1'],
            'quantities.*' => ['nullable', 'numeric', 'min:0'],
        ]);
        $lines = $stockCount->lines()->get();
        $unknown = collect(array_keys($data['quantities']))->map(fn ($id) => (int) $id)->diff($lines->pluck('id'));
        abort_if($unknown->isNotEmpty(), 422, __('The count contains products outside this session.'));

        DB::transaction(function () use ($stockCount, $lines, $data) {
            StockCount::whereKey($stockCount->id)->lockForUpdate()->firstOrFail();
            foreach ($lines as $line) {
                if (array_key_exists($line->id, $data['quantities'])) {
                    $quantity = $data['quantities'][$line->id];
                    $line->update(['counted_quantity' => $quantity === null ? null : round((float) $quantity, 3)]);
                }
            }
        });

        return back()->with('toast', ['type' => 'success', 'message' => __('Counted quantities saved.')]);
    }

    public function post(Request $request, StockCount $stockCount, StockLedger $ledger): RedirectResponse
    {
        DB::transaction(function () use ($request, $stockCount, $ledger) {
            $count = StockCount::lockForUpdate()->with('lines.product')->findOrFail($stockCount->id);
            abort_unless($count->status === 'draft', 422);
            $adjustments = $count->mode === 'serial'
                ? $this->serialAdjustments($count)
                : $this->quantityAdjustments($count);
            $movement = $adjustments->isNotEmpty()
                ? $ledger->post([
                    'type' => 'adjustment',
                    'warehouse_id' => $count->warehouse_id,
                    'reference' => $count->number,
                    'notes' => $count->mode === 'serial' ? __('Serialized stock audit adjustment') : __('Physical stock count adjustment'),
                    'lines' => $adjustments->all(),
                ], $request->user()->id)
                : null;
            $count->update([
                'status' => 'posted',
                'posted_by' => $request->user()->id,
                'stock_movement_id' => $movement?->id,
                'posted_at' => now(),
            ]);
        });

        return back()->with('toast', ['type' => 'success', 'message' => __('Stock count posted.')]);
    }

    public function destroy(StockCount $stockCount, StockCounts $counts): RedirectResponse
    {
        if ($stockCount->origin !== null) {
            $counts->cancel($stockCount);

            return to_route('stock-counts.index', ['tab' => 'open'])->with('toast', ['type' => 'success', 'message' => __('Open stock count discarded.')]);
        }
        abort_unless($stockCount->status === 'draft', 422);
        $stockCount->delete();

        return to_route('stock-counts.index')->with('toast', ['type' => 'success', 'message' => __('Open stock count discarded.')]);
    }

    private function updateSerials(Request $request, StockCount $stockCount): RedirectResponse
    {
        $data = $request->validate([
            'serials' => ['required', 'array', 'min:1'],
            'serials.*' => ['nullable', 'string', 'max:100000'],
        ]);
        $lines = $stockCount->lines()->get();
        $unknown = collect(array_keys($data['serials']))->map(fn ($id) => (int) $id)->diff($lines->pluck('id'));
        abort_if($unknown->isNotEmpty(), 422, __('The audit contains products outside this session.'));
        $parsed = collect($data['serials'])->map(fn ($value) => $this->parseSerials($value));
        $allSerials = $parsed->flatten();
        if ($allSerials->duplicates()->isNotEmpty()) {
            throw ValidationException::withMessages(['serials' => __('Each serial number may only appear once in an audit.')]);
        }

        DB::transaction(function () use ($stockCount, $lines, $parsed) {
            StockCount::whereKey($stockCount->id)->lockForUpdate()->firstOrFail();
            foreach ($lines as $line) {
                if ($parsed->has($line->id)) {
                    $serials = $parsed->get($line->id);
                    $line->update(['counted_serials' => $serials, 'counted_quantity' => count($serials)]);
                }
            }
        });

        return back()->with('toast', ['type' => 'success', 'message' => __('Scanned serial numbers saved.')]);
    }

    private function quantityAdjustments(StockCount $count): Collection
    {
        if ($count->lines->contains(fn ($line) => $line->counted_quantity === null)) {
            throw ValidationException::withMessages(['quantities' => __('Count every product before posting the stock count.')]);
        }
        $currentBalances = StockMovementLine::where('warehouse_id', $count->warehouse_id)
            ->whereIn('product_id', $count->lines->pluck('product_id'))
            ->selectRaw('product_id, sum(quantity) as quantity')
            ->groupBy('product_id')
            ->pluck('quantity', 'product_id');
        foreach ($count->lines as $line) {
            $current = round((float) ($currentBalances[$line->product_id] ?? 0), 3);
            if (abs($current - (float) $line->system_quantity) > 0.0005) {
                throw ValidationException::withMessages(['quantities' => __('Stock changed after this count started. Start a new count to avoid a stale adjustment.')]);
            }
        }

        return $count->lines->map(function ($line) {
            $difference = round((float) $line->counted_quantity - (float) $line->system_quantity, 3);
            $line->update(['difference_quantity' => $difference, 'discrepancy_count' => abs($difference) > 0.0005 ? 1 : 0]);

            return abs($difference) > 0.0005
                ? ['product_id' => $line->product_id, 'quantity' => $difference, 'unit_cost' => $line->unit_cost]
                : null;
        })->filter()->values();
    }

    private function serialAdjustments(StockCount $count): Collection
    {
        if ($count->lines->contains(fn ($line) => $line->counted_serials === null)) {
            throw ValidationException::withMessages(['serials' => __('Scan every serialized product before posting the audit.')]);
        }
        $current = SerialNumber::where('warehouse_id', $count->warehouse_id)
            ->where('status', 'available')
            ->whereIn('product_id', $count->lines->pluck('product_id'))
            ->orderBy('serial_number')
            ->get(['product_id', 'serial_number'])
            ->groupBy('product_id');
        $adjustments = collect();
        foreach ($count->lines as $line) {
            $snapshot = collect($line->snapshot_serials)->sort()->values();
            $currentSerials = $current->get($line->product_id, collect())->pluck('serial_number')->sort()->values();
            if ($snapshot->all() !== $currentSerials->all()) {
                throw ValidationException::withMessages(['serials' => __('Serialized stock changed after this audit started. Start a new audit.')]);
            }
            $counted = collect($line->counted_serials);
            $missing = $snapshot->diff($counted)->values();
            $unexpected = $counted->diff($snapshot)->values();
            foreach ($unexpected as $serial) {
                $existing = SerialNumber::where('serial_number', $serial)->first();
                if ($existing && ($existing->product_id !== $line->product_id || $existing->status !== 'missing')) {
                    throw ValidationException::withMessages(['serials' => __('Serial number :serial is already active elsewhere. Transfer or resolve it before posting.', ['serial' => $serial])]);
                }
            }
            $line->update([
                'difference_quantity' => $counted->count() - $snapshot->count(),
                'discrepancy_count' => $missing->count() + $unexpected->count(),
                'missing_serials' => $missing->all(),
                'unexpected_serials' => $unexpected->all(),
            ]);
            if ($missing->isNotEmpty()) {
                $adjustments->push(['product_id' => $line->product_id, 'quantity' => -$missing->count(), 'unit_cost' => $line->unit_cost, 'serials' => $missing->implode("\n")]);
            }
            if ($unexpected->isNotEmpty()) {
                $adjustments->push(['product_id' => $line->product_id, 'quantity' => $unexpected->count(), 'unit_cost' => $line->unit_cost, 'serials' => $unexpected->implode("\n")]);
            }
        }

        return $adjustments;
    }

    private function parseSerials(?string $value): array
    {
        return collect(preg_split('/[\r\n,;]+/', $value ?? ''))
            ->map(fn ($serial) => trim($serial))
            ->filter()
            ->values()
            ->all();
    }
}
