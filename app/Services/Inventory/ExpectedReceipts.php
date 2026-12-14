<?php

namespace App\Services\Inventory;

use App\Models\PurchaseDocument;
use App\Models\PurchaseDocumentLine;
use Illuminate\Database\Eloquent\Builder;

/** Pedidos con material por llegar, del más atrasado al más lejano; sin fecha, al final. */
class ExpectedReceipts
{
    public const FILTERS = ['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'], 'q' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1']];

    private const EXPECTED_ON = 'coalesce(supplier_confirmed_delivery_date, expected_delivery_date)';

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<PurchaseDocument>
     */
    public function query(array $filters = []): Builder
    {
        return PurchaseDocument::with(['supplier:id,legal_name,trade_name', 'destinationWarehouse:id,code,name', 'installation:id,project_reference,site_name', 'workOrder:id,number', 'lines.product:id,track_stock'])
            ->where('type', 'purchase_order')->whereIn('status', ['ordered', 'partially_received'])
            ->whereHas('lines', fn ($lines) => $lines->whereColumn('received_quantity', '<', 'quantity')->whereHas('product', fn ($product) => $product->where('track_stock', true)))
            ->when($filters['from'] ?? null, fn ($query, $date) => $query->whereRaw('date('.self::EXPECTED_ON.') >= ?', [$date]))
            ->when($filters['to'] ?? null, fn ($query, $date) => $query->whereRaw('date('.self::EXPECTED_ON.') <= ?', [$date]))
            ->when($filters['q'] ?? null, function ($query, string $search): void {
                $like = '%'.mb_strtolower($search).'%';
                $query->where(fn ($any) => $any->whereRaw('lower(number) like ?', [$like])
                    ->orWhereHas('supplier', fn ($supplier) => $supplier->whereRaw('lower(legal_name) like ?', [$like])->orWhereRaw('lower(trade_name) like ?', [$like]))
                    ->orWhereHas('lines', fn ($lines) => $lines->whereRaw('lower(description) like ?', [$like])));
            })
            ->orderByRaw('case when '.self::EXPECTED_ON.' is null then 1 else 0 end')->orderByRaw(self::EXPECTED_ON)->orderBy('id');
    }

    /** @return array<string, mixed> */
    public function present(PurchaseDocument $order): array
    {
        $order->loadMissing(['supplier:id,legal_name,trade_name', 'destinationWarehouse:id,code,name', 'installation:id,project_reference,site_name', 'workOrder:id,number', 'lines.product:id,track_stock']);
        $expected = $order->supplier_confirmed_delivery_date ?? $order->expected_delivery_date;
        $pending = $order->lines->map(self::pending(...))->filter(fn (float $quantity) => $quantity > 0);

        return [
            'id' => $order->id,
            'number' => $order->number,
            'status' => $order->status,
            'supplier' => $order->supplier?->trade_name ?: $order->supplier?->legal_name,
            'expected_on' => $expected?->toDateString(),
            'is_late' => $pending->isNotEmpty() && in_array($order->status, ['ordered', 'partially_received'], true) && $expected !== null && $expected->toDateString() < today()->toDateString(),
            'destination_warehouse' => $order->destinationWarehouse?->only(['id', 'code', 'name']),
            'installation' => $order->installation ? ['id' => $order->installation->id, 'reference' => $order->installation->project_reference ?: $order->installation->site_name ?: '#'.$order->installation->id] : null,
            'work_order' => $order->workOrder?->only(['id', 'number']),
            'pending_lines' => $pending->count(),
            'pending_units' => round($pending->sum(), 3),
        ];
    }

    /** Solo se reciben productos con control de existencias. */
    public static function pending(PurchaseDocumentLine $line): float
    {
        return $line->product?->track_stock ? max(0.0, round((float) $line->quantity - (float) $line->received_quantity, 3)) : 0.0;
    }
}
