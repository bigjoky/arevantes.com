<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Services\Store\StoreSalesSummary;
use App\Services\Store\StoreWebOrders;
use Carbon\CarbonImmutable;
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

    public function summary(Request $request, StoreSalesSummary $summary): Response
    {
        $month = $request->validate(['month' => ['nullable', 'date_format:Y-m']])['month'] ?? null;
        $date = $month ? CarbonImmutable::createFromFormat('!Y-m', $month, 'Europe/Madrid') : CarbonImmutable::now('Europe/Madrid');

        return Inertia::render('web-orders/summary', $summary->month($date));
    }
}
