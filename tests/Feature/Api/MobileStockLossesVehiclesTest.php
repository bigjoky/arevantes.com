<?php

namespace Tests\Feature\Api;

use App\Models\Installation;
use App\Models\OperationalVehicle;
use App\Models\OperationalVehicleBlock;
use App\Models\Person;
use App\Models\Product;
use App\Models\SerialNumber;
use App\Models\StockLoss;
use App\Models\StockMovement;
use App\Models\StockMovementLine;
use App\Models\StockWriteOff;
use App\Models\TaxRate;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WorkOrder;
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

class MobileStockLossesVehiclesTest extends TestCase
{
    use RefreshDatabase;

    private User $technician;

    private User $office;

    private Warehouse $van;

    private Warehouse $quarantine;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('filesystems.private'));
        $this->technician = User::factory()->create(['role' => 'technician']);
        $this->office = User::factory()->create(['role' => 'commercial']);
        $this->van = Warehouse::create(['code' => 'VAN-T', 'name' => 'Furgoneta', 'is_active' => true, 'is_usable' => true]);
        $this->quarantine = Warehouse::create(['code' => 'DAMAGED', 'name' => 'Material dañado', 'is_active' => true, 'is_usable' => false]);
    }

    private function confirmation(): array
    {
        return ['quarantine_warehouse_id' => $this->quarantine->id, 'responsible_party' => 'internal'];
    }

    private function asMobile(?User $user = null): void
    {
        Sanctum::actingAs($user ?? $this->technician, ['mobile']);
    }

    private function send(string $path, array $data = []): TestResponse
    {
        return $this->withHeader('Idempotency-Key', (string) Str::uuid())->post('/api/mobile/v1/'.$path, $data, ['Accept' => 'application/json']);
    }

    private function product(bool $serials = false, int $stock = 10, ?string $codes = null): Product
    {
        $product = Product::create(['type' => 'product', 'name' => 'Material '.Str::random(4), 'sku' => 'M-'.Str::random(6), 'unit_id' => Unit::firstOrFail()->id, 'tax_rate_id' => TaxRate::firstOrFail()->id, 'sale_price' => 2, 'cost_price' => 1, 'track_stock' => true, 'track_serials' => $serials, 'is_active' => true]);
        app(StockLedger::class)->post(['type' => 'receipt', 'warehouse_id' => $this->van->id, 'lines' => [['product_id' => $product->id, 'quantity' => $stock, 'unit_cost' => 1, 'serials' => $codes]]], $this->office->id);

        return $product;
    }

    private function vehicle(): OperationalVehicle
    {
        return OperationalVehicle::create(['registration' => '1234 ABC', 'registration_key' => '1234ABC', 'name' => 'Furgón 1', 'status' => 'available', 'created_by' => $this->office->id]);
    }

    public function test_loss_only_changes_stock_after_the_office_confirms_it(): void
    {
        $product = $this->product();
        $stock = fn () => app(StockAvailability::class)->available($this->van->id, $product->id);
        $this->asMobile();
        $id = $this->send('stock/losses', ['warehouse_id' => $this->van->id, 'product_id' => $product->id, 'quantity' => '2.5', 'reason' => 'broken', 'photo' => UploadedFile::fake()->image('rota.jpg')])
            ->assertCreated()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.quantity', 2.5)->assertJsonPath('data.has_photo', true)->json('data.id');
        $this->assertSame(10.0, $stock());
        $this->assertSame(1, $this->office->notifications()->count());

        $this->actingAs($this->technician, 'web')->post("/inventory/losses/{$id}/confirm", $this->confirmation())->assertForbidden();
        $this->get('/inventory/losses')->assertForbidden();

        $this->actingAs($this->office, 'web')->get('/inventory/losses')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('inventory/losses/index')->where('losses.data.0.available_quantity', 10)->missing('losses.data.0.photo_path'));
        $this->get("/inventory/losses/{$id}/photo")->assertOk();
        $this->post("/inventory/losses/{$id}/confirm", $this->confirmation())->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(7.5, $stock());
        $this->post("/inventory/losses/{$id}/confirm", $this->confirmation())->assertStatus(422);
        $this->assertSame(['quarantine'], StockMovement::where('type', '!=', 'receipt')->pluck('type')->all());
        $this->assertEquals(2.5, StockMovementLine::where('warehouse_id', $this->quarantine->id)->sum('quantity'));
        $writeOff = StockWriteOff::sole();
        $this->assertSame($writeOff->id, StockLoss::find($id)->stock_write_off_id);
        $this->assertSame(['breakage', 'quarantined', 'internal'], [$writeOff->reason, $writeOff->status, $writeOff->responsible_party]);
        $evidence = $writeOff->attachments()->sole();
        $this->assertNotSame(StockLoss::find($id)->photo_path, $evidence->path);
        Storage::disk(config('filesystems.private'))->assertExists($evidence->path);
        $this->post(route('stock-write-offs.write-off', $writeOff))->assertSessionHasNoErrors();
        $this->assertSame('written_off', $writeOff->refresh()->status);

        $this->asMobile();
        $this->getJson("/api/mobile/v1/stock/losses/{$id}")->assertOk()->assertJsonPath('data.status', 'confirmed')->assertJsonPath('data.can_cancel', false);
        $this->assertContains(['type' => 'stock_loss', 'id' => $id], collect($this->getJson('/api/mobile/v1/notifications')->json('data'))->pluck('target')->all());
        $this->send("stock/losses/{$id}/cancel")->assertUnprocessable();
    }

    public function test_confirmation_without_enough_stock_keeps_the_loss_pending(): void
    {
        $product = $this->product(stock: 1);
        $this->asMobile();
        $id = $this->send('stock/losses', ['warehouse_id' => $this->van->id, 'product_id' => $product->id, 'quantity' => 3, 'reason' => 'lost'])->assertCreated()->json('data.id');
        $this->actingAs($this->office, 'web')->post("/inventory/losses/{$id}/confirm", $this->confirmation())->assertSessionHasErrors('lines');
        $this->post("/inventory/losses/{$id}/confirm", ['responsible_party' => 'internal'])->assertSessionHasErrors('quarantine_warehouse_id');
        $this->post("/inventory/losses/{$id}/confirm", ['quarantine_warehouse_id' => $this->van->id, 'responsible_party' => 'x'])->assertSessionHasErrors(['quarantine_warehouse_id', 'responsible_party']);
        $this->assertSame('pending', StockLoss::find($id)->status);
        $this->assertSame(0, StockWriteOff::count());

        $this->post("/inventory/losses/{$id}/reject")->assertSessionHasErrors('decision_notes');
        $this->post("/inventory/losses/{$id}/reject", ['decision_notes' => 'Cantidad incorrecta'])->assertRedirect();
        $this->asMobile();
        $this->getJson('/api/mobile/v1/stock/losses')->assertOk()->assertJsonPath('data.0.decision_notes', 'Cantidad incorrecta');
    }

    public function test_serialized_losses_need_one_serial_per_unit_and_quarantine_it(): void
    {
        $product = $this->product(serials: true, stock: 2, codes: "S1\nS2");
        $data = ['warehouse_id' => $this->van->id, 'product_id' => $product->id, 'quantity' => 1, 'reason' => 'defective'];
        $this->asMobile();
        $this->send('stock/losses', $data)->assertUnprocessable()->assertJsonValidationErrors('serials');
        $id = $this->send('stock/losses', [...$data, 'serials' => ' S2 '])->assertCreated()->assertJsonPath('data.serials', ['S2'])->json('data.id');
        $this->actingAs($this->office, 'web')->post("/inventory/losses/{$id}/confirm", $this->confirmation())->assertSessionHasNoErrors();
        $this->assertSame($this->quarantine->id, SerialNumber::where('serial_number', 'S2')->value('warehouse_id'));
        $this->assertSame($this->van->id, SerialNumber::where('serial_number', 'S1')->value('warehouse_id'));
    }

    public function test_crew_can_link_the_order_and_other_commercials_cannot(): void
    {
        $product = $this->product();
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Ana', 'country' => 'Spain']);
        $installation = Installation::create(['person_id' => $customer->id, 'service_type' => 'solar', 'site_name' => 'Casa', 'site_address_line_1' => 'Calle Sol']);
        $order = WorkOrder::create(['installation_id' => $installation->id, 'assigned_user_id' => User::factory()->create(['role' => 'technician'])->id, 'created_by' => $this->office->id, 'number' => 'OT-M1', 'title' => 'Trabajo', 'kind' => 'installation', 'status' => 'planned']);
        $data = ['warehouse_id' => $this->van->id, 'product_id' => $product->id, 'quantity' => 1, 'reason' => 'lost', 'work_order_id' => $order->id];
        $this->asMobile();
        $this->send('stock/losses', $data)->assertJsonValidationErrors('work_order_id');
        $order->crew()->create(['user_id' => $this->technician->id]);
        $id = $this->send('stock/losses', $data)->assertCreated()->json('data.id');
        $this->asMobile(User::factory()->create(['role' => 'commercial']));
        $this->send('stock/losses', $data)->assertJsonValidationErrors('work_order_id');

        $this->actingAs($this->office, 'web')->post("/inventory/losses/{$id}/confirm", $this->confirmation())->assertSessionHasNoErrors();
        $this->assertSame($installation->id, StockWriteOff::sole()->installation_id);
    }

    public function test_losses_are_private_and_can_be_cancelled_while_pending(): void
    {
        $product = $this->product();
        $this->asMobile();
        $id = $this->send('stock/losses', ['warehouse_id' => $this->van->id, 'product_id' => $product->id, 'quantity' => 1, 'reason' => 'other'])->assertCreated()->json('data.id');
        $this->asMobile(User::factory()->create(['role' => 'technician']));
        $this->getJson("/api/mobile/v1/stock/losses/{$id}")->assertNotFound();
        $this->send("stock/losses/{$id}/cancel")->assertNotFound();
        $this->asMobile();
        $this->send("stock/losses/{$id}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->send("stock/losses/{$id}/cancel")->assertOk();
    }

    public function test_free_vehicle_is_reserved_directly_and_overlaps_are_rejected(): void
    {
        $vehicle = $this->vehicle();
        $start = now()->addDay()->setTime(9, 0);
        $period = ['starts_at' => $start->toIso8601String(), 'ends_at' => $start->copy()->addHours(3)->toIso8601String()];
        $query = '/api/mobile/v1/vehicles?'.http_build_query($period);
        $this->asMobile();
        $this->getJson($query)->assertOk()->assertJsonPath('data.0.available', true);
        $id = $this->send('vehicle-reservations', ['vehicle_id' => $vehicle->id, 'purpose' => 'Recoger material', ...$period])
            ->assertCreated()->assertJsonPath('data.status', 'active')->assertJsonPath('data.vehicle.name', 'Furgón 1')->json('data.id');
        $this->getJson($query)->assertOk()->assertJsonPath('data.0.available', false);
        $this->getJson('/api/mobile/v1/vehicle-reservations')->assertOk()->assertJsonCount(1, 'data');

        $this->asMobile(User::factory()->create(['role' => 'technician']));
        $this->send('vehicle-reservations', ['vehicle_id' => $vehicle->id, 'purpose' => 'Otro', ...$period])->assertUnprocessable()->assertJsonValidationErrors('vehicle_id');
        $this->getJson('/api/mobile/v1/vehicle-reservations')->assertOk()->assertJsonCount(0, 'data');
        $this->send("vehicle-reservations/{$id}/cancel")->assertNotFound();

        $this->asMobile();
        $this->send("vehicle-reservations/{$id}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->send("vehicle-reservations/{$id}/cancel")->assertOk();
        $this->getJson($query)->assertJsonPath('data.0.available', true);
    }

    public function test_invalid_periods_and_office_blocks_are_not_reservable(): void
    {
        $vehicle = $this->vehicle();
        $this->asMobile();
        $this->getJson('/api/mobile/v1/vehicles')->assertUnprocessable()->assertJsonValidationErrors(['starts_at', 'ends_at']);
        $past = ['starts_at' => now()->subDays(2)->toIso8601String(), 'ends_at' => now()->subDay()->toIso8601String()];
        $this->send('vehicle-reservations', ['vehicle_id' => $vehicle->id, 'purpose' => 'x', ...$past])->assertJsonValidationErrors('ends_at');

        $block = OperationalVehicleBlock::create(['vehicle_id' => $vehicle->id, 'starts_at_utc' => now()->utc(), 'ends_at_utc' => now()->addDay()->utc(), 'reason' => 'Taller', 'created_by' => $this->office->id]);
        $this->send('vehicle-reservations', ['vehicle_id' => $vehicle->id, 'purpose' => 'x', 'starts_at' => now()->addHour()->toIso8601String(), 'ends_at' => now()->addHours(2)->toIso8601String()])->assertJsonValidationErrors('vehicle_id');
        $this->send("vehicle-reservations/{$block->id}/cancel")->assertNotFound();
    }

    public function test_office_cancellation_notifies_the_holder(): void
    {
        $vehicle = $this->vehicle();
        $this->asMobile();
        $id = $this->send('vehicle-reservations', ['vehicle_id' => $vehicle->id, 'purpose' => 'Visita', 'starts_at' => now()->addHour()->toIso8601String(), 'ends_at' => now()->addHours(2)->toIso8601String()])->assertCreated()->json('data.id');

        $this->actingAs($this->office, 'web')->get('/operations/vehicles')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('vehicles.0.blocks.0.holder.name', $this->technician->name));
        $this->patch("/operations/vehicles/{$vehicle->id}/blocks/{$id}/cancel", ['reason' => 'Avería'])->assertRedirect();
        $this->assertStringContainsString('Avería', $this->technician->notifications()->sole()->data['message']);

        $this->asMobile();
        $this->getJson('/api/mobile/v1/vehicle-reservations')->assertJsonPath('data.0.cancellation_reason', 'Avería');
        $this->getJson('/api/mobile/v1/notifications')->assertJsonPath('data.0.target', ['type' => 'vehicle_reservation', 'id' => $id]);
    }

    public function test_work_orders_expose_their_vehicle(): void
    {
        $vehicle = $this->vehicle();
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Ana', 'country' => 'Spain']);
        $installation = Installation::create(['person_id' => $customer->id, 'service_type' => 'solar', 'site_name' => 'Casa', 'site_address_line_1' => 'Calle Sol']);
        $order = WorkOrder::create(['installation_id' => $installation->id, 'assigned_user_id' => $this->technician->id, 'created_by' => $this->office->id, 'number' => 'OT-V1', 'title' => 'Trabajo', 'kind' => 'installation', 'status' => 'planned', 'vehicle_id' => $vehicle->id]);
        $this->asMobile();
        $expected = ['id' => $vehicle->id, 'name' => 'Furgón 1', 'registration' => '1234 ABC'];
        $this->getJson('/api/mobile/v1/work-orders')->assertOk()->assertJsonPath('data.0.vehicle', $expected);
        $this->getJson("/api/mobile/v1/work-orders/{$order->id}")->assertOk()->assertJsonPath('data.vehicle', $expected);
    }
}
