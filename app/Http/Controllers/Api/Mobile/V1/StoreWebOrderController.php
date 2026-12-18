<?php

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Services\Store\StoreWebOrders;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Pedidos web de la tienda para prepararlos desde el almacén (solo lectura). */
class StoreWebOrderController extends Controller
{
    public function __construct(private StoreWebOrders $orders) {}

    public function index(Request $request): JsonResponse
    {
        $tab = $request->validate(['tab' => ['nullable', Rule::in(StoreWebOrders::TABS)]])['tab'] ?? 'to_prepare';
        $overview = $this->orders->overview($tab);

        return response()->json(['data' => $overview['orders'], 'counts' => $overview['counts']]);
    }

    public function show(int $order): JsonResponse
    {
        return response()->json(['data' => $this->orders->detail($order)]);
    }
}
