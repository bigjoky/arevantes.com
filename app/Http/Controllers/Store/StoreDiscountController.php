<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Services\Store\StoreDiscounts;
use App\Services\Store\StoreProductPricing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Lunar\Models\Discount;

/** Promociones de la tienda en Arevantes. */
class StoreDiscountController extends Controller
{
    public function index(StoreDiscounts $discounts, StoreProductPricing $pricing): Response
    {
        return Inertia::render('store-discounts/index', [
            'discounts' => $discounts->list(),
            'collections' => $pricing->collections(),
            'today' => now('Europe/Madrid')->toDateString(),
        ]);
    }

    public function store(Request $request, StoreDiscounts $discounts): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(['percentage', 'fixed'])],
            'value' => ['required', 'numeric', 'gt:0', 'decimal:0,2', $request->input('type') === 'percentage' ? 'max:100' : 'max:100000'],
            'min_spend' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
            'groups' => ['required', 'array', 'min:1'],
            'groups.*' => [Rule::in(['retail', 'business'])],
            'collections' => ['array'],
            'collections.*' => ['integer'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'max_uses' => ['nullable', 'integer', 'min:1'],
        ], [
            'groups.required' => __('Choose who the promotion is for.'),
        ]);

        $discounts->create($data);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Promotion created.')]);

        return back();
    }

    public function end(int $discount, StoreDiscounts $discounts): RedirectResponse
    {
        $discounts->end(Discount::findOrFail($discount));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Promotion ended.')]);

        return back();
    }
}
