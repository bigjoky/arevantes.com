<?php

namespace Tests\Feature\Store;

use App\Jobs\Store\CreateStoreSalesOrder;
use App\Models\JournalEntry;
use App\Models\Person;
use App\Models\Product;
use App\Models\ProductBrand;
use App\Models\ProductPack;
use App\Models\SalesDocument;
use App\Models\SalesDocumentPayment;
use App\Models\StockReservation;
use App\Models\Store\StoreOrderLink;
use App\Models\Store\StoreProductLink;
use App\Models\Store\StoreSetting;
use App\Models\TaxRate;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Notifications\Store\StoreOrderConfirmed;
use App\Notifications\Store\StoreOrderProgress;
use App\Notifications\StoreOrderNotification;
use App\Services\Inventory\StockLedger;
use App\Services\Store\Redsys\RedsysGateway;
use App\Services\Store\Redsys\RedsysSignatureException;
use App\Services\Store\StoreCatalogPublisher;
use App\Services\Store\StoreInvoicing;
use App\Services\Store\StoreSalesOrder;
use App\Services\Store\StoreStockSync;
use App\Services\Tax\VatReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Lunar\FieldTypes\Text;
use Lunar\FieldTypes\TranslatedText;
use Lunar\Models\Collection;
use Lunar\Models\CollectionGroup;
use Lunar\Models\CustomerGroup;
use Lunar\Models\Discount;
use Lunar\Models\Order;
use Lunar\Models\Price;
use Lunar\Models\Transaction;
use Tests\TestCase;

class StorePaymentTest extends TestCase
{
    use RefreshDatabase;

    // Clave pública del entorno de pruebas de Redsys (no es un secreto).
    private const TEST_KEY = 'sq7HjrUOBfKmC576ILgskD5srU870gJ7';

    private Warehouse $warehouse;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'store.enabled' => true,
            'store.shipping.peninsula' => '6.05',
            'store.shipping.pickup' => '0',
            'store.redsys' => ['environment' => 'test', 'merchant_code' => '999008881', 'terminal' => '1', 'secret' => self::TEST_KEY, 'merchant_name' => 'Suministros Arevantes', 'bizum' => false],
        ]);
        StoreSetting::current()->update(['terms_of_sale' => 'Condiciones de prueba.', 'terms_updated_at' => now(), 'withdrawal_policy' => 'Desistimiento de prueba.', 'withdrawal_updated_at' => now()]);
        $this->warehouse = Warehouse::create(['code' => 'BAE', 'name' => 'Baena', 'address' => 'Calle Mayor 1', 'postal_code' => '14850', 'city' => 'Baena', 'is_default' => true, 'is_usable' => true, 'is_active' => true]);
        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    private function published(float $stock = 7): StoreProductLink
    {
        $product = Product::create([
            'type' => 'product', 'sku' => 'MT-16', 'name' => 'Magnetotérmico 16 A', 'description' => 'Curva C',
            'unit_id' => Unit::firstOrFail()->id, 'tax_rate_id' => TaxRate::where('is_default', true)->firstOrFail()->id,
            'sale_price' => 12.5, 'cost_price' => 6, 'track_stock' => true, 'is_active' => true, 'business_lines' => ['supplies_store'],
        ]);
        app(StockLedger::class)->post(['type' => 'receipt', 'warehouse_id' => $this->warehouse->id, 'lines' => [['product_id' => $product->id, 'quantity' => $stock, 'unit_cost' => 6]]], $this->admin->id);

        return app(StoreCatalogPublisher::class)->publish($product, $this->admin)->fresh();
    }

    /** Carrito con 2 unidades y entrega a península guardada; devuelve los parámetros enviados a Redsys. */
    private function checkoutAndPay(string $delivery = 'ship-peninsula'): array
    {
        $link = $this->published();
        $this->post('/tienda/carrito/lineas', ['variant_id' => $link->lunar_variant_id, 'quantity' => 2])->assertSessionHasNoErrors();
        $this->post('/tienda/pedido', [
            'customer_type' => 'retail', 'name' => 'Ana Ruiz', 'company_name' => '', 'tax_identifier' => '', 'email' => 'Ana@Example.test',
            'phone' => '600000000', 'delivery' => $delivery, 'line_one' => 'Calle Real 3', 'postcode' => '14850', 'city' => 'Baena',
        ])->assertSessionHasNoErrors();

        $fields = null;
        $this->post('/tienda/pedido/pago', ['method' => 'card', 'accept_terms' => true])->assertOk()->assertInertia(function (Assert $page) use (&$fields) {
            $page->component('store/pay')->where('endpoint', 'https://sis-t.redsys.es:25443/sis/realizarPago');
            $fields = $page->toArray()['props']['fields'];
        });
        $this->assertSame('HMAC_SHA256_V1', $fields['Ds_SignatureVersion']);
        $params = json_decode(base64_decode($fields['Ds_MerchantParameters']), true);
        // La firma enviada es la que calcularía Redsys con la clave del comercio.
        $this->assertSame($this->signature($fields['Ds_MerchantParameters'], $params['DS_MERCHANT_ORDER'], urlSafe: false), $fields['Ds_Signature']);

        return $params;
    }

    /** Implementación independiente de la firma de Redsys (3DES + HMAC-SHA256). */
    private function signature(string $encoded, string $order, bool $urlSafe = true): string
    {
        $key = openssl_encrypt(str_pad($order, (int) ceil(strlen($order) / 8) * 8, "\0"), 'des-ede3-cbc', base64_decode(self::TEST_KEY), OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, str_repeat("\0", 8));
        $signature = base64_encode(hash_hmac('sha256', $encoded, $key, true));

        return $urlSafe ? strtr($signature, '+/', '-_') : $signature;
    }

    private function redsysResponse(array $request, string $code = '0000', ?string $amount = null): array
    {
        $encoded = strtr(base64_encode(json_encode([
            'Ds_Date' => '15%2F12%2F2026', 'Ds_Hour' => '12%3A00', 'Ds_Amount' => $amount ?? $request['DS_MERCHANT_AMOUNT'], 'Ds_Currency' => '978',
            'Ds_Order' => $request['DS_MERCHANT_ORDER'], 'Ds_MerchantCode' => '999008881', 'Ds_Terminal' => '1', 'Ds_Response' => $code,
            'Ds_AuthorisationCode' => '123456', 'Ds_TransactionType' => '0', 'Ds_Card_Number' => '454881******0003', 'Ds_Card_Country' => '724',
        ])), '+/', '-_');

        return ['Ds_SignatureVersion' => 'HMAC_SHA256_V1', 'Ds_MerchantParameters' => $encoded, 'Ds_Signature' => $this->signature($encoded, $request['DS_MERCHANT_ORDER'])];
    }

    public function test_checkout_offers_payment_only_with_a_configured_terminal(): void
    {
        $link = $this->published();
        $this->post('/tienda/carrito/lineas', ['variant_id' => $link->lunar_variant_id, 'quantity' => 1]);
        $this->get('/tienda/pedido')->assertInertia(fn (Assert $page) => $page->where('payment.available', true)->where('payment.methods', ['card']));

        config(['store.redsys.secret' => null]);
        $this->get('/tienda/pedido')->assertInertia(fn (Assert $page) => $page->where('payment.available', false));
        $this->post('/tienda/pedido/pago', ['method' => 'card', 'accept_terms' => true])->assertSessionHasErrors('payment');
        $this->assertSame(0, Order::count());
    }

    public function test_paying_requires_saved_details_and_delivery(): void
    {
        $link = $this->published();
        $this->post('/tienda/carrito/lineas', ['variant_id' => $link->lunar_variant_id, 'quantity' => 1]);

        $this->post('/tienda/pedido/pago', ['method' => 'card', 'accept_terms' => true])->assertSessionHasErrors('payment');
        $this->post('/tienda/pedido/pago', ['method' => 'bizum', 'accept_terms' => true])->assertSessionHasErrors('payment');
    }

    public function test_a_signed_notification_confirms_the_order_once_and_creates_the_sales_order_with_a_reservation(): void
    {
        $request = $this->checkoutAndPay();
        $this->assertSame('3630', $request['DS_MERCHANT_AMOUNT']); // 2 × 15,13 + 6,05 envío
        $this->assertSame('978', $request['DS_MERCHANT_CURRENCY']);
        $this->assertStringEndsWith('/tienda/redsys/notificacion', $request['DS_MERCHANT_MERCHANTURL']);
        $order = Order::firstOrFail();
        $this->assertNull($order->placed_at);

        $notification = $this->redsysResponse($request);
        $this->post('/tienda/redsys/notificacion', $notification)->assertOk()->assertSee('OK');
        $this->post('/tienda/redsys/notificacion', $notification)->assertOk(); // reintento de Redsys
        $this->get('/tienda/pedido/pago/ok?'.http_build_query($notification))->assertRedirect('/tienda/pedido/confirmado');

        $order->refresh();
        $this->assertNotNull($order->placed_at);
        $this->assertSame('payment-received', $order->status);
        $capture = Transaction::where('type', 'capture')->sole();
        $this->assertTrue((bool) $capture->success);
        $this->assertSame('0003', $capture->last_four);
        $this->assertSame('123456', $capture->meta['authorisation_code']);

        $link = StoreOrderLink::sole();
        $this->assertSame('reserved', $link->stock_status);
        $document = SalesDocument::with('lines')->findOrFail($link->sales_document_id);
        $this->assertSame('order', $document->type);
        $this->assertSame('pending', $document->fulfillment_status);
        $this->assertSame('36.30', $document->amount);
        $this->assertCount(2, $document->lines); // artículo y envío
        $this->assertStringContainsString($order->reference, $document->notes);
        $this->assertSame(2.0, (float) StockReservation::where('sales_document_id', $document->id)->sum('quantity'));
        $person = Person::findOrFail($document->person_id);
        $this->assertSame('ana@example.test', $person->email);
        $this->assertSame('store_web', $person->data_source);
        $this->assertSame(1, SalesDocument::where('type', 'order')->count());

        $this->get('/tienda/pedido/confirmado')->assertInertia(fn (Assert $page) => $page
            ->component('store/order-complete')->where('order.status', 'paid')->where('order.total', 36.3));
        $this->get('/tienda/carrito')->assertInertia(fn (Assert $page) => $page->has('cart.lines', 0));
    }

    public function test_tampered_or_unknown_notifications_change_nothing(): void
    {
        $request = $this->checkoutAndPay();
        $notification = $this->redsysResponse($request);

        $this->post('/tienda/redsys/notificacion', [...$notification, 'Ds_Signature' => $this->signature($notification['Ds_MerchantParameters'], 'OTRO00000000')])->assertStatus(400);
        $this->post('/tienda/redsys/notificacion', $this->redsysResponse($request, amount: '1'))->assertOk();

        $this->assertNull(Order::firstOrFail()->placed_at);
        $this->assertSame('failed', Transaction::sole()->status);
        $this->assertSame(0, SalesDocument::count());
    }

    public function test_a_denied_payment_keeps_the_cart_and_allows_a_new_attempt(): void
    {
        $request = $this->checkoutAndPay();
        $this->get('/tienda/pedido/pago/ko?'.http_build_query($this->redsysResponse($request, '0190')))->assertRedirect('/tienda/pedido');

        $this->assertNull(Order::firstOrFail()->placed_at);
        $this->get('/tienda/carrito')->assertInertia(fn (Assert $page) => $page->has('cart.lines', 1));

        $this->post('/tienda/pedido/pago', ['method' => 'card', 'accept_terms' => true])->assertOk();
        $this->assertSame(1, Order::count());
        $this->assertSame(2, Transaction::count());
        $this->assertSame(0, SalesDocument::count());
    }

    public function test_without_free_stock_the_sales_order_stays_pending_of_stock(): void
    {
        $request = $this->checkoutAndPay();
        $product = Product::where('sku', 'MT-16')->firstOrFail();
        StockReservation::create(['warehouse_id' => $this->warehouse->id, 'product_id' => $product->id, 'quantity' => 6, 'status' => 'active']);

        $this->post('/tienda/redsys/notificacion', $this->redsysResponse($request))->assertOk();

        $link = StoreOrderLink::sole();
        $this->assertSame('pending', $link->stock_status);
        $this->assertNotNull($link->sales_document_id);
        $this->assertSame('pending', Order::firstOrFail()->meta['arevantes_stock_status']);
    }

    /** Paga el carrito (2 × 15,13 + 6,05 = 36,30 €) y devuelve la factura emitida, si la hay. */
    private function paidOrder(array $checkout = []): ?SalesDocument
    {
        $request = $this->checkoutAndPay(...$checkout);
        $this->post('/tienda/redsys/notificacion', $this->redsysResponse($request))->assertOk();

        return SalesDocument::where('type', 'invoice')->first();
    }

    private function assertBalancedEntries(SalesDocument|SalesDocumentPayment $source): void
    {
        $entries = JournalEntry::with('lines')->whereMorphedTo('source', $source)->get();
        $this->assertNotEmpty($entries);
        foreach ($entries as $entry) {
            $this->assertEquals(round((float) $entry->lines->sum('debit'), 2), round((float) $entry->lines->sum('credit'), 2));
        }
    }

    public function test_a_paid_retail_order_gets_a_simplified_invoice_with_its_receipt_once(): void
    {
        $invoice = $this->paidOrder();

        $this->assertNotNull($invoice);
        $this->assertSame('simplified', $invoice->invoice_kind);
        $this->assertMatchesRegularExpression('/^WEBS-\d{4}-00001$/', $invoice->number);
        $this->assertSame('paid', $invoice->status);
        $this->assertNotNull($invoice->locked_at);
        $this->assertNotNull($invoice->archived_pdf_hash);
        $this->assertSame('36.30', $invoice->amount);
        $this->assertSame('36.30', $invoice->paid_amount);
        $order = SalesDocument::where('type', 'order')->sole();
        $this->assertSame($order->id, $invoice->source_document_id);
        $this->assertSame('complete', $order->billing_status);
        $this->assertSame('pending', $order->fulfillment_status); // la entrega sigue su curso
        $payment = SalesDocumentPayment::sole();
        $this->assertSame('card', $payment->method);
        $this->assertSame('36.30', $payment->amount);
        $this->assertBalancedEntries($invoice);
        $this->assertBalancedEntries($payment);
        $this->assertSame($invoice->number, Order::firstOrFail()->meta['arevantes_invoice']);
        $this->assertNull(StoreOrderLink::sole()->last_error);

        // Un reintento del trabajo no duplica factura, cobro ni asientos.
        $entries = JournalEntry::count();
        CreateStoreSalesOrder::dispatchSync(Order::firstOrFail()->id);
        $this->assertSame(1, SalesDocument::where('type', 'invoice')->count());
        $this->assertSame(1, SalesDocumentPayment::count());
        $this->assertSame($entries, JournalEntry::count());

        $this->actingAs($this->admin)->get('/sales/'.$invoice->id.'/pdf')->assertOk();

        // Entra en el libro de IVA repercutido del trimestre y cuadra con el diario.
        $vat = app(VatReport::class)->make((int) $invoice->issue_date->year, $invoice->issue_date->quarter);
        $row = collect($vat['issued'])->firstWhere('number', $invoice->number);
        $this->assertNotNull($row);
        $this->assertEqualsWithDelta((float) $invoice->tax_amount, $vat['summary']['outputVat'], 0.001);
        $this->assertTrue($vat['accountingCheck']['matches']);
    }

    public function test_a_retail_customer_who_gives_a_tax_id_gets_a_complete_invoice(): void
    {
        $this->published();
        $link = StoreProductLink::firstOrFail();
        $this->post('/tienda/carrito/lineas', ['variant_id' => $link->lunar_variant_id, 'quantity' => 1])->assertSessionHasNoErrors();
        $this->post('/tienda/pedido', [
            'name' => 'Ana Ruiz', 'tax_identifier' => '12345678Z', 'email' => 'ana@example.test', 'phone' => '600000000',
            'delivery' => 'pickup-BAE', 'line_one' => 'Calle Real 3', 'postcode' => '14850', 'city' => 'Baena',
        ])->assertSessionHasNoErrors();
        $fields = null;
        $this->post('/tienda/pedido/pago', ['method' => 'card', 'accept_terms' => true])->assertOk()->assertInertia(function (Assert $page) use (&$fields) {
            $fields = $page->toArray()['props']['fields'];
        });
        $request = json_decode(base64_decode($fields['Ds_MerchantParameters']), true);
        $this->post('/tienda/redsys/notificacion', $this->redsysResponse($request))->assertOk();

        $invoice = SalesDocument::where('type', 'invoice')->sole();
        $this->assertSame('complete', $invoice->invoice_kind);
        $this->assertMatchesRegularExpression('/^WEB-\d{4}-00001$/', $invoice->number);
        $this->assertSame('12345678Z', $invoice->customer_snapshot['tax_id'] ?? null);
    }

    public function test_above_the_simplified_limit_without_tax_id_the_invoice_waits_for_staff(): void
    {
        config(['store.simplified_invoice_limit' => 20]);
        $invoice = $this->paidOrder();

        $this->assertNotNull($invoice);
        $this->assertSame('draft', $invoice->status);
        $this->assertNull($invoice->locked_at);
        $this->assertSame('complete', $invoice->invoice_kind);
        $this->assertSame('web_invoice', $invoice->numbering_series);
        // El cobro queda registrado como anticipo sobre el borrador.
        $this->assertSame('36.30', SalesDocumentPayment::sole()->amount);
        $this->assertStringContainsString('NIF', StoreOrderLink::sole()->last_error);
    }

    public function test_a_full_refund_issues_the_credit_note_and_a_partial_one_is_flagged(): void
    {
        $invoice = $this->paidOrder();
        $capture = Transaction::where('type', 'capture')->sole();
        Http::fake(function ($httpRequest) {
            $sent = json_decode(base64_decode($httpRequest['Ds_MerchantParameters']), true);
            $encoded = strtr(base64_encode(json_encode(['Ds_Order' => $sent['DS_MERCHANT_ORDER'], 'Ds_Amount' => $sent['DS_MERCHANT_AMOUNT'], 'Ds_Response' => '0900'])), '+/', '-_');

            return Http::response(['Ds_SignatureVersion' => 'HMAC_SHA256_V1', 'Ds_MerchantParameters' => $encoded, 'Ds_Signature' => $this->signature($encoded, $sent['DS_MERCHANT_ORDER'])]);
        });

        $this->assertTrue($capture->refund(1513)->success);
        $this->assertSame(0, SalesDocument::where('type', 'credit_note')->count());
        $this->assertStringContainsString($invoice->number, Order::firstOrFail()->meta['arevantes_refund_pending']);
        $this->assertSame('payment-received', Order::firstOrFail()->status);
        $this->assertSame(1, StockReservation::where('status', 'active')->count());

        $this->assertTrue($capture->refund(2117)->success);
        $credit = SalesDocument::where('type', 'credit_note')->sole();
        $this->assertSame('-36.30', $credit->amount);
        $this->assertNotNull($credit->locked_at);
        $this->assertSame($invoice->id, $credit->source_document_id);
        $this->assertBalancedEntries($credit);
        $meta = Order::firstOrFail()->meta;
        $this->assertSame($credit->number, $meta['arevantes_credit_note']);
        $this->assertArrayNotHasKey('arevantes_refund_pending', (array) $meta);
        // Devuelto entero: el pedido pasa a «Devuelto», la reserva se libera y vuelve a la web.
        $this->assertSame('refunded', Order::firstOrFail()->status);
        $this->assertSame(0, StockReservation::where('status', 'active')->count());
        $this->assertStringContainsString('Devolución total', StockReservation::where('status', 'released')->sole()->release_reason);
        $this->assertSame(7, StoreProductLink::sole()->fresh()->synced_stock);
        $this->actingAs($this->admin)->get('/store/web-orders?tab=to_prepare')->assertInertia(fn (Assert $page) => $page->where('orders', fn ($orders) => collect($orders)->isEmpty()));
    }

    public function test_staff_see_web_orders_and_dispatching_marks_the_web_order_as_sent(): void
    {
        $this->paidOrder();
        $order = SalesDocument::where('type', 'order')->sole();

        $this->actingAs($this->admin)->get('/store/web-orders')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('web-orders/index')->where('tab', 'to_prepare')
            ->where('counts.attention', 0)->where('counts.to_prepare', 1)
            ->where('orders.0.sales_document.number', $order->number)
            ->where('orders.0.stock_status', 'reserved')
            ->where('orders.0.invoice.simplified', true));

        // Albarán y expedición con el flujo normal de Arevantes.
        $this->post('/sales/'.$order->id.'/convert', ['type' => 'delivery_note', 'quantities' => $order->lines->mapWithKeys(fn ($line) => [$line->id => $line->quantity])->all()])->assertSessionHasNoErrors();
        $note = SalesDocument::where('type', 'delivery_note')->sole();
        $this->post('/sales/'.$note->id.'/dispatch', ['warehouse_id' => $this->warehouse->id])->assertSessionHasNoErrors();

        $this->assertSame('complete', $order->fresh()->fulfillment_status);
        $this->assertSame('dispatched', Order::firstOrFail()->status);
        $this->get('/store/web-orders?tab=dispatched')->assertInertia(fn (Assert $page) => $page->where('counts.dispatched', 1)->has('orders', 1));
    }

    public function test_the_mobile_app_lists_web_orders_to_prepare_with_their_reservations(): void
    {
        $this->paidOrder();
        $order = Order::firstOrFail();

        Sanctum::actingAs(User::factory()->create(['role' => 'technician']), ['mobile']);
        $this->getJson('/api/mobile/v1/store/web-orders')->assertForbidden();

        Sanctum::actingAs($this->admin, ['mobile']);
        $this->getJson('/api/mobile/v1/store/web-orders')->assertOk()
            ->assertJsonPath('counts.to_prepare', 1)
            ->assertJsonPath('data.0.reference', $order->reference)
            ->assertJsonPath('data.0.warehouse', 'Baena');
        $this->getJson('/api/mobile/v1/store/web-orders/'.$order->id)->assertOk()
            ->assertJsonPath('data.lines.0.sku', 'MT-16')
            ->assertJsonPath('data.lines.0.quantity', 2)
            ->assertJsonPath('data.lines.0.reserved.0.warehouse.code', 'BAE')
            ->assertJsonPath('data.lines.0.reserved.0.quantity', 2)
            ->assertJsonPath('data.shipping_address.city', 'Baena');
        $this->getJson('/api/mobile/v1/store/web-orders/999999')->assertNotFound();
    }

    public function test_the_monthly_summary_shows_invoiced_sales_and_gateway_payments_to_reconcile(): void
    {
        $invoice = $this->paidOrder();
        $base = round((float) $invoice->amount - (float) $invoice->tax_amount, 2);

        $this->actingAs($this->admin)->get('/store/web-orders/summary')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('web-orders/summary')
            ->where('month', now('Europe/Madrid')->format('Y-m'))
            ->where('totals.orders', 1)->where('totals.base', fn ($value) => (float) $value === $base)->where('totals.simplified', 1)
            ->where('by_customer_type.0.key', 'retail')
            ->where('top_products.0.sku', 'MT-16')->where('top_products.0.quantity', 2)
            ->has('payouts', 1)
            ->where('payouts.0.amount', fn ($value) => (float) $value === (float) $invoice->amount)
            ->where('payouts.0.reconciled', 0)
            ->where('payouts.0.pending', fn ($value) => (float) $value === (float) $invoice->amount));

        $this->get('/store/web-orders/summary?month=2020-01')->assertInertia(fn (Assert $page) => $page
            ->where('totals.orders', 0)->where('totals.average', null)->has('payouts', 0));
        $this->get('/store/web-orders/summary?month=enero')->assertSessionHasErrors('month');
    }

    public function test_staff_manage_a_web_order_from_arevantes_without_the_store_panel(): void
    {
        $invoice = $this->paidOrder();
        $order = Order::firstOrFail();
        $capture = Transaction::where('type', 'capture')->sole();

        $this->actingAs($this->admin)->get('/store/web-orders/'.$order->id)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('web-orders/show')
            ->where('order.reference', $order->reference)
            ->where('order.status_label', 'Pagado')
            ->where('order.totals.total', 36.3)
            ->where('order.transactions.0.refundable', 36.3)
            ->where('order.invoice.number', $invoice->number)
            ->has('order.order_lines', 1)
            ->where('statuses.dispatched', 'Enviado'));

        $this->post('/store/web-orders/'.$order->id.'/status', ['status' => 'dispatched'])->assertSessionHasNoErrors();
        $this->assertSame('dispatched', $order->fresh()->status);
        $this->post('/store/web-orders/'.$order->id.'/status', ['status' => 'inventado'])->assertSessionHasErrors('status');

        Http::fake(function ($httpRequest) {
            $sent = json_decode(base64_decode($httpRequest['Ds_MerchantParameters']), true);
            $encoded = strtr(base64_encode(json_encode(['Ds_Order' => $sent['DS_MERCHANT_ORDER'], 'Ds_Amount' => $sent['DS_MERCHANT_AMOUNT'], 'Ds_Response' => '0900'])), '+/', '-_');

            return Http::response(['Ds_SignatureVersion' => 'HMAC_SHA256_V1', 'Ds_MerchantParameters' => $encoded, 'Ds_Signature' => $this->signature($encoded, $sent['DS_MERCHANT_ORDER'])]);
        });
        $refund = fn (array $data) => $this->post('/store/web-orders/'.$order->id.'/refund', ['transaction' => $capture->id, 'notes' => 'Devuelto en tienda', ...$data]);

        $refund(['amount' => '36.30'])->assertSessionHasErrors('confirm');
        $refund(['amount' => '50', 'confirm' => true])->assertSessionHasErrors('amount');
        $refund(['amount' => '1', 'transaction' => 999999, 'confirm' => true])->assertSessionHasErrors('transaction');
        $this->assertSame(0, Transaction::where('type', 'refund')->count());

        $refund(['amount' => '36.30', 'confirm' => true])->assertSessionHasNoErrors();
        $credit = SalesDocument::where('type', 'credit_note')->sole();
        $this->assertSame('-36.30', $credit->amount);
        $this->get('/store/web-orders/'.$order->id)->assertInertia(fn (Assert $page) => $page
            ->where('order.credit_note', $credit->number)
            ->where('order.transactions.0.refundable', 0)
            ->where('order.transactions.1.type', 'refund'));

        // Sin permiso de pedidos de la tienda no se ve ni se toca.
        $technician = User::factory()->create(['role' => 'technician']);
        $this->actingAs($technician)->get('/store/web-orders/'.$order->id)->assertForbidden();
        $this->post('/store/web-orders/'.$order->id.'/refund', ['transaction' => $capture->id, 'amount' => '1', 'confirm' => true])->assertForbidden();
    }

    public function test_the_store_dashboard_is_the_monthly_summary(): void
    {
        $this->actingAs($this->admin)->get('/store/admin')->assertRedirect(route('store.web-orders.summary'));
    }

    public function test_staff_set_store_prices_collections_and_promotions_from_arevantes(): void
    {
        $link = $this->published();
        $group = CollectionGroup::create(['name' => 'Tienda', 'handle' => 'tienda']);
        $lighting = Collection::create(['collection_group_id' => $group->id, 'attribute_data' => collect(['name' => new TranslatedText(collect(['es' => new Text('Iluminación')]))])]);
        $prices = '/catalog/products/'.$link->product_id.'/store-prices';

        $this->actingAs($this->admin)->put($prices, ['base' => ''])->assertSessionHasErrors('base');
        $this->put($prices, ['base' => '20', 'business' => '15.50', 'collections' => [$lighting->id]])->assertSessionHasNoErrors();
        $business = CustomerGroup::where('handle', 'business')->firstOrFail();
        $variantPrices = Price::where('priceable_id', $link->lunar_variant_id)->get();
        $this->assertSame(2000, $variantPrices->firstWhere('customer_group_id', null)->getRawOriginal('price'));
        $this->assertSame(1550, $variantPrices->firstWhere('customer_group_id', $business->id)->getRawOriginal('price'));
        $this->assertSame([$lighting->id], $link->lunarProduct->collections()->pluck('lunar_collections.id')->all());

        // Sin precio de empresa, la empresa paga el precio web.
        $this->put($prices, ['base' => '20', 'business' => '', 'collections' => [$lighting->id]])->assertSessionHasNoErrors();
        $this->assertNull(Price::where('priceable_id', $link->lunar_variant_id)->where('customer_group_id', $business->id)->first());

        $this->post('/store/discounts', ['name' => 'Sin nada', 'type' => 'percentage', 'value' => '150', 'groups' => [], 'starts_at' => today()->toDateString()])
            ->assertSessionHasErrors(['value', 'groups']);
        $this->post('/store/discounts', [
            'name' => '10 % en iluminación', 'type' => 'percentage', 'value' => '10', 'groups' => ['retail'],
            'collections' => [$lighting->id], 'starts_at' => today()->toDateString(),
        ])->assertSessionHasNoErrors();
        $this->get('/store/discounts')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('store-discounts/index')->where('discounts.0.status', 'active')->where('discounts.0.value', 10)
            ->where('discounts.0.groups', ['Particulares'])->where('discounts.0.collections', ['Iluminación']));
        $this->get('/catalog/'.$link->product_id)->assertInertia(fn (Assert $page) => $page
            ->where('store.web_price', 20)->where('store.collections', [$lighting->id]));

        // El cliente ve el descuento en el carrito y el pedido de venta lo recoge.
        $this->post('/tienda/carrito/lineas', ['variant_id' => $link->lunar_variant_id, 'quantity' => 2])->assertSessionHasNoErrors();
        $this->get('/tienda/carrito')->assertInertia(fn (Assert $page) => $page->where('cart.discount_total', 4)->where('cart.sub_total', 36));
        $this->post('/tienda/pedido', [
            'customer_type' => 'retail', 'name' => 'Ana Ruiz', 'company_name' => '', 'tax_identifier' => '', 'email' => 'ana@example.test',
            'phone' => '600000000', 'delivery' => 'ship-peninsula', 'line_one' => 'Calle Real 3', 'postcode' => '14850', 'city' => 'Baena',
        ])->assertSessionHasNoErrors();
        $fields = null;
        $this->post('/tienda/pedido/pago', ['method' => 'card', 'accept_terms' => true])->assertOk()->assertInertia(function (Assert $page) use (&$fields) {
            $fields = $page->toArray()['props']['fields'];
        });
        $this->post('/tienda/redsys/notificacion', $this->redsysResponse(json_decode(base64_decode($fields['Ds_MerchantParameters']), true)))->assertOk();

        $paid = Transaction::where('type', 'capture')->sole()->amount->value / 100;
        $sale = SalesDocument::where('type', 'order')->sole();
        $this->assertEqualsWithDelta($paid, (float) $sale->amount, 0.001);
        $line = $sale->lines->firstWhere('product_id', $link->product_id);
        $this->assertEqualsWithDelta(10.0, (float) $line->discount_percent, 0.01);
        $this->assertEqualsWithDelta(43.56, (float) $line->total, 0.001);

        $discount = Discount::sole();
        $this->post('/store/discounts/'.$discount->id.'/end')->assertSessionHasNoErrors();
        $this->assertSame('expired', $discount->fresh()->status);

        $technician = User::factory()->create(['role' => 'technician']);
        $this->actingAs($technician)->get('/store/discounts')->assertForbidden();
        $this->put($prices, ['base' => '1'])->assertForbidden();
    }

    public function test_the_web_catalogue_is_managed_from_arevantes_without_the_panel(): void
    {
        Storage::fake(config('media-library.disk_name'));
        $link = $this->published();
        $base = '/catalog/products/'.$link->product_id;
        $catalog = User::factory()->create(['role' => 'admin']);

        // Textos de la ficha web.
        $this->actingAs($catalog)->put($base.'/store-content', ['name' => ''])->assertSessionHasErrors('name');
        $this->put($base.'/store-content', ['name' => 'Magnetotérmico 16 A curva C', 'description' => "Para cuadros <b>domésticos</b>.\nCurva C."])->assertSessionHasNoErrors();
        $product = $link->lunarProduct->fresh();
        $this->assertSame('Magnetotérmico 16 A curva C', $product->translateAttribute('name'));
        $this->assertSame('Para cuadros &lt;b&gt;domésticos&lt;/b&gt;.<br>'."\n".'Curva C.', $product->translateAttribute('description'));

        // Imágenes: la primera es la principal; se puede cambiar y quitar.
        $this->post($base.'/store-images', ['image' => UploadedFile::fake()->create('nota.pdf', 10, 'application/pdf')])->assertSessionHasErrors('image');
        $this->post($base.'/store-images', ['image' => UploadedFile::fake()->image('uno.jpg', 600, 600)])->assertSessionHasNoErrors();
        $this->post($base.'/store-images', ['image' => UploadedFile::fake()->image('dos.png', 600, 600)])->assertSessionHasNoErrors();
        [$first, $second] = $product->images()->orderBy('id')->get()->all();
        $this->assertTrue((bool) $first->getCustomProperty('primary'));
        $this->post($base.'/store-images/'.$second->id.'/primary')->assertSessionHasNoErrors();
        $this->assertTrue((bool) $second->fresh()->getCustomProperty('primary'));
        $this->assertFalse((bool) $first->fresh()->getCustomProperty('primary'));
        $this->delete($base.'/store-images/'.$second->id)->assertSessionHasNoErrors();
        $this->assertTrue((bool) $first->fresh()->getCustomProperty('primary'));
        $this->get('/catalog/'.$link->product_id)->assertInertia(fn (Assert $page) => $page
            ->where('store.content.name', 'Magnetotérmico 16 A curva C')->has('store.content.images', 1)->where('store.panel_url', '/store/admin/products/'.$link->lunar_product_id.'/edit'));

        // Se guardan en el almacén permanente y se sirven por la aplicación con su nombre aleatorio.
        $first->refresh();
        $this->assertSame(config('filesystems.private'), $first->disk);
        $url = $first->getUrl();
        $this->assertStringContainsString('/imagenes-tienda/'.$first->id.'/'.$first->file_name, $url);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/webp')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get($first->getUrl('small'))->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->get('/imagenes-tienda/'.$first->id.'/otra.jpg')->assertNotFound();
        // Sin la miniatura todavía, se ve la original y no se guarda en caché.
        $first->forceFill(['generated_conversions' => []])->save();
        $this->assertStringContainsString('no-store', $this->get($first->getUrl('small'))->assertOk()->headers->get('Cache-Control'));

        // Colecciones: crear, renombrar, asignar y borrar solo si está vacía.
        $this->post('/store/collections', ['name' => 'Protección'])->assertSessionHasNoErrors();
        $collection = Collection::sole();
        $this->put('/store/collections/'.$collection->id, ['name' => 'Protección eléctrica'])->assertSessionHasNoErrors();
        $this->put($base.'/store-prices', ['base' => '12.50', 'collections' => [$collection->id]])->assertSessionHasNoErrors();
        $this->get('/store/collections')->assertInertia(fn (Assert $page) => $page
            ->component('store-collections/index')->where('collections.0.name', 'Protección eléctrica')->where('collections.0.products', 1));
        $this->delete('/store/collections/'.$collection->id)->assertSessionHasErrors('collection');
        $this->get('/tienda')->assertInertia(fn (Assert $page) => $page->where('categories.0.name', 'Protección eléctrica'));

        // Lista de artículos de la tienda.
        $this->get('/store/products?search=magneto')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('store-products/index')->where('counts.published', 1)
            ->where('products.0.name', 'Magnetotérmico 16 A curva C')->where('products.0.price', 12.5)->where('products.0.collections', 1));
        $this->get('/store/products?filter=withdrawn')->assertInertia(fn (Assert $page) => $page->has('products', 0));

        $this->put($base.'/store-prices', ['base' => '12.50', 'collections' => []])->assertSessionHasNoErrors();
        $this->delete('/store/collections/'.$collection->id)->assertSessionHasNoErrors();
        $this->assertSame(0, Collection::count());

        $this->actingAs(User::factory()->create(['role' => 'technician']))->get('/store/products')->assertForbidden();
        $this->post($base.'/store-images', ['image' => UploadedFile::fake()->image('tres.jpg')])->assertForbidden();
    }

    public function test_brands_dimensions_and_packs_are_managed_from_the_product_record(): void
    {
        $link = $this->published(25);
        $base = '/catalog/products/'.$link->product_id;

        // Marca y medidas: la marca se reutiliza sin distinguir mayúsculas y pasa a la tienda.
        $this->actingAs($this->admin)->patch($base.'/physical', ['brand' => 'Schneider', 'length_cm' => '-1'])->assertSessionHasErrors('length_cm');
        $this->patch($base.'/physical', [
            'brand' => 'Schneider', 'length_cm' => '8', 'width_cm' => '1.8', 'height_cm' => '7', 'weight_kg' => '0.12',
            'package_length_cm' => '10', 'package_width_cm' => '5', 'package_height_cm' => '8', 'package_weight_kg' => '0.15',
        ])->assertSessionHasNoErrors();
        $other = Product::create(['type' => 'product', 'sku' => 'MT-20', 'name' => 'Magnetotérmico 20 A', 'unit_id' => Unit::firstOrFail()->id,
            'tax_rate_id' => TaxRate::where('is_default', true)->firstOrFail()->id, 'sale_price' => 14, 'cost_price' => 7, 'track_stock' => true, 'is_active' => true]);
        $this->patch('/catalog/products/'.$other->id.'/physical', ['brand' => '  schneider '])->assertSessionHasNoErrors();
        $this->assertSame(1, ProductBrand::count());
        $this->assertSame(ProductBrand::sole()->id, $other->fresh()->brand_id);
        $this->get('/catalog/'.$link->product_id)->assertInertia(fn (Assert $page) => $page
            ->where('physical.brand', 'Schneider')->where('physical.brands', ['Schneider'])
            ->where('physical.volume_m3', 0.000101)->where('physical.package_volume_m3', 0.0004));
        $this->assertSame('Schneider', $link->lunarProduct()->first()->brand->name);

        // Formatos: sin unidad suelta hace falta algún pack; cada tipo y tamaño, una vez.
        $formats = $base.'/store-formats';
        $this->put($formats, ['sold_individually' => false, 'packs' => []])->assertSessionHasErrors('packs');
        $this->put($formats, ['sold_individually' => true, 'packs' => [['type' => 'box', 'units' => 10], ['type' => 'box', 'units' => 10]]])->assertSessionHasErrors('packs');
        $this->put($formats, ['sold_individually' => true, 'packs' => [
            ['type' => 'box', 'units' => 10, 'web_price' => '110', 'length_cm' => '20', 'width_cm' => '10', 'height_cm' => '15', 'is_active' => true],
            ['type' => 'pack', 'units' => 5, 'is_active' => true],
        ]])->assertSessionHasNoErrors();
        [$box, $five] = ProductPack::orderBy('position')->get()->all();
        // Repetir el envío sin identificadores (pantalla sin recargar) no duplica ni falla.
        $this->put($formats, ['sold_individually' => true, 'packs' => [
            ['type' => 'box', 'units' => 10, 'web_price' => '110', 'length_cm' => '20', 'width_cm' => '10', 'height_cm' => '15', 'is_active' => true],
            ['type' => 'pack', 'units' => 5, 'is_active' => true],
        ]])->assertSessionHasNoErrors();
        $this->assertSame([$box->id, $five->id], ProductPack::orderBy('position')->pluck('id')->all());
        // Dos packs del mismo tipo pueden intercambiar sus unidades.
        $third = ['type' => 'box', 'units' => 20, 'is_active' => true];
        $rows = [['id' => $box->id, 'type' => 'box', 'units' => 10, 'web_price' => '110', 'length_cm' => '20', 'width_cm' => '10', 'height_cm' => '15'], ['id' => $five->id, 'type' => 'pack', 'units' => 5]];
        $this->put($formats, ['sold_individually' => true, 'packs' => [...$rows, $third]])->assertSessionHasNoErrors();
        $twenty = ProductPack::where('units', 20)->sole();
        $this->put($formats, ['sold_individually' => true, 'packs' => [[...$rows[0], 'units' => 20], $rows[1], ['id' => $twenty->id, ...$third, 'units' => 10]]])->assertSessionHasNoErrors();
        $this->assertSame([20, 10], [$box->fresh()->units, $twenty->fresh()->units]);
        $this->put($formats, ['sold_individually' => true, 'packs' => $rows])->assertSessionHasNoErrors();
        $box->refresh();
        $this->assertSame('Caja de 10 unidades', $box->label());
        $this->assertEqualsWithDelta(0.003, $box->volume(), 0.0000001);
        $boxVariant = $box->storeLink->variant;
        $fiveVariant = $five->storeLink->variant;
        // Stock en packs completos; precio propio o unidades × precio unitario.
        $this->assertSame([2, 5], [$boxVariant->stock, $fiveVariant->stock]);
        $this->assertSame(11000, Price::where('priceable_id', $boxVariant->id)->sole()->getRawOriginal('price'));
        $this->assertSame(6250, Price::where('priceable_id', $fiveVariant->id)->sole()->getRawOriginal('price'));
        $this->put($base.'/store-prices', ['base' => '13', 'collections' => []])->assertSessionHasNoErrors();
        $this->assertSame(6500, Price::where('priceable_id', $fiveVariant->id)->sole()->getRawOriginal('price'));
        $this->assertSame(11000, Price::where('priceable_id', $boxVariant->id)->sole()->getRawOriginal('price'));

        $this->get('/tienda/productos/'.$link->lunar_product_id)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('product.brand', 'Schneider')->where('product.formats.0.label', 'Unidad')
            ->where('product.formats.1.label', 'Caja de 10 unidades')->where('product.formats.1.stock', 2)
            ->where('product.formats.2.label', 'Paquete de 5 unidades')->where('product.dimensions.length_cm', 8));

        // El carrito cuenta unidades: 2 cajas (20) dejan 5 sueltas y ningún paquete de 5 más.
        $this->post('/tienda/carrito/lineas', ['variant_id' => $boxVariant->id, 'quantity' => 2])->assertSessionHasNoErrors();
        $this->post('/tienda/carrito/lineas', ['variant_id' => $link->lunar_variant_id, 'quantity' => 6])->assertSessionHasErrors('quantity');
        $this->post('/tienda/carrito/lineas', ['variant_id' => $link->lunar_variant_id, 'quantity' => 5])->assertSessionHasNoErrors();
        $this->post('/tienda/carrito/lineas', ['variant_id' => $fiveVariant->id, 'quantity' => 1])->assertSessionHasErrors('quantity');
        $this->get('/tienda/carrito')->assertInertia(fn (Assert $page) => $page->where('cart.lines.0.format', 'Caja de 10 unidades'));

        $this->post('/tienda/pedido', [
            'customer_type' => 'retail', 'name' => 'Ana Ruiz', 'company_name' => '', 'tax_identifier' => '', 'email' => 'ana@example.test',
            'phone' => '600000000', 'delivery' => 'ship-peninsula', 'line_one' => 'Calle Real 3', 'postcode' => '14850', 'city' => 'Baena',
        ])->assertSessionHasNoErrors();
        $fields = null;
        $this->post('/tienda/pedido/pago', ['method' => 'card', 'accept_terms' => true])->assertOk()->assertInertia(function (Assert $page) use (&$fields) {
            $fields = $page->toArray()['props']['fields'];
        });
        $this->post('/tienda/redsys/notificacion', $this->redsysResponse(json_decode(base64_decode($fields['Ds_MerchantParameters']), true)))->assertOk();

        // El pedido de venta lleva unidades: 20 de la caja y 5 sueltas, todas del mismo artículo.
        $sale = SalesDocument::where('type', 'order')->sole();
        $lines = $sale->lines->where('product_id', $link->product_id)->sortByDesc('quantity')->values();
        $this->assertSame([20.0, 5.0], $lines->map(fn ($line) => (float) $line->quantity)->all());
        $this->assertStringContainsString('2 × Caja de 10 unidades', $lines[0]->description);
        $this->assertEqualsWithDelta(11.0, (float) $lines[0]->unit_price, 0.001);
        $this->assertEqualsWithDelta((float) $sale->amount, Transaction::where('type', 'capture')->sole()->amount->value / 100, 0.001);

        // Solo en pack: la unidad deja de venderse. Un pack quitado deja de estar a la venta.
        $this->put($formats, ['sold_individually' => false, 'packs' => [['id' => $box->id, 'type' => 'box', 'units' => 10, 'web_price' => '110', 'is_active' => true]]])->assertSessionHasNoErrors();
        $this->assertSame(1, ProductPack::count());
        $this->assertTrue($fiveVariant->fresh()->trashed());
        $this->get('/tienda/productos/'.$link->lunar_product_id)->assertInertia(fn (Assert $page) => $page
            ->has('product.formats', 1)->where('product.variant_id', $boxVariant->id));
        $this->post('/tienda/carrito/lineas', ['variant_id' => $link->lunar_variant_id, 'quantity' => 1])->assertSessionHasErrors('quantity');

        $this->actingAs(User::factory()->create(['role' => 'technician']))->put($formats, ['sold_individually' => true])->assertForbidden();
    }

    public function test_web_orders_need_the_store_orders_permission(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'technician']))->get('/store/web-orders')->assertForbidden();
    }

    public function test_an_order_no_single_warehouse_covers_is_split_between_the_store_warehouses(): void
    {
        $second = Warehouse::create(['code' => 'COR', 'name' => 'Córdoba', 'address' => 'Calle Nueva 2', 'postal_code' => '14001', 'city' => 'Córdoba', 'is_usable' => true, 'is_active' => true]);
        config(['store.warehouses' => 'BAE,COR']);
        $link = $this->published(stock: 1);
        app(StockLedger::class)->post(['type' => 'receipt', 'warehouse_id' => $second->id, 'lines' => [['product_id' => $link->product_id, 'quantity' => 1, 'unit_cost' => 6]]], $this->admin->id);
        app(StoreStockSync::class)->syncAll();

        $this->post('/tienda/carrito/lineas', ['variant_id' => $link->lunar_variant_id, 'quantity' => 2])->assertSessionHasNoErrors();
        $this->post('/tienda/pedido', [
            'customer_type' => 'retail', 'name' => 'Ana Ruiz', 'company_name' => '', 'tax_identifier' => '', 'email' => 'ana@example.test',
            'phone' => '600000000', 'delivery' => 'ship-peninsula', 'line_one' => 'Calle Real 3', 'postcode' => '14850', 'city' => 'Baena',
        ])->assertSessionHasNoErrors();
        $fields = null;
        $this->post('/tienda/pedido/pago', ['method' => 'card', 'accept_terms' => true])->assertOk()->assertInertia(function (Assert $page) use (&$fields) {
            $fields = $page->toArray()['props']['fields'];
        });
        $this->post('/tienda/redsys/notificacion', $this->redsysResponse(json_decode(base64_decode($fields['Ds_MerchantParameters']), true)))->assertOk();

        $this->assertSame('reserved', StoreOrderLink::sole()->stock_status);
        $this->assertEqualsCanonicalizing([$this->warehouse->id, $second->id], StockReservation::where('status', 'active')->pluck('warehouse_id')->all());
        $this->assertSame(2.0, (float) StockReservation::where('status', 'active')->sum('quantity'));
        $this->assertSame(0, $this->admin->notifications()->count());
        $this->actingAs($this->admin)->get('/store/web-orders')->assertInertia(fn (Assert $page) => $page->where('orders.0.warehouse', 'Baena + Córdoba'));
    }

    public function test_staff_are_alerted_when_a_paid_order_has_no_free_stock(): void
    {
        $request = $this->checkoutAndPay();
        $product = Product::where('sku', 'MT-16')->firstOrFail();
        StockReservation::create(['warehouse_id' => $this->warehouse->id, 'product_id' => $product->id, 'quantity' => 6, 'status' => 'active']);
        $this->post('/tienda/redsys/notificacion', $this->redsysResponse($request))->assertOk();

        $this->assertSame('pending', StoreOrderLink::sole()->stock_status);
        $notification = $this->admin->notifications()->sole();
        $this->assertStringContainsString(Order::firstOrFail()->reference, $notification->data['message']);
        $this->actingAs($this->admin)->get('/store/web-orders')->assertInertia(fn (Assert $page) => $page
            ->where('tab', 'attention')->where('counts.attention', 1)->has('orders.0.issues', 1));
    }

    public function test_refunds_from_the_panel_go_through_redsys(): void
    {
        $request = $this->checkoutAndPay();
        $this->post('/tienda/redsys/notificacion', $this->redsysResponse($request))->assertOk();
        $capture = Transaction::where('type', 'capture')->sole();

        $sent = null;
        Http::fake(function ($httpRequest) use (&$sent) {
            $sent = json_decode(base64_decode($httpRequest['Ds_MerchantParameters']), true);
            $encoded = strtr(base64_encode(json_encode(['Ds_Order' => $sent['DS_MERCHANT_ORDER'], 'Ds_Amount' => $sent['DS_MERCHANT_AMOUNT'], 'Ds_Response' => '0900'])), '+/', '-_');

            return Http::response(['Ds_SignatureVersion' => 'HMAC_SHA256_V1', 'Ds_MerchantParameters' => $encoded, 'Ds_Signature' => $this->signature($encoded, $sent['DS_MERCHANT_ORDER'])]);
        });

        $this->assertFalse($capture->refund(5000)->success); // más de lo cobrado
        $this->assertTrue($capture->refund(1513, 'Devuelve una unidad')->success);
        $this->assertSame('3', $sent['DS_MERCHANT_TRANSACTIONTYPE']);
        $this->assertSame($capture->reference, $sent['DS_MERCHANT_ORDER']);
        $this->assertSame('1513', $sent['DS_MERCHANT_AMOUNT']);
        $refund = Transaction::where('type', 'refund')->sole();
        $this->assertTrue((bool) $refund->success);
        $this->assertSame($capture->id, $refund->parent_transaction_id);
    }

    public function test_gateway_rejects_incomplete_responses(): void
    {
        $this->expectException(RedsysSignatureException::class);
        app(RedsysGateway::class)->verify('HMAC_SHA256_V1', null, 'x');
    }

    /** Sesión de Checkout como la devolvería Stripe para la transacción pendiente. */
    private function stripeSession(string $paymentStatus = 'paid', ?int $amount = null, string $status = 'complete'): array
    {
        $intent = Transaction::where('driver', 'stripe')->firstOrFail();

        return [
            'id' => $intent->reference, 'object' => 'checkout.session', 'status' => $status, 'payment_status' => $paymentStatus,
            'amount_total' => $amount ?? $intent->amount->value, 'currency' => 'eur',
            'payment_intent' => ['id' => 'pi_test_1', 'latest_charge' => ['id' => 'ch_test_1', 'payment_method_details' => ['card' => ['brand' => 'visa', 'last4' => '4242', 'country' => 'ES', 'wallet' => null]]]],
        ];
    }

    /** Carrito con 2 unidades y salida a Stripe Checkout; devuelve la petición de sesión enviada. */
    private function payWithStripe(array &$session): array
    {
        config(['store.stripe' => ['secret' => 'sk_test_arevantes', 'webhook_secret' => 'whsec_prueba']]);
        Http::fake([
            'api.stripe.com/v1/checkout/sessions/*' => function () use (&$session) {
                return Http::response($session ?: $this->stripeSession());
            },
            'api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_test_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_1']),
            'api.stripe.com/v1/refunds/*' => Http::response(['id' => 're_test_1', 'status' => 'failed', 'failure_reason' => 'expired_or_canceled_card']),
            'api.stripe.com/v1/refunds' => Http::response(['id' => 're_test_1', 'status' => 'succeeded']),
        ]);
        $link = $this->published();
        $this->post('/tienda/carrito/lineas', ['variant_id' => $link->lunar_variant_id, 'quantity' => 2])->assertSessionHasNoErrors();
        $this->post('/tienda/pedido', [
            'customer_type' => 'retail', 'name' => 'Ana Ruiz', 'company_name' => '', 'tax_identifier' => '', 'email' => 'ana@example.test',
            'phone' => '600000000', 'delivery' => 'ship-peninsula', 'line_one' => 'Calle Real 3', 'postcode' => '14850', 'city' => 'Baena',
        ])->assertSessionHasNoErrors();
        $this->get('/tienda/pedido')->assertInertia(fn (Assert $page) => $page->where('payment.methods', ['card', 'stripe']));
        $this->post('/tienda/pedido/pago', ['method' => 'stripe'])->assertSessionHasErrors('accept_terms');
        $this->post('/tienda/pedido/pago', ['method' => 'stripe', 'accept_terms' => true])->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_1');

        $sent = Http::recorded(fn ($request) => $request->method() === 'POST' && str_ends_with($request->url(), '/checkout/sessions'))->sole()[0];
        $this->assertSame('Bearer sk_test_arevantes', $sent->header('Authorization')[0]);

        return $sent->data();
    }

    public function test_stripe_checkout_charges_invoices_and_refunds_like_redsys(): void
    {
        $session = [];
        $sent = $this->payWithStripe($session);
        $this->assertSame('payment', $sent['mode']);
        $this->assertSame(['card'], $sent['payment_method_types']);
        $this->assertSame('eur', $sent['line_items'][0]['price_data']['currency']);
        $this->assertSame(3630, (int) $sent['line_items'][0]['price_data']['unit_amount']);
        $this->assertSame('ana@example.test', $sent['customer_email']);
        $this->assertStringContainsString('/tienda/pedido/pago/stripe?session_id={CHECKOUT_SESSION_ID}', $sent['success_url']);
        $intent = Transaction::where('driver', 'stripe')->sole();
        $this->assertSame(['intent', 'pending', 'cs_test_1'], [$intent->type, $intent->status, $intent->reference]);
        $this->assertNull(Order::firstOrFail()->placed_at);

        // Vuelta del comprador: la sesión se lee de la API de Stripe.
        $this->get('/tienda/pedido/pago/stripe?session_id=cs_test_1')->assertRedirect('/tienda/pedido/confirmado');
        $this->get('/tienda/pedido/pago/stripe?session_id=cs_test_1');
        $capture = Transaction::where('type', 'capture')->sole();
        $this->assertSame(['stripe', 'paid', '4242', 'pi_test_1'], [$capture->driver, $capture->status, $capture->last_four, $capture->meta['payment_intent']]);
        $this->assertSame('payment-received', Order::firstOrFail()->status);
        $this->get('/tienda/pedido/confirmado')->assertInertia(fn (Assert $page) => $page->where('order.status', 'paid'));

        $invoice = SalesDocument::where('type', 'invoice')->sole();
        $payment = SalesDocumentPayment::sole();
        $this->assertSame(['36.30', 'card', 'Stripe pi_test_1'], [$payment->amount, $payment->method, $payment->reference]);
        $this->assertStringContainsString('Pagado con Stripe', SalesDocument::where('type', 'order')->sole()->notes);

        $this->assertTrue($capture->refund(3630, 'Devolución total')->success);
        $refundCall = Http::recorded(fn ($request) => str_ends_with($request->url(), '/refunds'))->sole()[0];
        $this->assertSame(['payment_intent' => 'pi_test_1', 'amount' => '3630'], array_map('strval', $refundCall->data()));
        $this->assertNotEmpty($refundCall->header('Idempotency-Key')[0]);
        $credit = SalesDocument::where('type', 'credit_note')->sole();
        $this->assertSame($invoice->id, $credit->source_document_id);
        $this->assertStringContainsString('Devolución por Stripe', $credit->notes);
    }

    public function test_stripe_webhook_needs_a_valid_signature_and_confirms_the_payment(): void
    {
        $session = [];
        $this->payWithStripe($session);
        $payload = json_encode(['id' => 'evt_1', 'type' => 'checkout.session.completed', 'data' => ['object' => ['id' => 'cs_test_1']]]);
        $sign = fn (string $secret, int $time) => 't='.$time.',v1='.hash_hmac('sha256', $time.'.'.$payload, $secret);
        $post = fn (string $header) => $this->call('POST', '/tienda/stripe/webhook', [], [], [], ['HTTP_STRIPE_SIGNATURE' => $header, 'CONTENT_TYPE' => 'application/json'], $payload);

        $post($sign('otra_clave', time()))->assertStatus(400);
        $post($sign('whsec_prueba', time() - 3600))->assertStatus(400);
        $this->assertSame(0, Transaction::where('type', 'capture')->count());

        $post($sign('whsec_prueba', time()))->assertOk();
        $post($sign('whsec_prueba', time()))->assertOk();
        $this->assertSame(1, Transaction::where('type', 'capture')->where('driver', 'stripe')->count());
        $this->assertSame(1, SalesDocument::where('type', 'invoice')->count());
    }

    public function test_an_unpaid_expired_or_wrong_amount_stripe_session_never_places_the_order(): void
    {
        $session = [];
        $this->payWithStripe($session);
        $session = $this->stripeSession('unpaid', status: 'open');
        $this->get('/tienda/pedido/pago/stripe?session_id=cs_test_1');
        $this->assertSame('pending', Transaction::where('driver', 'stripe')->sole()->status);
        $this->get('/tienda/pedido/confirmado')->assertInertia(fn (Assert $page) => $page->where('order.status', 'pending'));

        $session = $this->stripeSession(amount: 100);
        $this->get('/tienda/pedido/pago/stripe?session_id=cs_test_1');
        $intent = Transaction::where('driver', 'stripe')->sole();
        $this->assertSame(['intent', 'failed'], [$intent->type, $intent->status]);
        $this->assertNull(Order::firstOrFail()->placed_at);
        $this->assertSame(0, SalesDocument::count());

        $this->get('/tienda/pedido/pago/stripe?session_id=../../v1/customers')->assertRedirect('/tienda/pedido/confirmado');
    }

    public function test_the_buyer_gets_one_confirmation_with_a_signed_invoice_link(): void
    {
        Notification::fake();
        $this->paidOrder();
        Notification::assertNothingSent(); // correos a clientes sin aprobar

        Order::query()->update(['meta' => collect(Order::firstOrFail()->meta)->except('confirmation_sent_at')->all()]);
        config(['automation.approved.store_customer_mail' => true]);
        $order = Order::firstOrFail();
        (new CreateStoreSalesOrder($order->id))->handle(app(StoreSalesOrder::class), app(StoreInvoicing::class));
        (new CreateStoreSalesOrder($order->id))->handle(app(StoreSalesOrder::class), app(StoreInvoicing::class));

        $invoice = SalesDocument::where('type', 'invoice')->sole();
        Notification::assertSentOnDemandTimes(StoreOrderConfirmed::class, 1);
        $mail = null;
        Notification::assertSentOnDemand(StoreOrderConfirmed::class, function (StoreOrderConfirmed $notification, array $channels, object $notifiable) use (&$mail, $invoice) {
            $mail = $notification->toMail($notifiable);

            return strtolower($notifiable->routes['mail']) === 'ana@example.test' && $notification->invoiceNumber === $invoice->number;
        });
        $this->assertStringContainsString($order->reference, $mail->subject);
        $this->assertStringContainsString('36,30 €', implode(' ', $mail->introLines));

        $this->get('/tienda/pedido/'.$order->id.'/factura')->assertForbidden();
        $download = $this->get($mail->actionUrl)->assertOk();
        $this->assertSame('application/pdf', $download->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $download->getContent());
    }

    public function test_a_stripe_refund_that_fails_later_flags_the_order(): void
    {
        $session = [];
        $this->payWithStripe($session);
        $this->get('/tienda/pedido/pago/stripe?session_id=cs_test_1');
        $capture = Transaction::where('type', 'capture')->sole();
        $this->assertTrue($capture->refund(3630)->success);
        $this->assertSame('refunded', Order::firstOrFail()->status);

        Notification::fake();
        $payload = json_encode(['id' => 'evt_2', 'type' => 'refund.updated', 'data' => ['object' => ['id' => 're_test_1', 'status' => 'succeeded']]]);
        $time = time();
        $headers = ['HTTP_STRIPE_SIGNATURE' => 't='.$time.',v1='.hash_hmac('sha256', $time.'.'.$payload, 'whsec_prueba'), 'CONTENT_TYPE' => 'application/json'];
        // El estado se lee de la API, no del aviso: Stripe dice que ha fallado.
        $this->call('POST', '/tienda/stripe/webhook', [], [], [], $headers, $payload)->assertOk();
        $this->call('POST', '/tienda/stripe/webhook', [], [], [], $headers, $payload)->assertOk();

        $refund = Transaction::where('type', 'refund')->sole();
        $this->assertSame(['failed', false], [$refund->status, (bool) $refund->success]);
        $this->assertStringContainsString('expired_or_canceled_card', Order::firstOrFail()->meta['arevantes_refund_failed']);
        Notification::assertSentTimes(StoreOrderNotification::class, 1);
        $this->actingAs($this->admin)->get('/store/web-orders?tab=attention')
            ->assertInertia(fn (Assert $page) => $page->where('orders.0.refund_failed', true));
    }

    /** Correo que recibió el comprador de un tipo dado (enviado, listo, devuelto). */
    private function progressMail(string $kind): MailMessage
    {
        $mail = null;
        Notification::assertSentOnDemand(StoreOrderProgress::class, function (StoreOrderProgress $notification, array $channels, object $notifiable) use ($kind, &$mail) {
            if ($notification->kind !== $kind) {
                return false;
            }
            $mail = $notification->toMail($notifiable);

            return strtolower($notifiable->routes['mail']) === 'ana@example.test';
        });

        return $mail;
    }

    public function test_pickup_orders_are_marked_ready_and_the_buyer_is_told_once(): void
    {
        config(['automation.approved.store_customer_mail' => true]);
        Notification::fake();
        $this->paidOrder(['pickup-BAE']);
        $order = Order::firstOrFail();

        $this->actingAs($this->admin)->post('/store/web-orders/'.$order->id.'/ready-for-pickup')->assertSessionHasNoErrors();
        $this->assertSame('ready-for-pickup', $order->fresh()->status);
        $this->post('/store/web-orders/'.$order->id.'/ready-for-pickup')->assertSessionHasErrors('status');
        Notification::assertSentOnDemandTimes(StoreOrderProgress::class, 1);
        $this->assertStringContainsString('Recogida en', implode(' ', $this->progressMail('ready')->introLines));

        // Ya en manos del cliente: entregado y sin más correos.
        SalesDocument::where('type', 'order')->sole()->update(['fulfillment_status' => 'complete']);
        $this->assertSame('dispatched', $order->fresh()->status);
        Notification::assertSentOnDemandTimes(StoreOrderProgress::class, 1);
    }

    public function test_shipped_orders_email_the_buyer_and_shipping_orders_cannot_be_ready_for_pickup(): void
    {
        config(['automation.approved.store_customer_mail' => true]);
        Notification::fake();
        $this->paidOrder();
        $order = Order::firstOrFail();
        $this->actingAs($this->admin)->post('/store/web-orders/'.$order->id.'/ready-for-pickup')->assertSessionHasErrors('status');

        SalesDocument::where('type', 'order')->sole()->update(['fulfillment_status' => 'complete']);
        $this->assertSame('dispatched', $order->fresh()->status);
        $this->assertStringContainsString('Calle Real 3', implode(' ', $this->progressMail('shipped')->introLines));
        Notification::assertSentOnDemandTimes(StoreOrderProgress::class, 1);
    }

    public function test_a_full_refund_emails_the_buyer_a_signed_credit_note(): void
    {
        $this->paidOrder();
        config(['automation.approved.store_customer_mail' => true]);
        Notification::fake();
        Http::fake(function ($httpRequest) {
            $sent = json_decode(base64_decode($httpRequest['Ds_MerchantParameters']), true);
            $encoded = strtr(base64_encode(json_encode(['Ds_Order' => $sent['DS_MERCHANT_ORDER'], 'Ds_Amount' => $sent['DS_MERCHANT_AMOUNT'], 'Ds_Response' => '0900'])), '+/', '-_');

            return Http::response(['Ds_SignatureVersion' => 'HMAC_SHA256_V1', 'Ds_MerchantParameters' => $encoded, 'Ds_Signature' => $this->signature($encoded, $sent['DS_MERCHANT_ORDER'])]);
        });
        $this->assertTrue(Transaction::where('type', 'capture')->sole()->refund(3630)->success);

        $credit = SalesDocument::where('type', 'credit_note')->sole();
        $mail = $this->progressMail('refunded');
        $this->assertStringContainsString('36,30 €', implode(' ', $mail->introLines));
        $this->assertStringContainsString($credit->number, $mail->actionText);
        $this->get('/tienda/pedido/'.Order::firstOrFail()->id.'/rectificativa')->assertForbidden();
        $download = $this->get($mail->actionUrl)->assertOk();
        $this->assertStringContainsString($credit->number, $download->headers->get('Content-Disposition'));
    }

    public function test_a_buyer_sees_their_own_order_with_its_invoice_and_nobody_else_can(): void
    {
        $register = fn (string $email) => $this->post('/tienda/registro', [
            'customer_type' => 'retail', 'name' => 'Ana Ruiz', 'company_name' => '', 'tax_identifier' => '', 'email' => $email,
            'phone' => '600000000', 'password' => 'una-clave-larga-1', 'password_confirmation' => 'una-clave-larga-1',
        ])->assertRedirect('/tienda/cuenta');
        $register('ana@example.test');
        $this->paidOrder();
        $order = Order::firstOrFail();
        $invoice = SalesDocument::where('type', 'invoice')->sole();

        $this->get('/tienda/cuenta')->assertInertia(fn (Assert $page) => $page
            ->where('orders.0.reference', $order->reference)->where('orders.0.invoice.number', $invoice->number));
        $this->get('/tienda/cuenta/pedidos/'.$order->reference)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('store/order')
            ->where('order.lines.0.quantity', 2)
            ->where('order.totals.total', 36.3)
            ->where('order.delivery.pickup', false)
            ->where('order.delivery.address', 'Calle Real 3, 14850 Baena')
            ->where('order.invoice.number', $invoice->number)
            ->where('order.credit_note', null));

        $this->post('/tienda/salir');
        $this->get('/tienda/cuenta/pedidos/'.$order->reference)->assertRedirect('/tienda/entrar');
        $register('otra@example.test');
        $this->get('/tienda/cuenta/pedidos/'.$order->reference)->assertNotFound();
    }
}
