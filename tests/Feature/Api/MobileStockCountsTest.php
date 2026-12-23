<?php

namespace Tests\Feature\Api;

use App\Models\Installation;
use App\Models\Person;
use App\Models\Product;
use App\Models\ReplenishmentPolicy;
use App\Models\SerialNumber;
use App\Models\StockCount;
use App\Models\StockCountPlan;
use App\Models\StockMovement;
use App\Models\TaxRate;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\StockAvailability;
use App\Services\Inventory\StockCounts;
use App\Services\Inventory\StockLedger;
use App\Services\Inventory\StockReservations;
use App\Services\Inventory\StockWriteOffWorkflow;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobileStockCountsTest extends TestCase
{
    use RefreshDatabase;

    private User $technician;

    private User $office;

    private Warehouse $main;

    private Warehouse $van;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-14 08:00:00');
        $this->technician = User::factory()->create(['role' => 'technician']);
        $this->office = User::factory()->create(['role' => 'commercial']);
        $this->main = Warehouse::create(['code' => 'CEN', 'name' => 'Central', 'is_active' => true, 'is_usable' => true]);
        $this->van = Warehouse::create(['code' => 'V1', 'name' => 'Furgoneta 1', 'is_active' => true, 'is_usable' => true, 'kind' => 'van', 'responsible_user_id' => $this->technician->id]);
    }

    private function asMobile(?User $user = null): void
    {
        Sanctum::actingAs($user ?? $this->technician, ['mobile']);
    }

    private function send(string $path, array $data = []): TestResponse
    {
        return $this->withHeader('Idempotency-Key', (string) Str::uuid())->postJson('/api/mobile/v1/stock/counts'.$path, $data);
    }

    private function move(string $type, Product $product, float $quantity, array $data = [], ?string $serials = null): StockMovement
    {
        return app(StockLedger::class)->post(['type' => $type, 'warehouse_id' => $this->van->id, ...$data, 'lines' => [['product_id' => $product->id, 'quantity' => $quantity, 'serials' => $serials]]], $this->office->id);
    }

    private function product(int $stock = 10, ?string $serials = null, array $attributes = [], ?Warehouse $warehouse = null): Product
    {
        $product = Product::create(['type' => 'product', 'name' => 'Material '.Str::random(6), 'sku' => 'M-'.Str::random(6), 'unit_id' => Unit::firstOrFail()->id, 'tax_rate_id' => TaxRate::firstOrFail()->id, 'sale_price' => 2, 'cost_price' => 3, 'track_stock' => true, 'track_serials' => $serials !== null, 'is_active' => true, ...$attributes]);
        if ($stock) {
            $this->move('receipt', $product, $stock, ['warehouse_id' => ($warehouse ?? $this->van)->id], $serials);
        }

        return $product;
    }

    private function plan(Warehouse $warehouse, array $data = []): StockCountPlan
    {
        return StockCountPlan::create(['warehouse_id' => $warehouse->id, 'every_days' => 30, 'max_products' => 25, 'days_to_complete' => 5, 'is_active' => true, ...$data]);
    }

    private function line(Product $product, float $quantity, ?array $serials = null, ?string $at = null): array
    {
        return ['product_id' => $product->id, 'quantity' => $quantity, 'serials' => $serials, 'counted_at' => $at ?? now()->toIso8601String()];
    }

    private function onHand(Product $product): float
    {
        return app(StockAvailability::class)->available($this->van->id, $product->id);
    }

    /** Recuento enviado dos veces con la misma diferencia: queda por confirmar. */
    private function reviewed(array $lines): StockCount
    {
        $this->asMobile();
        $id = $this->send('', ['warehouse_id' => $this->van->id, 'product_ids' => array_column($lines, 'product_id')])->assertCreated()->json('data.id');
        $this->send("/{$id}/submit", ['lines' => $lines])->assertOk()->assertJsonPath('data.status', 'recount');
        $this->send("/{$id}/submit", ['lines' => $lines])->assertOk()->assertJsonPath('data.status', 'review');

        return StockCount::findOrFail($id);
    }

    public function test_daily_task_prepares_short_lists_with_what_is_due(): void
    {
        $this->assertCount(0, app(Schedule::class)->events());
        $this->product();
        $this->product();
        $delicate = $this->product(5, null, ['count_every_days' => 7]);
        $this->product(0);
        $this->product(3, null, ['is_active' => false]);
        $this->product(3, null, [], $this->main);
        $this->plan($this->van, ['max_products' => 2]);

        $this->assertCount(1, app(StockCounts::class)->prepare());
        $this->assertCount(0, app(StockCounts::class)->prepare());
        $count = StockCount::sole();
        $this->assertSame(['scheduled', 'pending', $this->technician->id, '2026-12-19', 2], [$count->origin, $count->status, $count->assigned_user_id, $count->due_on->toDateString(), $count->lines()->count()]);
        $this->assertSame(1, $this->technician->notifications()->count());

        // La lista siguiente lleva el que faltaba; después solo vuelve a tocar el delicado.
        $this->asMobile();
        $submit = fn (StockCount $count) => $this->send("/{$count->id}/submit", ['lines' => $count->lines->map(fn ($line) => $this->line($line->product, $this->onHand($line->product)))->all()])->assertOk()->assertJsonPath('data.status', 'posted');
        $submit($count);
        $this->assertCount(1, $next = app(StockCounts::class)->prepare());
        $this->assertSame(1, $next[0]->lines()->count());
        $submit($next[0]);
        $this->assertCount(0, app(StockCounts::class)->prepare());
        $this->getJson('/api/mobile/v1/stock/counts')->assertJsonPath('meta.schedule.0.next_on', '2026-12-21')->assertJsonPath('meta.schedule.0.products_due', 0)->assertJsonPath('meta.schedule.0.last_counted_on', '2026-12-14')->assertJsonPath('meta.schedule.0.every_days', 30);
        $this->travelTo('2026-12-21 06:15:00');
        $this->assertSame([$delicate->id], app(StockCounts::class)->prepare()->sole()->lines()->pluck('product_id')->all());
    }

    public function test_unassigned_warehouse_warns_the_office_and_the_task_needs_approval(): void
    {
        $this->product(5, null, [], $this->main);
        $this->plan($this->main);
        app(StockCounts::class)->prepare();
        $this->assertNull(StockCount::sole()->assigned_user_id);
        $this->assertSame(1, $this->office->notifications()->count());
        $this->assertSame(0, $this->technician->notifications()->count());
        $this->asMobile();
        $this->getJson('/api/mobile/v1/stock/counts')->assertJsonCount(0, 'data')->assertJsonPath('meta.schedule', []);
        $this->getJson('/api/mobile/v1/stock/counts/'.StockCount::sole()->id)->assertNotFound();
        $this->asMobile($this->office);
        $this->getJson('/api/mobile/v1/stock/counts')->assertJsonCount(1, 'data')->assertJsonPath('data.0.can_count', true)->assertJsonCount(1, 'meta.schedule');
    }

    public function test_count_is_blind_until_the_office_reviews_it(): void
    {
        [$right, $wrong] = [$this->product(4), $this->product(10)];
        $serial = $this->product(2, "S1\nS2");
        $this->asMobile();
        $id = $this->send('', ['warehouse_id' => $this->van->id, 'product_ids' => null])->assertCreated()->assertJsonCount(3, 'data.lines')->assertJsonPath('data.can_count', true)->assertJsonPath('data.lines.0.expected_quantity', null)->json('data.id');
        $this->travel(10)->minutes();
        $this->send("/{$id}/submit", ['lines' => [$this->line($right, 4)]])->assertUnprocessable()->assertJsonValidationErrors('lines');
        $first = $this->send("/{$id}/submit", ['lines' => [$this->line($right, 4), $this->line($wrong, 8), $this->line($serial, 2, ['S1', 'S3'])]])->assertOk()->assertJsonPath('data.status', 'recount');
        $lines = collect($first->json('data.lines'))->keyBy('product.id');
        $this->assertSame([false, true, true], [$lines[$right->id]['needs_count'], $lines[$wrong->id]['needs_count'], $lines[$serial->id]['needs_count']]);
        $blind = fn (TestResponse $response) => $this->assertTrue($response->json('data.differences_count') === null && collect($response->json('data.lines'))->every(fn ($line) => $line['expected_quantity'] === null && $line['difference'] === null && $line['missing_serials'] === [] && $line['unexpected_serials'] === []));
        $blind($first);
        // Tampoco la oficina lo ve mientras se cuenta.
        $this->asMobile($this->office);
        $blind($this->getJson("/api/mobile/v1/stock/counts/{$id}"));
        $this->asMobile();
        $second = $this->send("/{$id}/submit", ['lines' => [$this->line($wrong, 8), $this->line($serial, 2, ['S1', 'S3'])], 'notes' => 'Falta una caja'])->assertOk()->assertJsonPath('data.status', 'review');
        $blind($second);
        $this->send("/{$id}/approve")->assertForbidden();
        $this->getJson('/api/mobile/v1/stock/counts?scope=review')->assertForbidden();
        $this->assertSame(__(':name sent the stock count :number and it needs your review.', ['name' => $this->technician->name, 'number' => StockCount::sole()->number]), $this->office->notifications()->sole()->data['message']);

        $this->asMobile($this->office);
        $this->getJson('/api/mobile/v1/stock/counts?scope=review')->assertJsonCount(1, 'data')->assertJsonPath('data.0.differences_count', 2)->assertJsonPath('data.0.can_review', true);
        $seen = collect($this->getJson("/api/mobile/v1/stock/counts/{$id}")->json('data.lines'))->keyBy('product.id');
        $this->assertEquals([10, -2, ['S2'], ['S3']], [$seen[$wrong->id]['expected_quantity'], $seen[$wrong->id]['difference'], $seen[$serial->id]['missing_serials'], $seen[$serial->id]['unexpected_serials']]);
        $this->send("/{$id}/approve")->assertOk()->assertJsonPath('data.status', 'posted');
        $this->assertSame(8.0, $this->onHand($wrong));
        $this->assertSame(['missing', $this->van->id], [SerialNumber::where('serial_number', 'S2')->value('status'), SerialNumber::where('serial_number', 'S3')->value('warehouse_id')]);
        $this->assertSame(1, StockMovement::where('type', 'adjustment')->count());
        $this->send("/{$id}/approve")->assertUnprocessable();
        $this->asMobile();
        $this->getJson('/api/mobile/v1/notifications')->assertJsonPath('data.0.target', ['type' => 'stock_count', 'id' => $id]);
        $blind($this->getJson("/api/mobile/v1/stock/counts/{$id}"));
    }

    public function test_each_product_is_compared_at_the_time_it_was_counted(): void
    {
        $product = $this->product(10);
        $serial = $this->product(2, "S1\nS2");
        $this->asMobile();
        $id = $this->send('', ['warehouse_id' => $this->van->id, 'product_ids' => [$product->id, $serial->id]])->json('data.id');
        $this->travelTo('2026-12-14 09:00:00');
        $at = now()->utc()->toIso8601String();
        // Después de contar sale y entra material; se envía más tarde, sin cobertura entre medias.
        $this->travelTo('2026-12-14 10:00:00');
        $this->move('issue', $product, 3);
        $this->move('transfer', $serial, 1, ['source_warehouse_id' => $this->van->id, 'destination_warehouse_id' => $this->main->id], 'S1');
        $this->move('receipt', $serial, 1, [], 'S9');
        $this->travelTo('2026-12-14 11:00:00');
        $this->send("/{$id}/submit", ['lines' => [$this->line($product, 10, null, $at), $this->line($serial, 2, ['S2', 'S1'], $at)]])->assertOk()->assertJsonPath('data.status', 'posted');
        $this->assertSame(0, StockMovement::where('type', 'adjustment')->count());

        // Con diferencia, se aplica la diferencia y no lo contado.
        $count = $this->reviewed([$this->line($product, 5)]);
        $this->travel(1)->hours();
        $this->move('issue', $product, 1);
        $this->asMobile($this->office);
        $this->send("/{$count->id}/approve")->assertOk();
        $this->assertSame(4.0, $this->onHand($product));
        $this->send('/'.$id.'/submit', ['lines' => [$this->line($product, 1)]])->assertUnprocessable()->assertJsonValidationErrors('status');
    }

    public function test_counting_time_found_products_and_serials_are_checked(): void
    {
        [$product, $found, $serial] = [$this->product(1), $this->product(0), $this->product(1, 'S1')];
        $this->asMobile();
        $id = $this->send('', ['warehouse_id' => $this->van->id, 'product_ids' => [$product->id]])->json('data.id');
        $this->send('', ['warehouse_id' => $this->van->id, 'product_ids' => [$product->id]])->assertUnprocessable()->assertJsonValidationErrors('product_ids');
        $this->send('', ['warehouse_id' => $this->main->id])->assertForbidden();
        $submit = fn (array ...$lines) => $this->send("/{$id}/submit", ['lines' => $lines]);
        $submit($this->line($product, 1, null, now()->addMinutes(6)->toIso8601String()))->assertJsonValidationErrors('lines.0.counted_at');
        $submit($this->line($product, 1, null, now()->subDay()->toIso8601String()))->assertJsonValidationErrors('lines.0.counted_at');
        $submit($this->line($product, 1), $this->line($serial, 2, ['S1']))->assertJsonValidationErrors('lines.1.serials');
        $submit($this->line($product, 1, ['X']))->assertJsonValidationErrors('lines.0.serials');
        $submit($this->line($product, 1), $this->line($found, 2))->assertOk()->assertJsonPath('data.status', 'recount')->assertJsonPath('data.lines_count', 2);
        // Lo encontrado ya está en este recuento: no se puede ajustar también desde otro.
        $this->send('', ['warehouse_id' => $this->van->id, 'product_ids' => [$found->id]])->assertJsonValidationErrors('product_ids');
        $submit($this->line($found, 0))->assertOk()->assertJsonPath('data.status', 'posted');
        $this->asMobile(User::factory()->create(['role' => 'technician']));
        $submit($this->line($product, 1))->assertNotFound();
    }

    public function test_office_cannot_apply_a_difference_twice_or_below_reservations(): void
    {
        [$lost, $reserved] = [$this->product(10), $this->product(10)];
        $serial = $this->product(1, 'S1');
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Ana', 'country' => 'Spain']);
        $installation = Installation::create(['person_id' => $customer->id, 'service_type' => 'solar', 'site_name' => 'Casa', 'site_address_line_1' => 'Calle Sol']);
        $reservation = app(StockReservations::class)->reserve(['installation_id' => $installation->id, 'work_order_id' => null, 'warehouse_id' => $this->van->id, 'product_id' => $reserved->id, 'quantity' => 9]);
        $quarantine = Warehouse::create(['code' => 'CUA', 'name' => 'Cuarentena', 'is_active' => true, 'is_usable' => false]);
        $count = $this->reviewed([$this->line($lost, 9), $this->line($reserved, 8), $this->line($serial, 0, [])]);
        $this->travel(1)->hours();
        app(StockWriteOffWorkflow::class)->report(['product_id' => $lost->id, 'origin_warehouse_id' => $this->van->id, 'quarantine_warehouse_id' => $quarantine->id, 'quantity' => 1, 'reason' => 'breakage', 'responsible_party' => 'internal', 'description' => 'Rota', 'occurred_on' => today()->toDateString()], $this->office);
        $this->move('issue', $serial, 1, [], 'S1');

        $this->asMobile($this->office);
        $errors = $this->send("/{$count->id}/approve")->assertUnprocessable()->json('errors.lines');
        $this->assertCount(3, $errors);
        $this->assertStringContainsString('S1', $errors[2]);
        $this->assertSame([9.0, 'review'], [$this->onHand($lost), $count->fresh()->status]);

        $this->send("/{$count->id}/recount", ['product_ids' => [$lost->id, $serial->id], 'notes' => 'Repite estos dos'])->assertOk()->assertJsonPath('data.status', 'recount');
        $this->asMobile();
        $this->getJson("/api/mobile/v1/stock/counts/{$count->id}")->assertJsonPath('data.review_notes', 'Repite estos dos')->assertJsonPath('data.can_count', true);
        $this->send("/{$count->id}/submit", ['lines' => [$this->line($lost, 9), $this->line($serial, 0, [])]])->assertOk()->assertJsonPath('data.status', 'review');
        $reservation->update(['status' => 'released']);
        $this->asMobile($this->office);
        $this->send("/{$count->id}/approve")->assertOk();
        $this->assertSame([9.0, 8.0], [$this->onHand($lost), $this->onHand($reserved)]);
    }

    public function test_today_shows_counts_to_do_by_urgency(): void
    {
        $this->product();
        $this->plan($this->van);
        app(StockCounts::class)->prepare();
        $this->asMobile();
        $severity = function (): array {
            $alert = collect($this->getJson('/api/mobile/v1/today')->assertOk()->json('data.alerts'))->firstWhere('kind', 'stock_count_due');

            return [$alert['severity'], $alert['target']];
        };
        $target = ['type' => 'stock_count', 'id' => StockCount::sole()->id];
        $this->assertSame(['info', $target], $severity());
        $this->travelTo('2026-12-19 08:00:00');
        $this->assertSame(['warning', $target], $severity());
        $this->travelTo('2026-12-20 08:00:00');
        $this->assertSame(['critical', $target], $severity());
    }

    public function test_office_sets_schedules_and_reviews_on_the_web(): void
    {
        $product = $this->product(10);
        $this->actingAs($this->office);
        $plan = ['every_days' => 30, 'assigned_user_id' => null, 'max_products' => 25, 'days_to_complete' => 5, 'is_active' => true];
        $this->put("/inventory/counts/plans/{$this->van->id}", [...$plan, 'every_days' => 0])->assertSessionHasErrors('every_days');
        $this->put("/inventory/counts/plans/{$this->van->id}", $plan)->assertSessionHasNoErrors();
        $this->patch('/inventory/counts/products', ['product_id' => $product->id, 'count_every_days' => 7])->assertSessionHasNoErrors();
        $this->assertSame(7, $product->fresh()->count_every_days);
        $this->get('/inventory/counts?tab=schedule')->assertOk()->assertInertia(fn (Assert $page) => $page->component('inventory/counts/index')->where('schedule.automatic', false)->where("schedule.plans.{$this->van->id}.status.products_due", 1));
        $this->post('/inventory/counts/prepare')->assertSessionHasNoErrors();
        $scheduled = StockCount::sole();
        $this->get('/inventory/counts')->assertOk()->assertInertia(fn (Assert $page) => $page->where('tab', 'open')->has('counts.data', 1)->where('counts.data.0.discrepancy_lines_count', null));
        $this->get("/inventory/counts/{$scheduled->id}")->assertOk()->assertInertia(fn (Assert $page) => $page->component('inventory/counts/review')->where('costs', null)->where('count.lines.0.expected_quantity', null));
        $this->travelTo('2026-12-20 08:00:00');
        $this->get('/inventory/counts?tab=open&overdue=1')->assertInertia(fn (Assert $page) => $page->has('counts.data', 1));
        $this->delete("/inventory/counts/{$scheduled->id}")->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $scheduled->fresh()->status);

        $count = $this->reviewed([$this->line($product, 8)]);
        $this->actingAs($this->office);
        $this->get("/inventory/counts/{$count->id}")->assertInertia(fn (Assert $page) => $page->has('costs')->where('count.lines.0.expected_quantity', 10)->where('count.can_review', true));
        $this->post("/inventory/counts/{$count->id}/recount", ['product_ids' => [$product->id], 'notes' => 'Otra vez'])->assertSessionHasNoErrors();
        $this->asMobile();
        $this->send("/{$count->id}/submit", ['lines' => [$this->line($product, 8)]])->assertJsonPath('data.status', 'review');
        $this->actingAs($this->office)->post("/inventory/counts/{$count->id}/approve")->assertSessionHasNoErrors();
        $this->assertSame(8.0, $this->onHand($product));
        $this->get('/inventory/counts?tab=history')->assertInertia(fn (Assert $page) => $page->has('counts.data', 2));
    }

    public function test_supply_home_shows_what_waits_today_with_its_lists(): void
    {
        $product = $this->product(2);
        $never = $this->product(0);
        foreach ([$product, $never] as $item) {
            ReplenishmentPolicy::create(['warehouse_id' => $this->van->id, 'product_id' => $item->id, 'reorder_point' => 5, 'target_stock' => 10, 'is_active' => true]);
        }
        $this->reviewed([$this->line($product, 1)]);
        $this->actingAs($this->office);
        $response = $this->get('/supply')->assertOk();
        $today = collect($response->viewData('page')['props']['today'])->pluck('value', 'key');
        $this->assertSame([2, 1, 0], [$today['low_stock'], $today['counts_review'], $today['counts_overdue']]);
        $this->get('/inventory?view=stock&low=1')->assertOk()->assertInertia(fn (Assert $page) => $page->has('positions.data', 2));
        $this->get('/purchase-receipts?to=2026-12-13')->assertOk()->assertInertia(fn (Assert $page) => $page->where('dates.to', '2026-12-13'));
        $this->actingAs($this->technician)->get('/supply')->assertOk()->assertInertia(fn (Assert $page) => $page->where('today.0.key', 'receipts_today')->has('today', 2));
    }
}
