<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Services\Store\StoreWebOrders;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Pedidos de la tienda online desde Arevantes: qué preparar y qué necesita atención. */
class WebOrderController extends Controller
{
    public function index(Request $request, StoreWebOrders $orders): Response
    {
        $tab = $request->validate(['tab' => ['nullable', Rule::in(StoreWebOrders::TABS)]])['tab'] ?? 'attention';
        $overview = $orders->overview($tab);
        if ($request->missing('tab') && $overview['counts']['attention'] === 0) {
            $tab = 'to_prepare';
            $overview = $orders->overview($tab);
        }

        return Inertia::render('web-orders/index', [...$overview, 'tab' => $tab, 'panelUrl' => '/'.trim((string) config('store.panel.path'), '/').'/orders']);
    }
}
