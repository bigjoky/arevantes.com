<?php

namespace App\Services\Store;

use App\Models\Person;
use App\Models\Product;
use App\Models\SalesDocument;
use App\Models\Store\StoreBuyer;
use App\Models\Store\StoreOrderLink;
use App\Models\Store\StoreTaxClassLink;
use App\Models\TaxRate;
use App\Services\Documents\DocumentNumber;
use App\Services\Inventory\SalesStockAllocator;
use App\Services\Quotes\QuoteCalculator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lunar\Models\Order;
use Lunar\Models\OrderLine;
use Lunar\Models\TaxClass;

/**
 * Pedido web pagado → pedido de venta de Arevantes (borrador, entrega pendiente)
 * con reserva de stock en un almacén de la tienda. Idempotente por pedido Lunar.
 * El cobro y la factura son de la fase 4 (Arevantes solo cobra contra facturas).
 */
class StoreSalesOrder
{
    public const DATA_SOURCE = 'store_web';

    public function __construct(
        private DocumentNumber $numbers,
        private QuoteCalculator $calculator,
        private SalesStockAllocator $allocator,
        private StoreStockSync $stock,
    ) {}

    public function create(int $orderId): StoreOrderLink
    {
        return DB::transaction(function () use ($orderId): StoreOrderLink {
            $order = Order::query()->lockForUpdate()->with(['lines', 'billingAddress', 'shippingAddress', 'transactions'])->findOrFail($orderId);
            $link = StoreOrderLink::firstOrNew(['lunar_order_id' => $order->id]);
            if ($link->sales_document_id) {
                return $link;
            }
            abort_unless($order->placed_at !== null, 422, 'El pedido web no está pagado.');

            $person = $this->person($order);
            $document = $this->document($order, $person);
            [$stockStatus, $warehouseId] = $this->reserve($document, $order);
            $link->fill(['sales_document_id' => $document->id, 'person_id' => $person->id, 'stock_status' => $stockStatus, 'warehouse_id' => $warehouseId, 'last_error' => null])->save();
            $order->update(['meta' => [...(array) ($order->meta ?? []), 'arevantes_sales_document' => $document->number, 'arevantes_stock_status' => $stockStatus]]);
            if ($stockStatus === 'pending') {
                DB::afterCommit(fn () => app(StoreStaffAlerts::class)->send('stock_pending', ['reference' => (string) $order->reference]));
            }

            return $link;
        });
    }

    private function person(Order $order): Person
    {
        $details = (array) ($order->meta['checkout'] ?? []);
        $buyer = ($id = $order->meta['store_buyer_id'] ?? null) ? StoreBuyer::find($id) : null;
        $email = mb_strtolower(trim((string) ($details['email'] ?? $buyer?->email ?? '')));
        $business = ($details['customer_type'] ?? 'retail') === 'business';

        // Solo se reutilizan clientes creados por la tienda: nunca se enlaza un
        // pedido web con un cliente de Arevantes por coincidencia de correo.
        $person = $buyer?->person_id ? Person::find($buyer->person_id) : null;
        $person ??= Person::query()->where('category', 'customer')->where('data_source', self::DATA_SOURCE)->whereRaw('lower(email) = ?', [$email])->first();

        $address = $order->billingAddress;
        $attributes = [
            'customer_type' => $business ? 'business' : 'residential',
            'first_name' => (string) ($details['name'] ?? $buyer?->name ?? $email),
            'company_name' => $business ? ($details['company_name'] ?? null) : null,
            'tax_id' => filled($details['tax_identifier'] ?? null) ? $details['tax_identifier'] : null,
            'phone' => $details['phone'] ?? null,
            'address_line_1' => $address?->line_one,
            'city' => $address?->city,
            'postal_code' => $address?->postcode,
            'country' => 'ES',
        ];
        if (! $person) {
            $person = Person::create([...$attributes, 'category' => 'customer', 'lifecycle_status' => 'active', 'email' => $email, 'data_source' => self::DATA_SOURCE, 'lead_source' => 'Tienda online']);
        } else {
            $person->update(array_filter($attributes, fn ($value) => filled($value)));
        }
        if ($buyer && ! $buyer->person_id) {
            $buyer->forceFill(['person_id' => $person->id])->save();
        }

        return $person;
    }

    private function document(Order $order, Person $person): SalesDocument
    {
        $default = $this->shippingTaxRate();
        $lines = $order->lines->map(function (OrderLine $line) use ($default): ?array {
            $total = $line->total->value / 100;
            if ($line->type === 'shipping') {
                return $total > 0 ? [
                    'product_id' => null, 'unit_id' => null, 'tax_rate_id' => $default?->id, 'description' => $line->description,
                    'quantity' => 1, 'unit_price' => $line->sub_total->value / 100, 'discount_percent' => 0,
                    'tax_percent' => (float) ($default?->rate ?? 0), 'total_with_tax' => $total,
                ] : null;
            }
            // Un pack entra en Arevantes como sus unidades: el stock y las reservas van por unidad.
            $format = app(StoreFormats::class)->resolve((int) $line->purchasable_id);
            $product = $format['link']->product ?? new Product;
            $units = $format['units'] ?? 1;
            $rate = $product->tax_rate_id ? TaxRate::find($product->tax_rate_id) : $default;
            $name = $product->name ?? $line->description;

            return [
                'product_id' => $product->id, 'unit_id' => $product->unit_id, 'tax_rate_id' => $rate?->id,
                'description' => ($format['label'] ?? null) ? sprintf('%s (%d × %s)', $name, (int) $line->quantity, $format['label']) : $name,
                'quantity' => (int) $line->quantity * $units,
                'unit_price' => round($line->unit_price->value / 100 / $units, 2),
                // Las promociones de la tienda quedan como descuento de la línea; el total manda.
                'discount_percent' => $line->sub_total->value > 0 ? round($line->discount_total->value / $line->sub_total->value * 100, 2) : 0,
                'tax_percent' => (float) ($rate?->rate ?? 0), 'total_with_tax' => $total,
            ];
        })->filter()->values()->all();
        $totals = $this->calculator->calculate($lines);
        $payment = $order->transactions->firstWhere(fn ($transaction) => $transaction->type === 'capture' && $transaction->success);
        $shipping = $order->shippingLines->first()?->description;
        $issued = $this->numbers->next('order', today());

        $document = SalesDocument::create([
            ...array_diff_key($totals, ['lines' => true]),
            'type' => 'order', 'person_id' => $person->id, 'document_series_id' => $issued['series']->id, 'number' => $issued['number'],
            'status' => 'draft', 'fulfillment_status' => 'pending', 'billing_status' => 'pending', 'issue_date' => today(),
            'customer_snapshot' => $person->customerSnapshot(),
            'notes' => trim(implode("\n", array_filter([
                'Pedido web '.$order->reference.' (Suministros Arevantes).',
                $payment ? ($payment->driver === 'stripe'
                    ? sprintf('Pagado con Stripe: %s € · pago %s.', number_format($payment->amount->value / 100, 2, ',', '.'), $payment->meta['payment_intent'] ?? $payment->reference)
                    : sprintf('Pagado con Redsys: %s € · pedido %s · autorización %s.', number_format($payment->amount->value / 100, 2, ',', '.'), $payment->reference, $payment->meta['authorisation_code'] ?? '—')) : null,
                $shipping ? 'Entrega: '.$shipping.'.' : null,
                ! str_starts_with((string) $order->shippingLines->first()?->identifier, 'pickup-') && $order->shippingAddress && $order->shippingAddress->line_one !== $order->billingAddress?->line_one ? 'Dirección de envío: '.$order->shippingAddress->line_one.', '.$order->shippingAddress->postcode.' '.$order->shippingAddress->city.'.' : null,
            ]))),
        ]);
        $document->lines()->createMany($totals['lines']);

        return $document;
    }

    /** @return array{0: string, 1: ?int} */
    /**
     * Reserva el pedido web. Primero en un solo almacén (el de recogida, si lo hay),
     * para que salga en una única expedición. Si ninguno lo cubre entero pero entre
     * los almacenes de la web sí, se reparte. Si ni así, no se reserva nada y queda
     * pendiente de stock para que el personal decida.
     *
     * @return array{0: string, 1: ?int}
     */
    private function reserve(SalesDocument $document, Order $order): array
    {
        $document->load('lines.product');
        if (! $document->lines->contains(fn ($line) => $line->product?->track_stock)) {
            return ['not_needed', null];
        }
        $pickup = str_starts_with((string) ($order->shippingLines->first()?->identifier ?? ''), 'pickup-') ? substr($order->shippingLines->first()->identifier, 7) : null;
        $warehouses = $this->stock->warehouses()->sortBy(fn ($warehouse) => $warehouse->code === $pickup ? 0 : 1)->values();
        foreach ($warehouses as $warehouse) {
            try {
                $this->allocator->reserve($document, $warehouse);

                return ['reserved', $warehouse->id];
            } catch (ValidationException) {
                continue;
            }
        }

        $missing = $this->allocator->missing($document);
        $coverable = collect($missing)->every(fn (float $quantity, int $productId) => $warehouses->sum(fn ($warehouse) => $this->allocator->free($warehouse->id, $productId)) >= $quantity);
        if (! $coverable) {
            return ['pending', null];
        }
        $first = null;
        foreach ($warehouses as $warehouse) {
            if ($this->allocator->missing($document) === []) {
                break;
            }
            if ($this->allocator->reserveAvailable($document, $warehouse) !== []) {
                $first ??= $warehouse->id;
            }
        }

        return $this->allocator->missing($document) === [] ? ['reserved', $first] : ['pending', $first];
    }

    private function shippingTaxRate(): ?TaxRate
    {
        $class = TaxClass::getDefault();
        $rateId = $class ? StoreTaxClassLink::where('lunar_tax_class_id', $class->id)->value('tax_rate_id') : null;

        return $rateId ? TaxRate::find($rateId) : TaxRate::where('is_default', true)->first();
    }
}
