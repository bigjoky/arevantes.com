<?php

namespace Tests\Feature\Api;

use App\Models\FieldServiceProfile;
use App\Models\Installation;
use App\Models\Product;
use App\Models\StockReservation;
use App\Models\TaxRate;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WorkOrder;
use App\Services\Inventory\StockLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobileUnplannedMaterialTest extends TestCase
{
    use RefreshDatabase;

    private User $technician;

    private WorkOrder $order;

    private Warehouse $van;

    private Product $cable;

    protected function setUp(): void
    {
        parent::setUp();
        $this->technician = User::factory()->create(['role' => 'technician']);
        FieldServiceProfile::create(['user_id' => $this->technician->id, 'weekly_schedule' => array_fill(1, 7, [['start' => '00:00', 'end' => '24:00']]), 'daily_capacity_minutes' => 1440, 'is_available' => true]);
        $installation = Installation::create(['service_type' => 'solar', 'status' => 'in_progress', 'site_address_line_1' => 'Calle Sol 1']);
        $this->order = WorkOrder::create(['installation_id' => $installation->id, 'assigned_user_id' => $this->technician->id, 'number' => 'WO-UNPLANNED', 'title' => 'Install', 'kind' => 'installation', 'status' => 'in_progress']);
        $this->van = Warehouse::create(['code' => 'VAN-1', 'name' => 'Furgoneta 1', 'is_active' => true, 'is_usable' => true]);
        $this->cable = $this->product('Cable solar 6mm', 'CAB-6');
        app(StockLedger::class)->post(['type' => 'receipt', 'warehouse_id' => $this->van->id, 'lines' => [['product_id' => $this->cable->id, 'quantity' => 10, 'unit_cost' => 1]]], $this->technician->id);
    }

    private function product(string $name, string $sku, bool $serials = false): Product
    {
        return Product::create(['type' => 'product', 'sku' => $sku, 'name' => $name, 'unit_id' => Unit::firstOrFail()->id, 'tax_rate_id' => TaxRate::firstOrFail()->id, 'sale_price' => 2, 'cost_price' => 1, 'track_stock' => true, 'track_serials' => $serials, 'is_active' => true]);
    }

    public function test_available_stock_discounts_active_reservations_and_filters(): void
    {
        $closed = Warehouse::create(['code' => 'OLD', 'name' => 'Cerrado', 'is_active' => true, 'is_usable' => false]);
        app(StockLedger::class)->post(['type' => 'receipt', 'warehouse_id' => $closed->id, 'lines' => [['product_id' => $this->cable->id, 'quantity' => 5, 'unit_cost' => 1]]], $this->technician->id);
        $this->product('Sin stock', 'NONE');
        StockReservation::create(['work_order_id' => $this->order->id, 'warehouse_id' => $this->van->id, 'product_id' => $this->cable->id, 'quantity' => 3, 'consumed_quantity' => 1, 'status' => 'active']);
        Sanctum::actingAs($this->technician, ['mobile']);

        $this->getJson('/api/mobile/v1/stock/available')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.product.sku', 'CAB-6')
            ->assertJsonPath('data.0.warehouse_id', $this->van->id)
            ->assertJsonPath('data.0.available_quantity', 8)
            ->assertJsonCount(1, 'warehouses');
        $this->getJson('/api/mobile/v1/stock/available?q=cable')->assertJsonCount(1, 'data');
        $this->getJson('/api/mobile/v1/stock/available?q=inversor')->assertJsonCount(0, 'data');
    }

    public function test_technician_consumes_unplanned_material_idempotently(): void
    {
        Sanctum::actingAs($this->technician, ['mobile']);
        $key = (string) Str::uuid();
        $payload = ['warehouse_id' => $this->van->id, 'product_id' => $this->cable->id, 'quantity' => 4];

        $this->withHeader('Idempotency-Key', $key)->postJson("/api/mobile/v1/work-orders/{$this->order->id}/materials/unplanned", $payload)
            ->assertCreated()
            ->assertJsonPath('data.status', 'consumed')
            ->assertJsonPath('data.consumed_quantity', 4)
            ->assertJsonPath('data.product.sku', 'CAB-6');
        $this->withHeader('Idempotency-Key', $key)->postJson("/api/mobile/v1/work-orders/{$this->order->id}/materials/unplanned", $payload)
            ->assertCreated()
            ->assertHeader('Idempotency-Replayed', 'true');

        $this->assertDatabaseCount('stock_reservations', 1);
        $this->getJson('/api/mobile/v1/stock/available')->assertJsonPath('data.0.available_quantity', 6);
        $this->getJson("/api/mobile/v1/work-orders/{$this->order->id}")->assertJsonPath('data.materials.0.status', 'consumed');
    }

    public function test_unplanned_material_rejects_shortage_fractional_serials_and_foreign_orders(): void
    {
        Sanctum::actingAs($this->technician, ['mobile']);
        $url = "/api/mobile/v1/work-orders/{$this->order->id}/materials/unplanned";

        $this->withHeader('Idempotency-Key', (string) Str::uuid())->postJson($url, ['warehouse_id' => $this->van->id, 'product_id' => $this->cable->id, 'quantity' => 11])
            ->assertUnprocessable()->assertJsonValidationErrors(['quantity']);
        $meter = $this->product('Contador', 'MET', serials: true);
        $this->withHeader('Idempotency-Key', (string) Str::uuid())->postJson($url, ['warehouse_id' => $this->van->id, 'product_id' => $meter->id, 'quantity' => 0.5])
            ->assertUnprocessable()->assertJsonValidationErrors(['quantity']);
        $this->assertDatabaseCount('stock_reservations', 0);

        Sanctum::actingAs(User::factory()->create(['role' => 'technician']), ['mobile']);
        $this->withHeader('Idempotency-Key', (string) Str::uuid())->postJson($url, ['warehouse_id' => $this->van->id, 'product_id' => $this->cable->id, 'quantity' => 1])
            ->assertForbidden();
    }

    public function test_unplanned_material_needs_an_open_order_a_paid_installation_and_the_person_in_charge(): void
    {
        $url = "/api/mobile/v1/work-orders/{$this->order->id}/materials/unplanned";
        $send = fn () => $this->withHeader('Idempotency-Key', (string) Str::uuid())->postJson($url, ['warehouse_id' => $this->van->id, 'product_id' => $this->cable->id, 'quantity' => 1]);
        $mate = User::factory()->create(['role' => 'technician']);
        $this->order->crew()->create(['key' => 'user:'.$mate->id, 'user_id' => $mate->id]);
        Sanctum::actingAs($mate, ['mobile']);
        $send()->assertForbidden();

        Sanctum::actingAs($this->technician, ['mobile']);
        $this->order->installation->forceFill(['financial_status' => 'pending'])->save();
        $send()->assertUnprocessable()->assertJsonValidationErrors(['financial_status']);
        $this->order->installation->forceFill(['financial_status' => 'confirmed'])->save();
        $this->order->forceFill(['status' => 'completed'])->saveQuietly();
        $send()->assertUnprocessable()->assertJsonValidationErrors(['status']);
        $this->assertDatabaseCount('stock_reservations', 0);

        $this->order->forceFill(['status' => 'in_progress'])->saveQuietly();
        $send()->assertCreated()->assertJsonPath('data.can_return', true);
    }

    public function test_stock_search_ignores_case_and_accents(): void
    {
        $this->cable->update(['name' => 'Protección eléctrica']);
        Sanctum::actingAs($this->technician, ['mobile']);

        $this->getJson('/api/mobile/v1/stock/available?q=PROTECCION')->assertOk()->assertJsonCount(1, 'data');
    }
}
