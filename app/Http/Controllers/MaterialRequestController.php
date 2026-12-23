<?php

namespace App\Http\Controllers;

use App\Models\MaterialRequest;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierProduct;
use App\Models\Warehouse;
use App\Services\Inventory\MaterialRequestPresenter;
use App\Services\Inventory\MaterialRequestRules;
use App\Services\Inventory\MaterialRequests;
use App\Services\Inventory\StockCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Bandeja de solicitudes de material (can:review-material-requests). */
class MaterialRequestController extends Controller
{
    private const TABS = ['pending' => ['pending'], 'active' => ['approved', 'partially_fulfilled'], 'fulfilled' => ['fulfilled'], 'closed' => ['rejected', 'cancelled']];

    public function index(Request $request, StockCatalog $catalog): Response
    {
        $tab = $request->validate(['status' => ['nullable', Rule::in(array_keys(self::TABS))]])['status'] ?? 'pending';
        $page = MaterialRequest::with(MaterialRequestPresenter::RELATIONS)->whereIn('status', self::TABS[$tab])
            ->when($tab === 'pending', fn ($query) => $query->orderByRaw("case when urgency = 'urgent' then 0 else 1 end")->orderByRaw('case when needed_by is null then 1 else 0 end')->orderBy('needed_by')->orderBy('id'), fn ($query) => $query->latest()->latest('id'))
            ->paginate(20)->withQueryString();
        $productIds = $page->getCollection()->flatMap(fn (MaterialRequest $item) => $item->lines->pluck('product_id'))->filter()->unique()->values();
        $totals = MaterialRequest::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return Inertia::render('inventory/requests/index', [
            'requests' => $page->through(fn (MaterialRequest $item) => MaterialRequestPresenter::present($item, $request->user())),
            'activeStatus' => $tab,
            'counts' => collect(self::TABS)->map(fn (array $statuses) => (int) $totals->only($statuses)->sum()),
            'availability' => $tab === 'pending' ? $catalog->availability($productIds) : [],
            'preferredSuppliers' => $tab === 'pending' ? SupplierProduct::whereIn('product_id', $productIds)->where('is_active', true)->whereHas('supplier', fn ($query) => $query->where('is_active', true))->orderBy('is_preferred')->orderByDesc('last_unit_price')->orderByDesc('id')->pluck('supplier_id', 'product_id') : [],
            'products' => Product::where('track_stock', true)->where('is_active', true)->orderBy('name')->get(['id', 'sku', 'name', 'track_serials']),
            'warehouses' => Warehouse::where('is_usable', true)->where('is_active', true)->orderByDesc('is_default')->orderBy('name')->get(['id', 'code', 'name']),
            'suppliers' => Supplier::where('is_active', true)->orderBy('legal_name')->get(['id', 'legal_name']),
        ]);
    }

    public function store(Request $request, MaterialRequests $requests): RedirectResponse
    {
        $data = MaterialRequestRules::create($request);
        $requests->create($request->user(), collect($data)->only(['warehouse_id', 'needed_by', 'urgency', 'notes'])->all(), $data['lines']);

        return back()->with('toast', ['type' => 'success', 'message' => __('Material request created.')]);
    }

    public function approve(Request $request, MaterialRequest $materialRequest, MaterialRequests $requests): RedirectResponse
    {
        $data = MaterialRequestRules::approve($request);
        $requests->approve($materialRequest, $request->user(), $data['lines'], $data['decision_notes'] ?? null);

        return back()->with('toast', ['type' => 'success', 'message' => __('Material request reviewed.')]);
    }

    public function reject(Request $request, MaterialRequest $materialRequest, MaterialRequests $requests): RedirectResponse
    {
        $requests->reject($materialRequest, $request->user(), MaterialRequestRules::reject($request));

        return back()->with('toast', ['type' => 'success', 'message' => __('Material request rejected.')]);
    }
}
