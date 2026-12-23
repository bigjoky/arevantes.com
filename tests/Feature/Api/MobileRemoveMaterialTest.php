<?php

namespace Tests\Feature\Api;

use App\Models\AuditLog;
use App\Models\Installation;
use App\Models\InstallationAsset;
use App\Models\MaterialRequest;
use App\Models\Person;
use App\Models\Product;
use App\Models\SerialNumber;
use App\Models\StockMovement;
use App\Models\StockReservation;
use App\Models\TaxRate;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WorkOrder;
use App\Services\Inventory\ProjectMaterialPlanner;
use App\Services\Inventory\StockAvailability;
use App\Services\Inventory\StockLedger;
use App\Services\Inventory\WorkOrderKitAllocator;
use App\Services\Work\WorkOrderCrew;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobileRemoveMaterialTest extends TestCase
{
    use RefreshDatabase;

    private User $technician;

    private User $office;

    private Warehouse $van;

    private WorkOrder $order;

    protected function setUp(): void
    {
        parent::setUp();
        $this->technician = User::factory()->create(['role' => 'technician']);
        $this->office = User::factory()->create(['role' => 'commercial']);
        $this->van = Warehouse::create(['code' => 'V1', 'name' => 'Furgoneta 1', 'is_active' => true, 'is_usable' => true]);
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Ana', 'country' => 'Spain']);
        $installation = Installation::create(['person_id' => $customer->id, 'service_type' => 'solar', 'site_name' => 'Casa', 'site_address_line_1' => 'Calle Sol']);
        $this->order = WorkOrder::create(['installation_id' => $installation->id, 'assigned_user_id' => $this->technician->id, 'created_by' => $this->office->id, 'number' => 'OT-1', 'title' => 'Montaje', 'status' => 'in_progress', 'kind' => 'installation']);
        Sanctum::actingAs($this->technician, ['mobile']);
    }

    private function send(string $path, array $data = []): TestResponse
    {
        return $this->withHeader('Idempotency-Key', (string) Str::uuid())->postJson("/api/mobile/v1/{$path}", $data);
    }

    private function product(float $stock, ?string $serials = null, float $cost = 3): Product
    {
        $product = Product::create(['type' => 'product', 'name' => 'Material '.Str::random(6), 'sku' => 'M-'.Str::random(6), 'unit_id' => Unit::firstOrFail()->id, 'tax_rate_id' => TaxRate::firstOrFail()->id, 'sale_price' => 2, 'cost_price' => $cost, 'track_stock' => true, 'track_serials' => $serials !== null, 'is_active' => true]);
        app(StockLedger::class)->post(['type' => 'receipt', 'warehouse_id' => $this->van->id, 'lines' => [['product_id' => $product->id, 'quantity' => $stock, 'serials' => $serials]]], $this->office->id);

        return $product;
    }

    private function reserve(Product $product, float $quantity): StockReservation
    {
        return StockReservation::create(['installation_id' => $this->order->installation_id, 'work_order_id' => $this->order->id, 'warehouse_id' => $this->van->id, 'product_id' => $product->id, 'quantity' => $quantity, 'consumed_quantity' => 0, 'status' => 'active']);
    }

    private function material(StockReservation $reservation, string $action, array $data = []): TestResponse
    {
        return $this->send("work-orders/{$this->order->id}/materials/{$reservation->id}/{$action}", $data);
    }

    private function available(Product $product): float
    {
        return app(StockAvailability::class)->available($this->van->id, $product->id);
    }

    private function netCost(): float
    {
        return round((float) DB::table('stock_movement_lines')->join('stock_movements', 'stock_movements.id', '=', 'stock_movement_lines.stock_movement_id')->where('type', 'issue')->where('work_order_id', $this->order->id)->selectRaw('sum(-quantity * unit_cost) total')->value('total'), 2);
    }

    public function test_unused_material_is_released_and_leaves_the_list(): void
    {
        $product = $this->product(10);
        $unused = $this->reserve($product, 4);
        $partial = $this->reserve($product, 5);
        $this->material($partial, 'consume', ['quantity' => 2])->assertOk()->assertJsonPath('data.can_release', true)->assertJsonPath('data.can_return', true);
        $this->material($unused, 'release', ['reason' => 'No hace falta'])->assertOk()->assertJsonPath('data.status', 'released')->assertJsonPath('data.remaining_quantity', 0)->assertJsonPath('data.can_release', false);
        $this->assertSame(5.0, $this->available($product));
        $this->assertSame('No hace falta', AuditLog::where('auditable_type', $unused->getMorphClass())->where('auditable_id', $unused->id)->where('user_id', $this->technician->id)->latest('id')->first()->new_values['release_reason']);
        $this->material($partial, 'release')->assertOk()->assertJsonPath('data.status', 'consumed')->assertJsonPath('data.quantity', 2)->assertJsonPath('data.remaining_quantity', 0);
        $this->assertSame(8.0, $this->available($product));
        $this->getJson("/api/mobile/v1/work-orders/{$this->order->id}")->assertOk()->assertJsonCount(1, 'data.materials')->assertJsonPath('data.materials.0.id', $partial->id)->assertJsonPath('data.materials.0.can_return', true);
        $this->material($unused, 'release')->assertJsonValidationErrors('status');
    }

    public function test_used_material_goes_back_with_its_cost(): void
    {
        $product = $this->product(10);
        $reservation = $this->reserve($product, 6);
        $this->material($reservation, 'consume', ['quantity' => 2])->assertOk();
        $product->update(['cost_price' => 5]);
        $this->material($reservation, 'consume', ['quantity' => 2])->assertOk();
        $this->assertSame(16.0, $this->netCost());
        $this->material($reservation, 'return', ['quantity' => 5])->assertJsonValidationErrors('quantity');
        $this->material($reservation, 'return', ['quantity' => 3, 'reason' => 'Sobró'])->assertOk()
            ->assertJsonPath('data.consumed_quantity', 1)->assertJsonPath('data.quantity', 3)->assertJsonPath('data.remaining_quantity', 2)->assertJsonPath('data.status', 'active');
        $this->assertSame([3.0, 7.0], [$this->netCost(), $this->available($product)]);
        $movement = StockMovement::latest('id')->first();
        $this->assertSame(['Sobró', $reservation->id, $this->order->installation_id], [$movement->notes, $movement->stock_reservation_id, $movement->installation_id]);
        $this->assertNotNull($movement->source_movement_id);
        $this->material($reservation, 'release')->assertOk();
        $this->material($reservation, 'return', ['quantity' => 1])->assertOk()->assertJsonPath('data.status', 'released');
        $this->assertSame([0.0, 10.0], [$this->netCost(), $this->available($product)]);
        $this->getJson("/api/mobile/v1/work-orders/{$this->order->id}")->assertJsonCount(0, 'data.materials');
    }

    public function test_returned_material_counts_again_as_needed_for_the_project(): void
    {
        $product = $this->product(10);
        $this->order->installation->materialRequirements()->create(['product_id' => $product->id, 'description' => 'Panel', 'planned_quantity' => 4, 'unit_cost' => 3]);
        $this->assertSame(1, app(WorkOrderKitAllocator::class)->reserveAvailable($this->order));
        $reservation = StockReservation::sole();
        $this->material($reservation, 'consume', ['quantity' => 4])->assertOk();
        $this->assertSame(0, app(WorkOrderKitAllocator::class)->reserveAvailable($this->order));
        $this->material($reservation, 'return', ['quantity' => 3])->assertOk();
        $row = collect(app(ProjectMaterialPlanner::class)->summary($this->order->installation->fresh())['rows'])->firstWhere('product_id', $product->id);
        $this->assertEquals(1, $row['actual_quantity']);
        $this->assertSame(1, app(WorkOrderKitAllocator::class)->reserveAvailable($this->order));
        $this->assertEquals(3, StockReservation::latest('id')->first()->quantity);
    }

    public function test_only_the_serials_of_that_material_can_come_back(): void
    {
        $product = $this->product(4, "S1\nS2\nS3\nS4");
        [$first, $second] = [$this->reserve($product, 2), $this->reserve($product, 1)];
        $this->material($first, 'consume', ['quantity' => 2, 'serials' => "S2\nS1"])->assertOk()->assertJsonPath('data.consumed_serials', ['S1', 'S2']);
        $this->material($second, 'consume', ['quantity' => 1, 'serials' => 'S3'])->assertOk()->assertJsonPath('data.consumed_serials', ['S3']);
        $this->material($first, 'return', ['quantity' => 1])->assertJsonValidationErrors('serials');
        $this->material($first, 'return', ['quantity' => 1, 'serials' => 'S3'])->assertJsonValidationErrors('serials');
        $this->material($first, 'return', ['quantity' => 1, 'serials' => 'S4'])->assertJsonValidationErrors('serials');
        $this->material($first, 'return', ['quantity' => 1, 'serials' => 'S1'])->assertOk()->assertJsonPath('data.consumed_serials', ['S2']);
        $serial = SerialNumber::where('serial_number', 'S1')->sole();
        $this->assertSame(['available', $this->van->id, null], [$serial->status, $serial->warehouse_id, $serial->installation_id]);
        InstallationAsset::create(['installation_id' => $this->order->installation_id, 'product_id' => $product->id, 'serial_number_id' => SerialNumber::where('serial_number', 'S2')->value('id'), 'asset_tag' => 'EQ-1', 'name' => 'Inversor', 'category' => 'inverter', 'status' => 'active']);
        $error = $this->material($first, 'return', ['quantity' => 1, 'serials' => 'S2'])->assertUnprocessable()->json('errors.serials.0');
        $this->assertStringContainsString('equipo', $error);
        // La serie devuelta se puede volver a usar.
        $third = $this->reserve($product, 1);
        $this->material($third, 'consume', ['quantity' => 1, 'serials' => 'S1'])->assertOk()->assertJsonPath('data.consumed_serials', ['S1']);
    }

    public function test_closed_orders_and_other_people_are_refused(): void
    {
        $product = $this->product(10);
        $reservation = $this->reserve($product, 4);
        $this->material($reservation, 'consume', ['quantity' => 1])->assertOk();
        Sanctum::actingAs(User::factory()->create(['role' => 'technician']), ['mobile']);
        $this->material($reservation, 'release')->assertForbidden();
        $this->material($reservation, 'return', ['quantity' => 1])->assertForbidden();
        Sanctum::actingAs($this->technician, ['mobile']);
        $this->send("work-orders/{$this->order->id}/materials/".$this->reserveElsewhere($product)->id.'/release')->assertNotFound();
        WorkOrder::whereKey($this->order->id)->update(['status' => 'completed']);
        $this->material($reservation, 'release')->assertJsonValidationErrors('status');
        $this->material($reservation, 'return', ['quantity' => 1])->assertJsonValidationErrors('status');
        $this->getJson("/api/mobile/v1/work-orders/{$this->order->id}")->assertJsonPath('data.materials.0.can_release', false)->assertJsonPath('data.materials.0.can_return', false);
    }

    private function reserveElsewhere(Product $product): StockReservation
    {
        return StockReservation::create(['installation_id' => $this->order->installation_id, 'warehouse_id' => $this->van->id, 'product_id' => $product->id, 'quantity' => 1, 'consumed_quantity' => 0, 'status' => 'active']);
    }

    public function test_the_assigned_technician_does_the_same_on_the_web(): void
    {
        $product = $this->product(10);
        $reservation = $this->reserve($product, 4);
        $url = "/work-orders/{$this->order->id}/materials/{$reservation->id}";
        $this->actingAs(User::factory()->create(['role' => 'technician']))->delete($url)->assertForbidden();
        $this->actingAs($this->technician)->post("{$url}/consume", ['quantity' => 3])->assertSessionHasNoErrors();
        $key = (string) Str::uuid();
        foreach ([1, 2] as $attempt) {
            $this->post("{$url}/return", ['operation_key' => $key, 'quantity' => 1])->assertSessionHasNoErrors();
        }
        $this->assertEquals([2, 3], [$reservation->fresh()->consumed_quantity, $reservation->fresh()->quantity]);
        $this->delete($url, ['reason' => 'Sobra'])->assertSessionHasNoErrors();
        $this->assertSame('consumed', $reservation->fresh()->status);
        $this->post("{$url}/return", ['operation_key' => (string) Str::uuid(), 'quantity' => 2])->assertSessionHasNoErrors();
        $this->get("/work-orders/{$this->order->id}?tab=materials")->assertOk()->assertInertia(fn (Assert $page) => $page->has('content.data', 0));
        $this->actingAs($this->office)->get('/inventory?view=movements')->assertOk()->assertInertia(fn (Assert $page) => $page->where('movements.data.0.type', 'work_return'));
    }

    public function test_a_stock_count_compares_returned_serials_at_the_counting_time(): void
    {
        $this->van->update(['responsible_user_id' => $this->technician->id, 'kind' => 'van']);
        $product = $this->product(2, "S1\nS2");
        $reservation = $this->reserve($product, 1);
        $this->material($reservation, 'consume', ['quantity' => 1, 'serials' => 'S1'])->assertOk();
        $this->travel(1)->hours();
        $id = $this->send('stock/counts', ['warehouse_id' => $this->van->id])->assertCreated()->json('data.id');
        $at = now()->toIso8601String();
        $this->travel(1)->hours();
        $this->material($reservation, 'return', ['quantity' => 1, 'serials' => 'S1'])->assertOk();
        $this->send("stock/counts/{$id}/submit", ['lines' => [['product_id' => $product->id, 'quantity' => 1, 'serials' => ['S2'], 'counted_at' => $at]]])->assertOk()->assertJsonPath('data.status', 'posted');
    }

    public function test_a_line_can_be_removed_from_a_pending_request(): void
    {
        $product = $this->product(10);
        $lines = $this->send('material-requests', ['warehouse_id' => $this->van->id, 'lines' => [['product_id' => $product->id, 'quantity' => 1], ['free_text' => 'Bridas', 'quantity' => 2]]])->assertCreated()->assertJsonPath('data.can_cancel_lines', true)->json('data.lines');
        $request = MaterialRequest::sole();
        $path = "material-requests/{$request->id}/lines/";
        Sanctum::actingAs($this->office, ['mobile']);
        $this->getJson("/api/mobile/v1/material-requests/{$request->id}")->assertOk()->assertJsonPath('data.can_cancel_lines', false);
        $this->send($path.$lines[0]['id'].'/cancel')->assertNotFound();
        Sanctum::actingAs($this->technician, ['mobile']);
        $this->send($path.$lines[0]['id'].'/cancel')->assertOk()->assertJsonPath('data.status', 'pending')->assertJsonCount(1, 'data.lines');
        $this->send($path.$lines[0]['id'].'/cancel')->assertNotFound();
        $this->send($path.$lines[1]['id'].'/cancel')->assertOk()->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.can_cancel_lines', false)->assertJsonCount(1, 'data.lines');
        $this->send($path.$lines[1]['id'].'/cancel')->assertUnprocessable();
    }

    public function test_the_rest_of_the_team_sees_the_material_but_does_not_remove_it(): void
    {
        $product = $this->product(10);
        $reservation = $this->reserve($product, 4);
        $this->material($reservation, 'consume', ['quantity' => 1])->assertOk();
        $helper = User::factory()->create(['role' => 'technician']);
        $this->order->crew()->create(['user_id' => $helper->id, 'roles' => [array_key_first(WorkOrderCrew::ROLES)], 'created_by' => $this->office->id]);
        Sanctum::actingAs($helper, ['mobile']);
        $this->getJson("/api/mobile/v1/work-orders/{$this->order->id}")->assertOk()->assertJsonPath('data.materials.0.can_release', false)->assertJsonPath('data.materials.0.can_return', false);
        $this->material($reservation, 'release')->assertForbidden();
        $this->material($reservation, 'return', ['quantity' => 1])->assertForbidden();
        $url = "/work-orders/{$this->order->id}/materials/{$reservation->id}";
        $this->actingAs($helper)->delete($url)->assertForbidden();
        $this->post("{$url}/return", ['operation_key' => (string) Str::uuid(), 'quantity' => 1])->assertForbidden();
        $this->assertEquals([1, 4, 'active'], [$reservation->fresh()->consumed_quantity, $reservation->fresh()->quantity, $reservation->fresh()->status]);
    }

    public function test_the_office_frees_what_a_closed_order_left_reserved(): void
    {
        $product = $this->product(10);
        $reservation = $this->reserve($product, 4);
        $this->material($reservation, 'consume', ['quantity' => 1])->assertOk();
        WorkOrder::whereKey($this->order->id)->update(['status' => 'completed']);
        $url = "/work-orders/{$this->order->id}/materials/{$reservation->id}";
        $this->actingAs($this->technician)->delete($url)->assertSessionHasErrors('status');
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->post("{$url}/return", ['operation_key' => (string) Str::uuid(), 'quantity' => 1])->assertSessionHasErrors('status');
        $this->delete($url)->assertSessionHasNoErrors();
        $this->assertEquals([1, 1, 'consumed'], [$reservation->fresh()->consumed_quantity, $reservation->fresh()->quantity, $reservation->fresh()->status]);
        $this->assertSame(9.0, $this->available($product));
    }
}
