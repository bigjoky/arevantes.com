<?php

namespace App\Services\Store;

use App\Models\SalesDocument;
use App\Models\StockReservation;
use App\Models\Store\StoreOrderLink;
use App\Models\Store\StoreWithdrawal;
use Illuminate\Support\Collection;
use Lunar\Models\Order;

/**
 * Pedidos web vistos desde Arevantes: el pedido de Lunar junto con lo que generó
 * aquí (pedido de venta, factura, reserva) y lo que necesita atención.
 */
class StoreWebOrders
{
    public const TABS = ['attention', 'to_prepare', 'dispatched', 'all'];

    /** @var Collection<int, list<string>> */
    private Collection $reservedIn;

    /** @var Collection<int, Collection<int, StoreWithdrawal>> */
    private Collection $openWithdrawals;

    public function __construct(private StoreWithdrawals $withdrawals) {}

    /** @return array{orders: list<array<string, mixed>>, counts: array<string, int>} */
    public function overview(string $tab): array
    {
        $rows = Order::query()->whereNotNull('placed_at')->with(['shippingLines'])->latest('placed_at')->limit(500)->get();
        $links = StoreOrderLink::query()->whereIn('lunar_order_id', $rows->pluck('id'))
            ->with(['salesDocument:id,number,fulfillment_status,status', 'invoice:id,number,status,invoice_kind,locked_at', 'warehouse:id,name'])
            ->get()->keyBy('lunar_order_id');
        $this->openWithdrawals = $this->withdrawals->openByOrder($rows->pluck('id'));
        // Almacenes donde está reservado cada pedido (puede repartirse entre varios).
        $this->reservedIn = StockReservation::query()->whereIn('sales_document_id', $links->pluck('sales_document_id')->filter())
            ->with('warehouse:id,name')->orderBy('id')->get()->groupBy('sales_document_id')
            ->map(fn ($rows) => $rows->pluck('warehouse.name')->filter()->unique()->values()->all());
        $all = $rows->map(fn (Order $order) => $this->row($order, $links->get($order->id)));
        $counts = collect(self::TABS)->mapWithKeys(fn (string $name) => [$name => $this->filter($all, $name)->count()])->all();

        return ['orders' => $this->filter($all, $tab)->values()->take(100)->all(), 'counts' => $counts];
    }

    /**
     * Un pedido web con lo necesario para prepararlo: líneas del pedido de venta y
     * dónde está reservado cada artículo.
     *
     * @return array<string, mixed>
     */
    public function detail(int $orderId): array
    {
        $order = Order::query()->whereNotNull('placed_at')->with(['shippingLines', 'lines', 'transactions'])->findOrFail($orderId);
        $link = StoreOrderLink::query()->where('lunar_order_id', $order->id)
            ->with(['salesDocument:id,number,fulfillment_status,status', 'invoice:id,number,status,invoice_kind,locked_at', 'warehouse:id,name'])->first();
        $this->openWithdrawals = $this->withdrawals->openByOrder(collect([$order->id]));
        $this->reservedIn = StockReservation::query()->where('sales_document_id', $link?->sales_document_id ?? 0)
            ->with('warehouse:id,name')->orderBy('id')->get()->groupBy('sales_document_id')
            ->map(fn ($rows) => $rows->pluck('warehouse.name')->filter()->unique()->values()->all());
        $document = $link?->sales_document_id ? SalesDocument::with('lines.product:id,sku,name,track_stock')->find($link->sales_document_id) : null;
        $reservations = StockReservation::query()->where('sales_document_id', $document?->id ?? 0)->where('status', 'active')
            ->with('warehouse:id,code,name')->get();
        $checkout = (array) data_get($order->meta, 'checkout', []);
        $address = $order->shippingAddress;

        return [
            ...$this->row($order, $link),
            'phone' => $checkout['phone'] ?? null,
            'shipping_address' => $address && ! str_starts_with((string) $order->shippingLines->first()?->identifier, 'pickup-')
                ? array_filter(['line_one' => $address->line_one, 'line_two' => $address->line_two, 'postcode' => $address->postcode, 'city' => $address->city, 'state' => $address->state])
                : null,
            'status_label' => (string) config("lunar.orders.statuses.{$order->status}.label", $order->status),
            'order_lines' => $order->lines->where('type', '!=', 'shipping')->map(fn ($line) => [
                'description' => $line->description, 'option' => $line->option ?: null, 'identifier' => $line->identifier,
                'quantity' => (int) $line->quantity, 'unit_price' => $line->unit_price->value / 100, 'total' => $line->total->value / 100,
            ])->values()->all(),
            'totals' => [
                'sub_total' => $order->sub_total->value / 100, 'discount' => $order->discount_total->value / 100,
                'shipping' => $order->shipping_total->value / 100, 'tax' => $order->tax_total->value / 100, 'total' => $order->total->value / 100,
            ],
            'transactions' => $order->transactions->sortBy('id')->map(fn ($transaction) => [
                'id' => $transaction->id, 'type' => $transaction->type, 'success' => (bool) $transaction->success,
                'driver' => $transaction->driver, 'method' => data_get($transaction->meta, 'method'), 'reference' => $transaction->reference,
                'amount' => $transaction->amount->value / 100, 'notes' => $transaction->notes, 'created_at' => $transaction->created_at?->toIso8601String(),
                'refundable' => $transaction->type === 'capture' && $transaction->success ? app(StoreOrderActions::class)->refundable($transaction) / 100 : null,
            ])->values()->all(),
            'dispatched_at' => data_get($order->meta, 'dispatched_at'),
            'withdrawals' => $this->withdrawals->forOrder($order->id),
            'credit_note' => data_get($order->meta, 'arevantes_credit_note'),
            'lines' => $document ? $document->lines->filter(fn ($line) => $line->product_id)->map(fn ($line) => [
                'product_id' => $line->product_id,
                'sku' => $line->product?->sku,
                'name' => $line->product?->name ?? $line->description,
                'quantity' => (float) $line->quantity,
                'reserved' => $reservations->where('product_id', $line->product_id)->map(fn ($reservation) => [
                    'warehouse' => ['id' => $reservation->warehouse_id, 'code' => $reservation->warehouse?->code, 'name' => $reservation->warehouse?->name],
                    'quantity' => round((float) $reservation->quantity - (float) $reservation->consumed_quantity, 3),
                ])->values()->all(),
            ])->values()->all() : [],
        ];
    }

    private function filter(Collection $rows, string $tab): Collection
    {
        return match ($tab) {
            // Un pedido devuelto entero ya no se prepara ni pide atención: queda en «Todos».
            'attention' => $rows->filter(fn (array $row) => $row['issues'] !== [] && ($row['status'] !== 'refunded' || $row['refund_failed'])),
            'to_prepare' => $rows->filter(fn (array $row) => $row['issues'] === [] && $row['fulfillment'] !== 'complete' && $row['status'] !== 'refunded'),
            'dispatched' => $rows->where('fulfillment', 'complete'),
            default => $rows,
        };
    }

    /** @return array<string, mixed> */
    private function row(Order $order, ?StoreOrderLink $link): array
    {
        $checkout = (array) data_get($order->meta, 'checkout', []);
        $shipping = $order->shippingLines->first();
        $issues = [];
        if (! $link?->sales_document_id) {
            $issues[] = 'Pagado, pero aún no ha pasado a Arevantes.';
        }
        if ($link?->last_error) {
            $issues[] = $link->last_error;
        }
        if ($link?->stock_status === 'pending') {
            $issues[] = 'Sin stock libre para reservar: hay que reponer o reservar a mano.';
        }
        if ($link && $link->sales_document_id && ! $link->invoice?->locked_at && ! $link->last_error) {
            $issues[] = 'La factura no está emitida.';
        }
        if ($failed = data_get($order->meta, 'arevantes_refund_failed')) {
            $issues[] = $failed;
        }
        if ($pending = data_get($order->meta, 'arevantes_refund_pending')) {
            $issues[] = 'Devolución parcial: '.$pending;
        }
        foreach ($this->openWithdrawals->get($order->id) ?? [] as $withdrawal) {
            $issues[] = 'Desistimiento presentado el '.$withdrawal->submitted_at->format('d/m/Y H:i').($withdrawal->isFull() ? ': todo el pedido.' : ': parte del pedido.');
        }
        $document = $link?->salesDocument;

        return [
            'id' => $order->id,
            'reference' => $order->reference,
            'placed_at' => $order->placed_at?->toIso8601String(),
            'customer' => ($checkout['company_name'] ?? null) ?: ($checkout['name'] ?? '—'),
            'customer_type' => ($checkout['customer_type'] ?? 'retail') === 'business' ? 'business' : 'retail',
            'email' => $checkout['email'] ?? null,
            'total' => $order->total->value / 100,
            'delivery' => $shipping?->description,
            'pickup' => str_starts_with((string) $shipping?->identifier, 'pickup-'),
            'status' => $order->status,
            'stock_status' => $link?->stock_status,
            'warehouse' => implode(' + ', $this->reservedIn->get($link?->sales_document_id) ?: array_filter([$link?->warehouse?->name])) ?: null,
            'fulfillment' => $document?->fulfillment_status,
            'sales_document' => $document ? ['id' => $document->id, 'number' => $document->number] : null,
            'invoice' => $link?->invoice ? ['id' => $link->invoice->id, 'number' => $link->invoice->number, 'issued' => $link->invoice->locked_at !== null, 'simplified' => $link->invoice->invoice_kind === 'simplified'] : null,
            'issues' => $issues,
            'refund_failed' => $failed !== null,
        ];
    }
}
