<?php

namespace Tests\Feature\Api;

use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptPhoto;
use App\Models\Installation;
use App\Models\MaterialRequest;
use App\Models\Person;
use App\Models\Product;
use App\Models\PurchaseDocument;
use App\Models\StockMovement;
use App\Models\StockReservation;
use App\Models\Supplier;
use App\Models\SupplierProduct;
use App\Models\SupplierQualityIncident;
use App\Models\TaxRate;
use App\Models\UnexpectedReceipt;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WorkOrder;
use App\Services\Documents\PurchaseOrderConversion;
use App\Services\Inventory\StockAvailability;
use App\Services\Inventory\StockLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobileWarehouseRequestsTest extends TestCase
{
    use RefreshDatabase;

    private User $technician;

    private User $office;

    private Warehouse $main;

    private Warehouse $van;

    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('filesystems.private'));
        $this->technician = User::factory()->create(['role' => 'technician']);
        $this->office = User::factory()->create(['role' => 'commercial']);
        $this->main = Warehouse::create(['code' => 'CEN', 'name' => 'Central', 'is_active' => true, 'is_usable' => true]);
        $this->van = Warehouse::create(['code' => 'VAN-T', 'name' => 'Furgoneta', 'is_active' => true, 'is_usable' => true]);
        $this->supplier = Supplier::create(['legal_name' => 'Proveedor prueba', 'country' => 'ES', 'is_active' => true]);
    }

    private function asMobile(?User $user = null): void
    {
        Sanctum::actingAs($user ?? $this->technician, ['mobile']);
    }

    private function send(string $path, array $data = [], ?string $key = null): TestResponse
    {
        return $this->withHeader('Idempotency-Key', $key ?? (string) Str::uuid())->post('/api/mobile/v1/'.$path, $data, ['Accept' => 'application/json']);
    }

    private function product(int $stock = 0, bool $serials = false): Product
    {
        $product = Product::create(['type' => 'product', 'name' => 'Material '.Str::random(4), 'sku' => 'M-'.Str::random(6), 'unit_id' => Unit::firstOrFail()->id, 'tax_rate_id' => TaxRate::firstOrFail()->id, 'sale_price' => 2, 'cost_price' => 3, 'track_stock' => true, 'track_serials' => $serials, 'is_active' => true]);
        if ($stock > 0) {
            app(StockLedger::class)->post(['type' => 'receipt', 'warehouse_id' => $this->main->id, 'lines' => [['product_id' => $product->id, 'quantity' => $stock, 'unit_cost' => 1]]], $this->office->id);
        }

        return $product;
    }

    private function order(Product $product, float $quantity = 5, array $attributes = []): PurchaseDocument
    {
        $order = PurchaseDocument::create(['type' => 'purchase_order', 'supplier_id' => $this->supplier->id, 'created_by' => $this->office->id, 'number' => 'PO-'.Str::random(5), 'status' => 'ordered', 'issue_date' => today(), 'subtotal' => 100, 'tax_amount' => 21, 'amount' => 121, ...$attributes]);
        $order->lines()->create(['product_id' => $product->id, 'position' => 1, 'description' => $product->name, 'quantity' => $quantity, 'unit_price' => 20, 'tax_percent' => 21, 'subtotal' => 100, 'tax_amount' => 21, 'total' => 121]);

        return $order;
    }

    private function available(Warehouse $warehouse, Product $product): float
    {
        return app(StockAvailability::class)->available($warehouse->id, $product->id);
    }

    public function test_catalog_lists_products_without_stock_and_what_is_on_order(): void
    {
        $stocked = $this->product(8);
        $empty = $this->product();
        $this->order($empty, 5);
        $this->asMobile();
        $rows = collect($this->getJson('/api/mobile/v1/stock/products')->assertOk()->json('data'))->keyBy('id');
        $this->assertEquals(8, $rows[$stocked->id]['available_total']);
        $this->assertSame($this->main->id, $rows[$stocked->id]['by_warehouse'][0]['warehouse_id']);
        $this->assertEquals(0, $rows[$empty->id]['available_total']);
        $this->assertSame([], $rows[$empty->id]['by_warehouse']);
        $this->assertEquals(5, $rows[$empty->id]['on_order']);
        $this->assertArrayNotHasKey('cost_price', $rows[$empty->id]);
        $this->assertSame([$empty->id], collect($this->getJson('/api/mobile/v1/stock/products?q='.strtolower($empty->sku))->json('data'))->pluck('id')->all());
    }

    public function test_request_is_served_from_stock_bought_and_completed_when_the_order_arrives(): void
    {
        $stocked = $this->product(10);
        $bought = $this->product();
        SupplierProduct::create(['supplier_id' => $this->supplier->id, 'product_id' => $bought->id, 'last_unit_price' => 4, 'is_active' => true, 'is_preferred' => true]);
        $this->asMobile();
        $response = $this->send('material-requests', ['warehouse_id' => $this->van->id, 'urgency' => 'urgent', 'needed_by' => today()->addDays(2)->toDateString(), 'lines' => [
            ['product_id' => $stocked->id, 'quantity' => 4],
            ['free_text' => 'Conector raro', 'quantity' => 6],
        ]])->assertCreated()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.can_cancel', true)->assertJsonPath('data.can_review', false);
        $id = $response->json('data.id');
        [$stockLine, $buyLine] = $response->json('data.lines.*.id');
        $this->assertSame(1, $this->office->notifications()->count());
        $this->send("material-requests/{$id}/approve", ['lines' => [['line_id' => $stockLine, 'decision' => 'reject'], ['line_id' => $buyLine, 'decision' => 'reject']]])->assertForbidden();

        $this->asMobile($this->office);
        // Decisión incompleta y texto libre sin producto: no cambia nada.
        $serve = ['line_id' => $stockLine, 'decision' => 'stock', 'warehouse_id' => $this->main->id];
        $this->send("material-requests/{$id}/approve", ['lines' => [$serve]])->assertUnprocessable();
        $this->send("material-requests/{$id}/approve", ['lines' => [$serve, ['line_id' => $buyLine, 'decision' => 'purchase']]])->assertUnprocessable();
        $this->assertSame(10.0, $this->available($this->main, $stocked));
        $this->assertSame(0, PurchaseDocument::count());

        $this->send("material-requests/{$id}/approve", ['lines' => [$serve, ['line_id' => $buyLine, 'decision' => 'purchase', 'product_id' => $bought->id]]])
            ->assertOk()->assertJsonPath('data.status', 'partially_fulfilled')->assertJsonPath('data.lines.1.purchase.status', 'draft');
        $this->assertSame(6.0, $this->available($this->main, $stocked));
        $this->assertSame(4.0, $this->available($this->van, $stocked));
        $this->send("material-requests/{$id}/approve", ['lines' => [$serve, ['line_id' => $buyLine, 'decision' => 'reject']]])->assertUnprocessable();
        $this->assertSame(1, $this->technician->notifications()->count());

        $rfq = PurchaseDocument::sole();
        $this->assertSame(['purchase_rfq', $this->van->id, 24.0], [$rfq->type, $rfq->destination_warehouse_id, (float) $rfq->subtotal]);
        $order = $this->order($bought, 6, ['source_document_id' => $rfq->id]);
        $this->asMobile();
        $receive = fn (float $quantity) => $this->send("purchase-orders/{$order->id}/receipts", ['warehouse_id' => $this->van->id, 'lines' => [['line_id' => $order->lines->first()->id, 'accepted' => $quantity]]])->assertCreated();
        $receive(2);
        $this->getJson("/api/mobile/v1/material-requests/{$id}")->assertJsonPath('data.status', 'partially_fulfilled')->assertJsonPath('data.lines.1.fulfilled_quantity', 2)->assertJsonPath('data.lines.1.purchase.number', $order->number);
        $receive(4);
        $this->getJson("/api/mobile/v1/material-requests/{$id}")->assertJsonPath('data.status', 'fulfilled');
    }

    public function test_installation_requests_reserve_the_material_and_check_access(): void
    {
        $product = $this->product(5);
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Ana', 'country' => 'Spain']);
        $installation = Installation::create(['person_id' => $customer->id, 'service_type' => 'solar', 'site_name' => 'Casa', 'site_address_line_1' => 'Calle Sol', 'technician_user_id' => $this->technician->id]);
        $other = Installation::create(['person_id' => $customer->id, 'service_type' => 'solar', 'site_name' => 'Casa', 'site_address_line_1' => 'Calle Sol']);
        $lines = [['product_id' => $product->id, 'quantity' => 3]];
        $this->asMobile();
        $this->send('material-requests', ['installation_id' => $other->id, 'lines' => $lines])->assertUnprocessable()->assertJsonValidationErrors('installation_id');
        $foreign = WorkOrder::create(['number' => 'OT-X', 'person_id' => $customer->id, 'installation_id' => $other->id, 'assigned_user_id' => $this->office->id, 'created_by' => $this->office->id, 'type' => 'installation', 'title' => 'Ajena', 'scheduled_start' => now(), 'scheduled_end' => now()->addHour(), 'schedule_confirmed' => true]);
        $this->send('material-requests', ['work_order_id' => $foreign->id, 'lines' => $lines])->assertUnprocessable()->assertJsonValidationErrors('work_order_id');
        // Quien va a la orden sin ser su responsable sí puede pedir material para ella.
        $foreign->crew()->create(['user_id' => $this->technician->id, 'roles' => ['electrician'], 'created_by' => $this->office->id]);
        $this->send('material-requests', ['work_order_id' => $foreign->id, 'lines' => $lines])->assertCreated()->assertJsonPath('data.installation.id', $other->id);
        $data = $this->send('material-requests', ['installation_id' => $installation->id, 'lines' => $lines])->assertCreated()->json('data');

        $this->asMobile($this->office);
        $this->send("material-requests/{$data['id']}/approve", ['lines' => [['line_id' => $data['lines'][0]['id'], 'decision' => 'stock', 'warehouse_id' => $this->main->id, 'quantity' => 2]]])
            ->assertOk()->assertJsonPath('data.status', 'fulfilled')->assertJsonPath('data.lines.0.approved_quantity', 2);
        $reservation = StockReservation::sole();
        $this->assertSame([$installation->id, $this->main->id, 2.0], [$reservation->installation_id, $reservation->warehouse_id, (float) $reservation->quantity]);
        $this->assertSame(0, StockMovement::where('type', 'transfer')->count());
    }

    public function test_requests_stay_private_and_only_pending_ones_can_be_cancelled(): void
    {
        $product = $this->product(5);
        $this->asMobile();
        $id = $this->send('material-requests', ['lines' => [['product_id' => $product->id, 'quantity' => 1]]])->assertCreated()->assertJsonPath('data.warehouse.id', Warehouse::where('is_usable', true)->where('is_active', true)->orderByDesc('is_default')->orderBy('id')->value('id'))->json('data.id');
        $this->getJson('/api/mobile/v1/material-requests?scope=all')->assertForbidden();
        $this->send('material-requests', ['lines' => [['product_id' => $product->id, 'free_text' => 'x', 'quantity' => 1]]])->assertUnprocessable();

        $colleague = User::factory()->create(['role' => 'technician']);
        $this->asMobile($colleague);
        $this->getJson("/api/mobile/v1/material-requests/{$id}")->assertNotFound();
        $this->send("material-requests/{$id}/cancel")->assertNotFound();
        $this->assertSame([], $this->getJson('/api/mobile/v1/material-requests')->json('data'));

        $this->asMobile();
        $this->send("material-requests/{$id}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->send("material-requests/{$id}/cancel")->assertOk();
        $this->asMobile($this->office);
        $this->assertSame([$id], collect($this->getJson('/api/mobile/v1/material-requests?scope=all')->json('data'))->pluck('id')->all());
        $this->send("material-requests/{$id}/reject", ['decision_notes' => 'No hace falta'])->assertUnprocessable();
    }

    public function test_orders_are_received_with_photos_serials_and_rejections_without_amounts(): void
    {
        $product = $this->product(0, true);
        $late = $this->order($product, 3, ['expected_delivery_date' => today()->subDay(), 'destination_warehouse_id' => $this->main->id]);
        $this->order($this->product(), 1);
        $this->asMobile();
        $expected = $this->getJson('/api/mobile/v1/purchase-receipts/expected')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.id', $late->id)->assertJsonPath('data.0.is_late', true)->assertJsonPath('data.0.pending_units', 3)->assertJsonPath('data.1.expected_on', null);
        $this->getJson('/api/mobile/v1/purchase-receipts/expected?to='.today()->toDateString())->assertJsonCount(1, 'data');
        $this->getJson('/api/mobile/v1/purchase-receipts/expected?q='.strtolower($late->number))->assertJsonCount(1, 'data');
        $detail = $this->getJson("/api/mobile/v1/purchase-orders/{$late->id}")->assertOk()->assertJsonPath('data.lines.0.track_serials', true)->assertJsonPath('data.lines.0.receivable', true);
        foreach ([$expected, $detail] as $response) {
            $this->assertStringNotContainsString('price', $response->getContent());
            $this->assertStringNotContainsString('amount', $response->getContent());
        }

        $line = $late->lines->first()->id;
        $data = ['warehouse_id' => $this->main->id, 'supplier_delivery_note' => 'ALB-9', 'photos' => [UploadedFile::fake()->image('albaran.jpg')], 'lines' => [['line_id' => $line, 'accepted' => 2, 'serials' => ['S1', 'S2'], 'rejected' => 1, 'rejection_reason' => 'damaged', 'rejection_severity' => 'major', 'rejection_notes' => 'Caja rota']]];
        $this->send("purchase-orders/{$late->id}/receipts", [...$data, 'lines' => [['line_id' => 999999, 'accepted' => 1]]])->assertUnprocessable()->assertJsonValidationErrors('lines');
        $this->send("purchase-orders/{$late->id}/receipts", [...$data, 'lines' => [['line_id' => $line, 'accepted' => 4, 'serials' => ['A', 'B', 'C', 'D']]]])->assertUnprocessable();
        $this->assertSame([], Storage::disk(config('filesystems.private'))->allFiles('goods-receipts'));
        $key = (string) Str::uuid();
        $first = $this->send("purchase-orders/{$late->id}/receipts", $data, $key)->assertCreated()->assertJsonPath('data.incident_count', 1)->assertJsonPath('data.order.lines.0.received', 2)->json();
        $this->assertSame($first, $this->send("purchase-orders/{$late->id}/receipts", $data, $key)->json());
        $this->assertSame([1, 1, 1], [GoodsReceipt::count(), SupplierQualityIncident::count(), GoodsReceiptPhoto::count()]);
        $this->assertSame(2.0, $this->available($this->main, $product));

        $photo = GoodsReceiptPhoto::sole();
        $this->assertSame(GoodsReceipt::sole()->id, $photo->goods_receipt_id);
        $this->actingAs($this->office, 'web')->get("/purchases/{$late->id}/receipt-photos/{$photo->id}")->assertOk();
        $this->get('/purchases/'.PurchaseDocument::whereKeyNot($late->id)->value('id')."/receipt-photos/{$photo->id}")->assertNotFound();
    }

    public function test_unexpected_material_is_reported_without_creating_stock(): void
    {
        $this->asMobile();
        $this->send('purchase-receipts/unexpected', ['supplier_name' => 'Desconocido'])->assertUnprocessable()->assertJsonValidationErrors('photo');
        $id = $this->send('purchase-receipts/unexpected', ['supplier_name' => 'Desconocido', 'warehouse_id' => $this->main->id, 'photo' => UploadedFile::fake()->image('caja.jpg')])->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.id');
        $this->assertSame(0, StockMovement::count());
        $this->actingAs($this->technician, 'web')->get("/purchase-receipts/unexpected/{$id}/photo")->assertForbidden();

        $order = $this->order($this->product());
        $this->actingAs($this->office, 'web')->get('/purchase-receipts?view=unexpected')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('purchases/receipts/index')->where('pendingUnexpected', 1)->missing('unexpected.data.0.photo_path'));
        $this->get("/purchase-receipts/unexpected/{$id}/photo")->assertOk();
        $this->post("/purchase-receipts/unexpected/{$id}/resolve", ['status' => 'registered'])->assertSessionHasErrors('purchase_document_id');
        $this->post("/purchase-receipts/unexpected/{$id}/resolve", ['status' => 'registered', 'purchase_document_id' => $order->id])->assertSessionHasNoErrors()->assertRedirect();
        $this->post("/purchase-receipts/unexpected/{$id}/resolve", ['status' => 'dismissed', 'decision_notes' => 'Otra vez'])->assertStatus(422);
        $this->assertSame([$order->id, 0], [UnexpectedReceipt::sole()->purchase_document_id, StockMovement::count()]);

        $this->asMobile();
        $this->getJson('/api/mobile/v1/purchase-receipts/unexpected')->assertJsonPath('data.0.status', 'registered');
        $this->assertContains(['type' => 'unexpected_receipt', 'id' => $id], collect($this->getJson('/api/mobile/v1/notifications')->json('data'))->pluck('target')->all());
    }

    public function test_office_reviews_requests_on_the_web(): void
    {
        $product = $this->product(5);
        $this->actingAs($this->technician)->get('/inventory/requests')->assertForbidden();
        $this->get('/purchase-receipts?view=unexpected')->assertOk()->assertInertia(fn (Assert $page) => $page->where('view', 'expected')->where('canManage', false));

        $this->actingAs($this->office)->post('/inventory/requests', ['warehouse_id' => $this->van->id, 'lines' => [['product_id' => $product->id, 'quantity' => 2]]])->assertSessionHasNoErrors()->assertRedirect();
        $request = MaterialRequest::sole();
        $this->get('/inventory/requests')->assertOk()->assertInertia(fn (Assert $page) => $page->component('inventory/requests/index')
            ->where('counts.pending', 1)->where('requests.data.0.can_review', true)->where("availability.{$product->id}.0.available", 5));
        $this->get('/action-center')->assertOk();
        $line = $request->lines->first()->id;
        $this->post("/inventory/requests/{$request->id}/approve", ['lines' => [['line_id' => $line, 'decision' => 'stock', 'warehouse_id' => $this->van->id]]])->assertSessionHasErrors('lines');
        $this->post("/inventory/requests/{$request->id}/approve", ['lines' => [['line_id' => $line, 'decision' => 'stock', 'warehouse_id' => $this->main->id]]])->assertSessionHasNoErrors();
        $this->assertSame('fulfilled', $request->fresh()->status);
        $this->assertSame(2.0, $this->available($this->van, $product));
    }

    public function test_converting_the_purchase_request_keeps_the_link_with_the_request(): void
    {
        $product = $this->product();
        $this->asMobile($this->office);
        $data = $this->send('material-requests', ['warehouse_id' => $this->main->id, 'lines' => [['product_id' => $product->id, 'quantity' => 3]]])->assertCreated()->json('data');
        $this->send("material-requests/{$data['id']}/approve", ['lines' => [['line_id' => $data['lines'][0]['id'], 'decision' => 'purchase', 'supplier_id' => $this->supplier->id]]])->assertOk()->assertJsonPath('data.status', 'approved');
        $order = app(PurchaseOrderConversion::class)->convert(PurchaseDocument::sole(), $this->office->id);
        $order->update(['status' => 'ordered']);
        $this->getJson("/api/mobile/v1/material-requests/{$data['id']}")->assertJsonPath('data.lines.0.purchase.id', $order->id);
        $this->send("purchase-orders/{$order->id}/receipts", ['warehouse_id' => $this->main->id, 'lines' => [['line_id' => $order->lines()->sole()->id, 'accepted' => 3]]])->assertCreated();
        $this->assertSame('fulfilled', MaterialRequest::sole()->status);
    }
}
