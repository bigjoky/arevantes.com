<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\PurchaseSetting;
use App\Models\SerialNumber;
use App\Models\StockMovementLine;
use App\Models\StockWriteOff;
use App\Models\TaxRate;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StockWriteOffTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $main;

    private Warehouse $quarantine;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('filesystems.private'));
        $this->main = Warehouse::create(['code' => 'MAIN', 'name' => 'Main', 'is_usable' => true, 'is_active' => true]);
        $this->quarantine = Warehouse::create(['code' => 'DAMAGED', 'name' => 'Damaged', 'is_usable' => false, 'is_active' => true]);
    }

    public function test_broken_serialized_panel_is_quarantined_documented_and_written_off(): void
    {
        $user = User::factory()->create(['role' => 'commercial']);
        $panel = $this->product('PANEL-450', true, 120);
        $this->receive($user, $panel, 2, "SN-1\nSN-2");

        $this->actingAs($user)->post(route('stock-write-offs.store'), [
            'product_id' => $panel->id,
            'origin_warehouse_id' => $this->main->id,
            'quarantine_warehouse_id' => $this->quarantine->id,
            'quantity' => 1,
            'serials' => 'SN-1',
            'reason' => 'breakage',
            'responsible_party' => 'internal',
            'description' => 'Panel dropped while unloading the van',
            'occurred_on' => today()->toDateString(),
        ])->assertRedirect();

        $writeOff = StockWriteOff::firstOrFail();
        $this->assertSame('quarantined', $writeOff->status);
        $this->assertSame('120.00', $writeOff->total_cost);
        $this->assertSame(1.0, $this->stock($this->main, $panel));
        $this->assertSame(1.0, $this->stock($this->quarantine, $panel));
        $this->assertSame($this->quarantine->id, SerialNumber::where('serial_number', 'SN-1')->value('warehouse_id'));

        // Quarantined material cannot be consumed.
        $this->post(route('inventory.movements.store'), [
            'type' => 'issue', 'warehouse_id' => $this->quarantine->id,
            'lines' => [['product_id' => $panel->id, 'quantity' => 1, 'serials' => 'SN-1']],
        ])->assertSessionHasErrors('lines');

        // Evidence is required before the write-off.
        $this->post(route('stock-write-offs.write-off', $writeOff))->assertSessionHasErrors('attachments');
        $this->post(route('stock-write-offs.attachments.store', $writeOff), [
            'kind' => 'evidence',
            'attachments' => [UploadedFile::fake()->image('broken.jpg')],
        ])->assertRedirect();

        $this->post(route('stock-write-offs.write-off', $writeOff), ['disposal_reference' => 'RAEE gestor 123'])->assertRedirect();

        $writeOff->refresh();
        $this->assertSame('written_off', $writeOff->status);
        $this->assertFalse($writeOff->approval_required);
        $this->assertSame('RAEE gestor 123', $writeOff->disposal_reference);
        $this->assertDatabaseHas('stock_movements', ['id' => $writeOff->resolution_movement_id, 'type' => 'write_off', 'reference' => $writeOff->number]);
        $this->assertSame(0.0, $this->stock($this->quarantine, $panel));
        $serial = SerialNumber::where('serial_number', 'SN-1')->firstOrFail();
        $this->assertSame('written_off', $serial->status);
        $this->assertNull($serial->warehouse_id);
        $this->assertDatabaseHas('serial_number_events', ['serial_number_id' => $serial->id, 'event_type' => 'written_off']);
        $this->assertDatabaseCount('journal_entries', 0);

        // Resolved records keep their documentation and cannot be resolved twice.
        $attachment = $writeOff->attachments()->firstOrFail();
        $this->delete(route('stock-write-offs.attachments.destroy', [$writeOff, $attachment]))->assertStatus(422);
        $this->post(route('stock-write-offs.write-off', $writeOff))->assertSessionHasErrors('status');
        $this->get(route('stock-write-offs.attachments.download', [$writeOff, $attachment]))->assertOk();
    }

    public function test_write_off_above_threshold_requires_an_authorized_approver(): void
    {
        PurchaseSetting::current()->update(['write_off_approval_threshold' => 100]);
        $commercial = User::factory()->create(['role' => 'commercial']);
        $admin = User::factory()->create(['role' => 'admin']);
        $product = $this->product('INVERTER', false, 80);
        $this->receive($commercial, $product, 5);
        $writeOff = $this->report($commercial, $product, 2);
        $this->post(route('stock-write-offs.attachments.store', $writeOff), [
            'kind' => 'evidence',
            'attachments' => [UploadedFile::fake()->create('incident.pdf', 20, 'application/pdf')],
        ])->assertRedirect();

        $this->get(route('stock-write-offs.show', $writeOff))->assertInertia(fn (Assert $page) => $page
            ->component('inventory/write-offs/show')
            ->where('approval.required', true)
            ->where('approval.canApprove', false));
        $this->post(route('stock-write-offs.write-off', $writeOff))->assertForbidden();
        $this->assertSame('quarantined', $writeOff->refresh()->status);

        $this->actingAs($admin)->post(route('stock-write-offs.write-off', $writeOff))->assertRedirect();
        $writeOff->refresh();
        $this->assertSame('written_off', $writeOff->status);
        $this->assertTrue($writeOff->approval_required);
        $this->assertSame($admin->id, $writeOff->approved_by);
        $this->assertSame(3.0, $this->stock($this->main, $product));
    }

    public function test_repaired_material_returns_to_usable_stock(): void
    {
        $user = User::factory()->create(['role' => 'commercial']);
        $product = $this->product('CABLE', false, 2);
        $this->receive($user, $product, 10);
        $writeOff = $this->report($user, $product, 3);

        $this->post(route('stock-write-offs.release', $writeOff), ['destination_warehouse_id' => $this->quarantine->id, 'resolution_notes' => 'Repaired'])->assertSessionHasErrors('destination_warehouse_id');
        $this->post(route('stock-write-offs.release', $writeOff), ['destination_warehouse_id' => $this->main->id, 'resolution_notes' => 'Insulation repaired and tested'])->assertRedirect();

        $writeOff->refresh();
        $this->assertSame('released', $writeOff->status);
        $this->assertSame(10.0, $this->stock($this->main, $product));
        $this->assertSame(0.0, $this->stock($this->quarantine, $product));
        $this->assertDatabaseHas('stock_movements', ['id' => $writeOff->resolution_movement_id, 'type' => 'quarantine_release']);
    }

    public function test_material_already_in_quarantine_is_registered_without_a_second_move(): void
    {
        $user = User::factory()->create(['role' => 'commercial']);
        $product = $this->product('BATTERY', false, 50);
        $this->actingAs($user)->post(route('inventory.movements.store'), [
            'type' => 'receipt', 'warehouse_id' => $this->quarantine->id,
            'lines' => [['product_id' => $product->id, 'quantity' => 2, 'unit_cost' => 50]],
        ])->assertRedirect();

        $first = $this->report($user, $product, 2, $this->quarantine);
        $this->assertNull($first->quarantine_movement_id);
        $this->assertSame($this->quarantine->id, $first->quarantine_warehouse_id);

        // The same units cannot be claimed twice by open write-offs.
        $this->post(route('stock-write-offs.store'), $this->payload($product, 1, $this->quarantine))->assertSessionHasErrors('quantity');
        $this->assertSame(1, StockWriteOff::count());
    }

    public function test_register_filters_summarises_and_exports_the_period(): void
    {
        $user = User::factory()->create(['role' => 'commercial']);
        $technician = User::factory()->create(['role' => 'technician']);
        $product = $this->product('MOUNT', false, 10);
        $this->receive($user, $product, 10);
        $this->report($user, $product, 2);
        $old = $this->report($user, $product, 1);
        $old->update(['occurred_on' => '2026-01-15', 'claim_party' => 'carrier', 'claim_reference' => 'CL-1', 'claim_status' => 'accepted', 'recovered_amount' => 8]);

        $this->actingAs($technician)->get(route('stock-write-offs.index'))->assertForbidden();
        $this->actingAs($user)->get(route('stock-write-offs.index', ['from' => today()->startOfMonth()->toDateString()]))
            ->assertInertia(fn (Assert $page) => $page
                ->component('inventory/write-offs/index')
                ->has('writeOffs.data', 1)
                ->where('summary.quarantined.records', 1)
                ->where('summary.quarantined.value', 20)
                ->where('summary.recovered', 0));
        $this->get(route('stock-write-offs.index'))->assertInertia(fn (Assert $page) => $page->where('summary.recovered', 8));

        $csv = $this->get(route('stock-write-offs.export', ['from' => '2026-01-01', 'to' => '2026-01-31']))->assertOk()->streamedContent();
        $this->assertStringContainsString($old->number, $csv);
        $this->assertStringContainsString('Transportista', $csv);
        $this->assertSame(2, substr_count(trim($csv), "\n") + 1);
    }

    public function test_claim_recovered_amount_requires_an_accepted_claim(): void
    {
        $user = User::factory()->create(['role' => 'commercial']);
        $product = $this->product('PANEL', false, 100);
        $this->receive($user, $product, 1);
        $writeOff = $this->report($user, $product, 1);

        $this->patch(route('stock-write-offs.claim', $writeOff), ['claim_party' => 'insurer', 'claim_reference' => 'SIN-9', 'claim_status' => 'open', 'recovered_amount' => 50])->assertSessionHasErrors('recovered_amount');
        $this->patch(route('stock-write-offs.claim', $writeOff), ['claim_party' => 'insurer', 'claim_reference' => 'SIN-9', 'claim_status' => 'accepted', 'claimed_amount' => 100, 'recovered_amount' => 70])->assertRedirect();
        $this->assertSame('70.00', $writeOff->refresh()->recovered_amount);
        $this->patch(route('stock-write-offs.claim', $writeOff), ['claim_party' => ''])->assertRedirect();
        $this->assertNull($writeOff->refresh()->claim_reference);
    }

    private function report(User $user, Product $product, float $quantity, ?Warehouse $origin = null): StockWriteOff
    {
        $this->actingAs($user)->post(route('stock-write-offs.store'), $this->payload($product, $quantity, $origin))->assertSessionHasNoErrors();

        return StockWriteOff::latest('id')->firstOrFail();
    }

    private function payload(Product $product, float $quantity, ?Warehouse $origin = null): array
    {
        return [
            'product_id' => $product->id,
            'origin_warehouse_id' => ($origin ?? $this->main)->id,
            'quarantine_warehouse_id' => $origin ? null : $this->quarantine->id,
            'quantity' => $quantity,
            'reason' => 'breakage',
            'responsible_party' => 'carrier',
            'description' => 'Damaged during transport',
            'occurred_on' => today()->toDateString(),
        ];
    }

    private function receive(User $user, Product $product, float $quantity, ?string $serials = null): void
    {
        $this->actingAs($user)->post(route('inventory.movements.store'), [
            'type' => 'receipt', 'warehouse_id' => $this->main->id,
            'lines' => [['product_id' => $product->id, 'quantity' => $quantity, 'unit_cost' => $product->cost_price, 'serials' => $serials]],
        ])->assertSessionHasNoErrors();
    }

    private function stock(Warehouse $warehouse, Product $product): float
    {
        return (float) StockMovementLine::where('warehouse_id', $warehouse->id)->where('product_id', $product->id)->sum('quantity');
    }

    private function product(string $sku, bool $serialized, float $cost): Product
    {
        return Product::create([
            'type' => 'product', 'sku' => $sku, 'name' => $sku,
            'unit_id' => Unit::firstOrFail()->id, 'tax_rate_id' => TaxRate::firstOrFail()->id,
            'sale_price' => $cost * 2, 'cost_price' => $cost,
            'track_stock' => true, 'track_serials' => $serialized, 'is_active' => true,
        ]);
    }
}
