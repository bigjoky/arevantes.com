<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Services\Store\StoreCart;
use App\Services\Store\Storefront;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CartController extends Controller
{
    public function __construct(private StoreCart $cart, private Storefront $storefront) {}

    public function show(): Response
    {
        return Inertia::render('store/cart', [
            'store' => $this->storefront->shared(),
            'cart' => $this->cart->summary($this->cart->current(), $this->storefront->customerType()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'variant_id' => ['required', 'integer'],
            'quantity' => ['required', 'integer', 'min:1', 'max:999'],
        ]);
        $this->cart->add((int) $data['variant_id'], (int) $data['quantity']);

        return back()->with('toast', ['type' => 'success', 'message' => __('Added to the cart.')]);
    }

    public function update(Request $request, int $line): RedirectResponse
    {
        $data = $request->validate(['quantity' => ['required', 'integer', 'min:0', 'max:999']]);
        $this->cart->update($line, (int) $data['quantity']);

        return back();
    }

    public function destroy(int $line): RedirectResponse
    {
        $this->cart->remove($line);

        return back();
    }
}
