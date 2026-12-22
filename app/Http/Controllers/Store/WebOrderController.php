<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\Store\StoreWithdrawal;
use App\Services\Store\StoreOrderActions;
use App\Services\Store\StorePanelAccess;
use App\Services\Store\StoreSalesSummary;
use App\Services\Store\StoreWebOrders;
use App\Services\Store\StoreWithdrawals;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Lunar\Models\Order;

/** Pedidos de la tienda online desde Arevantes: qué preparar y qué necesita atención. */
class WebOrderController extends Controller
{
    public function index(Request $request, StoreWebOrders $orders, StoreWithdrawals $withdrawals): Response
    {
        $tab = $request->validate(['tab' => ['nullable', Rule::in(StoreWebOrders::TABS)]])['tab'] ?? 'attention';
        $overview = $orders->overview($tab);
        if ($request->missing('tab') && $overview['counts']['attention'] === 0) {
            $tab = 'to_prepare';
            $overview = $orders->overview($tab);
        }

        return Inertia::render('web-orders/index', [...$overview, 'tab' => $tab, 'withdrawals' => $withdrawals->unmatched(), 'panelUrl' => StorePanelAccess::link('orders')]);
    }

    public function show(int $order, StoreWebOrders $orders, StoreOrderActions $actions): Response
    {
        return Inertia::render('web-orders/show', [
            'order' => $orders->detail($order),
            'statuses' => $actions->statuses(),
            'panelUrl' => StorePanelAccess::link('orders/'.$order),
        ]);
    }

    public function updateStatus(Request $request, int $order, StoreOrderActions $actions): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', 'string', Rule::in(array_keys($actions->statuses()))]]);
        $actions->updateStatus($this->order($order), $data['status']);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Estado del pedido actualizado.']);

        return back();
    }

    public function readyForPickup(int $order, StoreOrderActions $actions): RedirectResponse
    {
        $mailed = $actions->readyForPickup($this->order($order));
        Inertia::flash('toast', ['type' => 'success', 'message' => $mailed ? 'Pedido listo para recoger. Hemos avisado al cliente por correo.' : 'Pedido listo para recoger. Los correos a clientes no están activados: avísale por teléfono.']);

        return back();
    }

    public function refund(Request $request, int $order, StoreOrderActions $actions): RedirectResponse
    {
        $data = $request->validate([
            'transaction' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'min:0.01', 'decimal:0,2'],
            'notes' => ['nullable', 'string', 'max:255'],
            'confirm' => ['accepted'],
        ], ['confirm.accepted' => 'Confirma que quieres devolver el dinero al cliente.']);
        $actions->refund($this->order($order), (int) $data['transaction'], (int) round($data['amount'] * 100), $data['notes'] ?? null);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Devolución hecha. La factura rectificativa se prepara sola si se ha devuelto todo el pedido.']);

        return back();
    }

    public function resolveWithdrawal(Request $request, StoreWithdrawal $withdrawal, StoreWithdrawals $withdrawals): RedirectResponse
    {
        $data = $request->validate(['resolution' => ['required', 'string', 'max:500']], [], ['resolution' => __('resolution')]);
        $withdrawals->resolve($withdrawal, $request->user(), $data['resolution']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Withdrawal marked as resolved.')]);

        return back();
    }

    private function order(int $id): Order
    {
        return Order::query()->whereNotNull('placed_at')->findOrFail($id);
    }

    public function summary(Request $request, StoreSalesSummary $summary): Response
    {
        $month = $request->validate(['month' => ['nullable', 'date_format:Y-m']])['month'] ?? null;
        $date = $month ? CarbonImmutable::createFromFormat('!Y-m', $month, 'Europe/Madrid') : CarbonImmutable::now('Europe/Madrid');

        return Inertia::render('web-orders/summary', $summary->month($date));
    }
}
