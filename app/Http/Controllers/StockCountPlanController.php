<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\StockCountPlan;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\StockCounts;
use App\Services\Security\PermissionResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Periodicidad de los recuentos por almacén y por producto (can:manage-catalog). */
class StockCountPlanController extends Controller
{
    public function update(Request $request, Warehouse $warehouse, PermissionResolver $permissions): RedirectResponse
    {
        $data = $request->validate([
            'every_days' => ['required', 'integer', 'min:1', 'max:730'],
            'assigned_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'max_products' => ['required', 'integer', 'min:1', 'max:'.StockCounts::MAX_PRODUCTS],
            'days_to_complete' => ['required', 'integer', 'min:1', 'max:60'],
            'is_active' => ['required', 'boolean'],
        ]);
        if (($data['assigned_user_id'] ?? null) && ! $permissions->allows(User::findOrFail($data['assigned_user_id']), 'manage-operations')) {
            throw ValidationException::withMessages(['assigned_user_id' => __('This person cannot do stock counts.')]);
        }
        StockCountPlan::updateOrCreate(['warehouse_id' => $warehouse->id], ['assigned_user_id' => null, ...$data]);

        return back()->with('toast', ['type' => 'success', 'message' => __('Count schedule saved.')]);
    }

    public function product(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'count_every_days' => ['nullable', 'integer', 'min:1', 'max:730'],
        ]);
        Product::findOrFail($data['product_id'])->update(['count_every_days' => $data['count_every_days'] ?? null]);

        return back()->with('toast', ['type' => 'success', 'message' => __('Count schedule saved.')]);
    }

    public function prepare(StockCounts $counts): RedirectResponse
    {
        $total = $counts->prepare()->count();

        return back()->with('toast', ['type' => 'success', 'message' => $total ? trans_choice(':count stock count prepared.|:count stock counts prepared.', $total, ['count' => $total]) : __('There is nothing to count today.')]);
    }
}
