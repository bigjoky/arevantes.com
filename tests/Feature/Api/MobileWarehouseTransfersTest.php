<?php

namespace Tests\Feature\Api;

use App\Models\Installation;
use App\Models\OperationalVehicle;
use App\Models\Person;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\SerialNumber;
use App\Models\StockMovement;
use App\Models\StockReservation;
use App\Models\TaxRate;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WorkOrder;
use App\Services\Inventory\StockAvailability;
use App\Services\Inventory\StockLedger;
use App\Services\Inventory\StockReservations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobileWarehouseTransfersTest extends TestCase
{
    use RefreshDatabase;

    private User $technician;

    private User $colleague;

    private User $office;

    private Warehouse $main;

    private Warehouse $van;

    private Warehouse $otherVan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->technician = User::factory()->create(['role' => 'technician']);
        $this->colleague = User::factory()->create(['role' => 'technician']);
        $this->office = User::factory()->create(['role' => 'commercial']);
        $this->main = Warehouse::create(['code' => 'CEN', 'name' => 'Central', 'is_active' => true, 'is_usable' => true]);
        $this->van = Warehouse::create(['code' => 'V1', 'name' => 'Furgoneta 1', 'is_active' => true, 'is_usable' => true, 'kind' => 'van', 'responsible_user_id' => $this->technician->id]);
        $this->otherVan = Warehouse::create(['code' => 'V2', 'name' => 'Furgoneta 2', 'is_active' => true, 'is_usable' => true, 'kind' => 'van', 'responsible_user_id' => $this->colleague->id]);
    }

    private function asMobile(?User $user = null): void
    {
        Sanctum::actingAs($user ?? $this->technician, ['mobile']);
    }

    private function send(string $path, array $data = [], ?string $key = null): TestResponse
    {
        return $this->withHeader('Idempotency-Key', $key ?? (string) Str::uuid())->postJson('/api/mobile/v1/'.$path, $data);
    }

    private function transfer(array $lines, array $data = [], ?string $key = null): TestResponse
    {
        return $this->send('stock/transfers', ['source_warehouse_id' => $this->main->id, 'destination_warehouse_id' => $this->van->id, 'lines' => $lines, ...$data], $key);
    }

    private function product(int $stock = 10, ?string $serials = null, array $attributes = []): Product
    {
        $product = Product::create(['type' => 'product', 'name' => 'Material '.Str::random(4), 'sku' => 'M-'.Str::random(6), 'unit_id' => Unit::firstOrFail()->id, 'tax_rate_id' => TaxRate::firstOrFail()->id, 'sale_price' => 2, 'cost_price' => 3, 'track_stock' => true, 'track_serials' => $serials !== null, 'is_active' => true, ...$attributes]);
        app(StockLedger::class)->post(['type' => 'receipt', 'warehouse_id' => $this->main->id, 'lines' => [['product_id' => $product->id, 'quantity' => $stock, 'unit_cost' => 1, 'serials' => $serials]]], $this->office->id);

        return $product;
    }

    private function installation(?User $technician = null): Installation
    {
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Ana', 'country' => 'Spain']);

        return Installation::create(['person_id' => $customer->id, 'service_type' => 'solar', 'site_name' => 'Casa', 'site_address_line_1' => 'Calle Sol', 'technician_user_id' => $technician?->id]);
    }

    private function order(Installation $installation): WorkOrder
    {
        return WorkOrder::create(['number' => 'OT-'.Str::random(5), 'person_id' => $installation->person_id, 'installation_id' => $installation->id, 'assigned_user_id' => $this->technician->id, 'created_by' => $this->office->id, 'type' => 'installation', 'title' => 'Montaje', 'scheduled_start' => now(), 'scheduled_end' => now()->addHour()]);
    }

    private function reserve(Installation $installation, Product $product, float $quantity, ?WorkOrder $order = null): StockReservation
    {
        return app(StockReservations::class)->reserve(['installation_id' => $installation->id, 'work_order_id' => $order?->id, 'warehouse_id' => $this->main->id, 'product_id' => $product->id, 'quantity' => $quantity]);
    }

    private function available(Warehouse $warehouse, Product $product): float
    {
        return app(StockAvailability::class)->available($warehouse->id, $product->id);
    }

    public function test_warehouses_show_the_own_van_first_and_who_can_move_what(): void
    {
        Warehouse::create(['code' => 'CUA', 'name' => 'Cuarentena', 'is_active' => true, 'is_usable' => false]);
        $this->asMobile();
        $response = $this->getJson('/api/mobile/v1/warehouses')->assertOk()->assertJsonPath('data.0.id', $this->van->id)->assertJsonPath('data.0.is_mine', true)
            ->assertJsonPath('data.0.responsible.id', $this->technician->id)->assertJsonPath('meta.can_link_barcodes', false);
        $can = collect($response->json('data'))->pluck('can_transfer_from', 'code');
        $this->assertSame([true, true, false, false], [$can['V1'], $can['CEN'], $can['V2'], $can['CUA']]);

        $this->asMobile(User::factory()->create(['role' => 'technician']));
        $this->assertFalse(collect($this->getJson('/api/mobile/v1/warehouses')->json('data'))->contains('can_transfer_from', true));
        $this->asMobile($this->office);
        $this->getJson('/api/mobile/v1/warehouses')->assertJsonPath('meta.can_link_barcodes', true);
    }

    public function test_technician_moves_several_lines_between_the_warehouse_and_the_own_van(): void
    {
        $plain = $this->product(10, null, ['sku' => null]);
        $serial = $this->product(2, "S1\nS2");
        $this->asMobile();
        $key = (string) Str::uuid();
        $lines = [['product_id' => $plain->id, 'quantity' => 4], ['product_id' => $serial->id, 'quantity' => 1, 'serials' => 'S2']];
        $first = $this->transfer($lines, [], $key)->assertCreated()->assertJsonPath('data.source.id', $this->main->id)->assertJsonPath('data.destination.id', $this->van->id)
            ->assertJsonPath('data.lines.0.product.sku', null)->assertJsonPath('data.lines.1.serials', ['S2'])->json();
        $this->assertSame($first, $this->transfer($lines, [], $key)->json());
        $this->assertSame(1, StockMovement::where('type', 'transfer')->count());
        $this->assertSame([6.0, 4.0], [$this->available($this->main, $plain), $this->available($this->van, $plain)]);
        $this->assertSame($this->van->id, SerialNumber::where('serial_number', 'S2')->value('warehouse_id'));

        // Todo o nada, con el error en su línea.
        $this->transfer([['product_id' => $plain->id, 'quantity' => 1], ['product_id' => $serial->id, 'quantity' => 1, 'serials' => 'S2']])->assertUnprocessable()->assertJsonValidationErrors('lines.1.serials');
        $this->transfer([['product_id' => $plain->id, 'quantity' => 7]])->assertUnprocessable()->assertJsonValidationErrors('lines.0.quantity');
        $this->assertSame(6.0, $this->available($this->main, $plain));

        $this->transfer([['product_id' => $plain->id, 'quantity' => 1]], ['destination_warehouse_id' => $this->otherVan->id])->assertForbidden();
        $this->transfer([['product_id' => $plain->id, 'quantity' => 1]], ['source_warehouse_id' => $this->van->id, 'destination_warehouse_id' => $this->otherVan->id])->assertForbidden();
        $this->transfer([['product_id' => $plain->id, 'quantity' => 1]], ['source_warehouse_id' => $this->van->id, 'destination_warehouse_id' => $this->main->id])->assertCreated();

        $this->getJson('/api/mobile/v1/stock/transfers')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.created_by.id', $this->technician->id);
        $this->asMobile($this->colleague);
        $this->getJson('/api/mobile/v1/stock/transfers')->assertJsonCount(0, 'data');
        $this->transfer([['product_id' => $plain->id, 'quantity' => 1]])->assertForbidden();
        $this->asMobile($this->office);
        $this->getJson('/api/mobile/v1/stock/transfers?warehouse_id='.$this->van->id)->assertJsonCount(2, 'data');
        $this->transfer([['product_id' => $plain->id, 'quantity' => 1]], ['source_warehouse_id' => $this->van->id, 'destination_warehouse_id' => $this->otherVan->id])->assertCreated();
    }

    public function test_reservations_of_the_order_travel_with_the_material(): void
    {
        $product = $this->product(10);
        $installation = $this->installation();
        [$today, $tomorrow] = [$this->order($installation), $this->order($installation)];
        $first = $this->reserve($installation, $product, 3, $today);
        $second = $this->reserve($installation, $product, 4, $tomorrow);
        $stranger = $this->reserve($this->installation(), $product, 2);
        $this->asMobile();

        // Sin instalación solo se mueve lo que no está reservado.
        $this->transfer([['product_id' => $product->id, 'quantity' => 2]])->assertUnprocessable()->assertJsonValidationErrors('lines.0.quantity');
        $this->transfer([['product_id' => $product->id, 'quantity' => 9]], ['work_order_id' => $tomorrow->id])->assertUnprocessable();
        $this->assertSame(3, StockReservation::where('status', 'active')->count());

        $this->transfer([['product_id' => $product->id, 'quantity' => 4]], ['work_order_id' => $tomorrow->id])->assertCreated();
        $this->assertSame(['active', 'released', 'active'], [$first->fresh()->status, $second->fresh()->status, $stranger->fresh()->status]);
        $moved = StockReservation::where('warehouse_id', $this->van->id)->sole();
        $this->assertSame([$installation->id, $tomorrow->id, 4.0, 'active'], [$moved->installation_id, $moved->work_order_id, (float) $moved->quantity, $moved->status]);
        $this->assertSame([1.0, 0.0], [$this->available($this->main, $product), $this->available($this->van, $product)]);

        $this->getJson("/api/mobile/v1/warehouses/{$this->van->id}/stock")->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.on_hand', 4)->assertJsonPath('data.0.reserved', 4)->assertJsonPath('data.0.available', 0)
            ->assertJsonPath('data.0.reserved_for.0.work_order.id', $tomorrow->id)->assertJsonPath('data.0.reserved_for.0.quantity', 4);
        // La reserva ajena cuenta, pero sin decir para quién.
        $main = $this->getJson("/api/mobile/v1/warehouses/{$this->main->id}/stock?q=".strtolower($product->sku))->assertJsonPath('data.0.reserved', 5)->assertJsonCount(1, 'data.0.reserved_for');
        $this->assertStringNotContainsString('cost', $main->getContent());

        $foreign = $this->installation();
        $this->transfer([['product_id' => $product->id, 'quantity' => 1]], ['installation_id' => $foreign->id])->assertUnprocessable()->assertJsonValidationErrors('installation_id');
        $this->transfer([['product_id' => $product->id, 'quantity' => 1]], ['installation_id' => $foreign->id, 'work_order_id' => $today->id])->assertUnprocessable()->assertJsonValidationErrors('installation_id');
    }

    public function test_loading_one_order_leaves_the_reservations_of_other_orders(): void
    {
        $product = $this->product(10);
        $installation = $this->installation($this->technician);
        [$a, $b] = [$this->order($installation), $this->order($installation)];
        $this->reserve($installation, $product, 2, $a);
        $other = $this->reserve($installation, $product, 3, $b);
        $loose = $this->reserve($installation, $product, 1);
        $this->asMobile();

        // 10 menos las 3 de la otra orden.
        $this->transfer([['product_id' => $product->id, 'quantity' => 8]], ['work_order_id' => $a->id])->assertUnprocessable()->assertJsonValidationErrors('lines.0.quantity');
        $this->transfer([['product_id' => $product->id, 'quantity' => 7]], ['work_order_id' => $a->id])->assertCreated();
        $this->assertSame([$this->main->id, 3.0, 'active'], [$other->fresh()->warehouse_id, (float) $other->fresh()->quantity, $other->fresh()->status]);
        $this->assertSame('released', $loose->fresh()->status);
        $this->assertSame([0.0, 4.0], [$this->available($this->main, $product), $this->available($this->van, $product)]);

        // Sin orden, viajan todas las de la instalación.
        $this->transfer([['product_id' => $product->id, 'quantity' => 3]], ['installation_id' => $installation->id])->assertCreated();
        $this->assertSame(3.0, (float) StockReservation::where('warehouse_id', $this->van->id)->where('work_order_id', $b->id)->sole()->quantity);
    }

    public function test_scanning_finds_serials_barcodes_and_references(): void
    {
        $product = $this->product(1, 'SER-1', ['sku' => 'Cam-01']);
        $other = $this->product(1);
        $this->asMobile();
        $this->getJson('/api/mobile/v1/stock/scan?code=SER-1')->assertOk()->assertJsonPath('data.match', 'serial')->assertJsonPath('data.serial.warehouse.id', $this->main->id)->assertJsonPath('data.product.id', $product->id);
        $this->getJson('/api/mobile/v1/stock/scan?code=CAM-01')->assertJsonPath('data.match', 'sku')->assertJsonPath('data.serial', null);
        $this->getJson('/api/mobile/v1/stock/scan?code=8412345')->assertNotFound()->assertJsonPath('code', 'code_not_found');
        $this->send("products/{$product->id}/barcodes", ['code' => '8412345'])->assertForbidden();

        $this->asMobile($this->office);
        $this->send("products/{$product->id}/barcodes", ['code' => '84 12 345'])->assertCreated()->assertJsonPath('data.code', '8412345');
        $this->send("products/{$product->id}/barcodes", ['code' => '8412345'])->assertCreated();
        $this->send("products/{$other->id}/barcodes", ['code' => '8412345'])->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->assertSame(1, ProductBarcode::count());
        $this->getJson('/api/mobile/v1/stock/scan?code=8412345')->assertJsonPath('data.match', 'barcode')->assertJsonPath('data.product.id', $product->id);

        $foreign = $this->installation();
        app(StockLedger::class)->post(['type' => 'issue', 'warehouse_id' => $this->main->id, 'installation_id' => $foreign->id, 'lines' => [['product_id' => $product->id, 'quantity' => 1, 'serials' => 'SER-1']]], $this->office->id);
        $this->asMobile();
        $this->getJson('/api/mobile/v1/stock/scan?code=SER-1')->assertJsonPath('data.serial.status', 'installed')->assertJsonPath('data.serial.installation', null);
    }

    public function test_office_manages_vans_barcodes_and_movements_on_the_web(): void
    {
        $vehicle = OperationalVehicle::create(['registration' => '1234 ABC', 'registration_key' => '1234ABC', 'name' => 'Furgón', 'status' => 'available', 'created_by' => $this->office->id]);
        $this->actingAs($this->office);
        $data = ['code' => 'CEN', 'name' => 'Central', 'kind' => 'van', 'operational_vehicle_id' => $vehicle->id];
        $this->patch("/inventory/warehouses/{$this->main->id}", [...$data, 'responsible_user_id' => $this->technician->id])->assertSessionHasErrors('responsible_user_id');
        $this->patch("/inventory/warehouses/{$this->main->id}", [...$data, 'responsible_user_id' => $this->office->id])->assertSessionHasNoErrors();
        $this->assertSame([$this->office->id, $vehicle->id], [$this->main->fresh()->responsible_user_id, $this->main->fresh()->operational_vehicle_id]);
        $this->patch("/inventory/warehouses/{$this->main->id}", [...$data, 'kind' => 'warehouse', 'responsible_user_id' => $this->office->id])->assertSessionHasNoErrors();
        $this->assertSame([null, null], [$this->main->fresh()->responsible_user_id, $this->main->fresh()->operational_vehicle_id]);
        $this->get('/inventory/warehouses')->assertOk()->assertInertia(fn (Assert $page) => $page->has('people')->has('vehicles', 1));

        $product = $this->product();
        $this->post("/catalog/products/{$product->id}/barcodes", ['code' => '777'])->assertSessionHasNoErrors();
        $this->get("/catalog/{$product->id}")->assertOk()->assertInertia(fn (Assert $page) => $page->where('barcodes.0.code', '777'));
        $this->delete("/catalog/products/{$product->id}/barcodes/".ProductBarcode::sole()->id)->assertSessionHasNoErrors();
        $this->assertSame(0, ProductBarcode::count());

        app(StockLedger::class)->post(['type' => 'transfer', 'source_warehouse_id' => $this->main->id, 'destination_warehouse_id' => $this->van->id, 'lines' => [['product_id' => $product->id, 'quantity' => 1]]], $this->office->id);
        $this->get('/inventory?view=movements&type=transfer')->assertOk()->assertInertia(fn (Assert $page) => $page->has('movements.data', 1));
        $this->get('/inventory?view=movements')->assertInertia(fn (Assert $page) => $page->has('movements.data', 2));
        $this->get('/inventory?view=receipts')->assertOk()->assertInertia(fn (Assert $page) => $page->has('movements.data', 1));
    }
}
