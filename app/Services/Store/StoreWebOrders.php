<?php

namespace App\Services\Store;

use App\Models\Store\StoreOrderLink;
use Illuminate\Support\Collection;
use Lunar\Models\Order;

/**
 * Pedidos web vistos desde Arevantes: el pedido de Lunar junto con lo que generó
 * aquí (pedido de venta, factura, reserva) y lo que necesita atención.
 */
class StoreWebOrders
{
    public const TABS = ['attention', 'to_prepare', 'dispatched', 'all'];

    /** @return array{orders: list<array<string, mixed>>, counts: array<string, int>} */
    public function overview(string $tab): array
    {
        $rows = Order::query()->whereNotNull('placed_at')->with(['shippingLines'])->latest('placed_at')->limit(500)->get();
        $links = StoreOrderLink::query()->whereIn('lunar_order_id', $rows->pluck('id'))
            ->with(['salesDocument:id,number,fulfillment_status,status', 'invoice:id,number,status,invoice_kind,locked_at', 'warehouse:id,name'])
            ->get()->keyBy('lunar_order_id');
        $all = $rows->map(fn (Order $order) => $this->row($order, $links->get($order->id)));
        $counts = collect(self::TABS)->mapWithKeys(fn (string $name) => [$name => $this->filter($all, $name)->count()])->all();

        return ['orders' => $this->filter($all, $tab)->values()->take(100)->all(), 'counts' => $counts];
    }

    private function filter(Collection $rows, string $tab): Collection
    {
        return match ($tab) {
            'attention' => $rows->filter(fn (array $row) => $row['issues'] !== []),
            'to_prepare' => $rows->filter(fn (array $row) => $row['issues'] === [] && $row['fulfillment'] !== 'complete'),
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
        if ($pending = data_get($order->meta, 'arevantes_refund_pending')) {
            $issues[] = 'Devolución parcial: '.$pending;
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
            'warehouse' => $link?->warehouse?->name,
            'fulfillment' => $document?->fulfillment_status,
            'sales_document' => $document ? ['id' => $document->id, 'number' => $document->number] : null,
            'invoice' => $link?->invoice ? ['id' => $link->invoice->id, 'number' => $link->invoice->number, 'issued' => $link->invoice->locked_at !== null, 'simplified' => $link->invoice->invoice_kind === 'simplified'] : null,
            'issues' => $issues,
        ];
    }
}
