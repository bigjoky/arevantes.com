<?php

namespace App\Services\Store;

use App\Models\BankReconciliation;
use App\Models\SalesDocument;
use App\Models\SalesDocumentPayment;
use App\Models\Store\StoreOrderLink;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Lunar\Models\Order;

/**
 * Resumen mensual de la tienda online con datos de Arevantes: ventas facturadas
 * (base e IVA de las facturas WEB/WEBS emitidas y sus abonos), reparto por tipo de
 * cliente y entrega, artículos más vendidos y cobros de la pasarela por día con lo
 * que ya está conciliado con el banco.
 */
class StoreSalesSummary
{
    /** @return array<string, mixed> */
    public function month(CarbonImmutable $month): array
    {
        $from = $month->startOfMonth();
        $to = $month->endOfMonth();
        $links = StoreOrderLink::query()->whereNotNull('invoice_id')->get(['lunar_order_id', 'invoice_id'])->keyBy('invoice_id');
        $invoices = SalesDocument::query()->whereIn('id', $links->keys())->whereNotNull('locked_at')
            ->whereBetween('issue_date', [$from->toDateString(), $to->toDateString()])->with('lines.product:id,sku,name')->get();
        $creditNotes = SalesDocument::query()->where('type', 'credit_note')->whereIn('source_document_id', $links->keys())->whereNotNull('locked_at')
            ->whereBetween('issue_date', [$from->toDateString(), $to->toDateString()])->get();
        $orders = Order::query()->whereIn('id', $invoices->map(fn ($invoice) => $links[$invoice->id]->lunar_order_id))->with('shippingLines')->get()->keyBy('id');
        $byInvoice = $invoices->mapWithKeys(fn ($invoice) => [$invoice->id => $orders->get($links[$invoice->id]->lunar_order_id)]);

        $base = fn (Collection $documents) => round($documents->sum(fn ($document) => (float) $document->amount - (float) $document->tax_amount), 2);
        $group = fn (callable $key) => $invoices->groupBy(fn ($invoice) => $key($invoice, $byInvoice[$invoice->id]))
            ->map(fn ($rows, $name) => ['key' => (string) $name, 'orders' => $rows->count(), 'base' => $base($rows)])->values()->all();

        return [
            'month' => $from->format('Y-m'),
            'totals' => [
                'orders' => $invoices->count(),
                'base' => $base($invoices),
                'vat' => round((float) $invoices->sum('tax_amount'), 2),
                'total' => round((float) $invoices->sum('amount'), 2),
                'average' => $invoices->isEmpty() ? null : round((float) $invoices->sum('amount') / $invoices->count(), 2),
                'credit_notes' => $creditNotes->count(),
                'credited' => round(abs((float) $creditNotes->sum('amount')), 2),
                'simplified' => $invoices->where('invoice_kind', 'simplified')->count(),
            ],
            'by_customer_type' => $group(fn ($invoice, ?Order $order) => data_get($order?->meta, 'checkout.customer_type') === 'business' ? 'business' : 'retail'),
            'by_delivery' => $group(fn ($invoice, ?Order $order) => str_starts_with((string) $order?->shippingLines->first()?->identifier, 'pickup-') ? 'pickup' : 'shipping'),
            'top_products' => $invoices->flatMap->lines->filter(fn ($line) => $line->product_id)->groupBy('product_id')
                ->map(fn ($lines) => [
                    'sku' => $lines->first()->product?->sku,
                    'name' => $lines->first()->product?->name ?? $lines->first()->description,
                    'quantity' => round((float) $lines->sum('quantity'), 3),
                    'base' => round($lines->sum(fn ($line) => (float) $line->subtotal - (float) $line->discount_amount), 2),
                ])->sortByDesc('base')->take(10)->values()->all(),
            'payouts' => $this->payouts($links->keys(), $from, $to),
        ];
    }

    /**
     * Cobros de la pasarela agrupados por día, con lo conciliado con movimientos
     * del banco. La entidad abona los cobros de tarjeta en remesas diarias, así que
     * cada día es lo que se espera encontrar en el extracto.
     *
     * @return list<array<string, mixed>>
     */
    private function payouts(Collection $invoiceIds, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $payments = SalesDocumentPayment::query()->whereIn('sales_document_id', $invoiceIds)
            ->whereBetween('paid_at', [$from->toDateString(), $to->toDateString()])->get();
        $reconciled = BankReconciliation::query()->whereIn('sales_document_payment_id', $payments->pluck('id'))->with('transaction')->get()
            ->groupBy('sales_document_payment_id')->map(fn ($rows) => $rows->sum(fn ($row) => (float) $row->effectiveAmount()));

        return $payments->groupBy(fn ($payment) => $payment->paid_at->format('Y-m-d'))->sortKeys()
            ->map(function ($rows, $day) use ($reconciled) {
                $amount = round((float) $rows->sum('amount'), 2);
                $matched = round($rows->sum(fn ($payment) => min((float) $payment->amount, (float) ($reconciled[$payment->id] ?? 0))), 2);

                return [
                    'date' => $day,
                    'payments' => $rows->count(),
                    // Stripe abona por su cuenta (remesas propias): va aparte de la tarjeta de Redsys.
                    'card' => round((float) $rows->where('method', 'card')->reject(fn ($payment) => str_starts_with((string) $payment->reference, 'Stripe '))->sum('amount'), 2),
                    'stripe' => round((float) $rows->filter(fn ($payment) => str_starts_with((string) $payment->reference, 'Stripe '))->sum('amount'), 2),
                    'bizum' => round((float) $rows->where('method', 'other')->sum('amount'), 2),
                    'amount' => $amount,
                    'reconciled' => $matched,
                    'pending' => round($amount - $matched, 2),
                ];
            })->values()->all();
    }
}
