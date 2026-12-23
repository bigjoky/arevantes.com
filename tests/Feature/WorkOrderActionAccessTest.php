<?php

namespace Tests\Feature;

use App\Models\FieldServiceProfile;
use App\Models\Installation;
use App\Models\Person;
use App\Models\Product;
use App\Models\StockReservation;
use App\Models\Supplier;
use App\Models\TaxRate;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** OPS-SIMPLE-07: nobody changes, through a known address, an order they cannot open. */
class WorkOrderActionAccessTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private function order(array $installation = []): WorkOrder
    {
        $site = Installation::create(['service_type' => 'electrical', 'status' => 'scheduled', 'site_address_line_1' => 'Calle Prueba 1', ...$installation]);

        return WorkOrder::create(['installation_id' => $site->id, 'number' => 'OPS-'.str()->uuid(), 'title' => 'Original', 'kind' => 'maintenance', 'status' => 'planned']);
    }

    public function test_every_action_on_a_foreign_order_is_forbidden_and_changes_nothing(): void
    {
        Storage::fake(config('filesystems.private'));
        $order = $this->order();
        $order->update(['signature_path' => 'firma.png']);
        Storage::disk(config('filesystems.private'))->put('firma.png', 'x');
        Storage::disk(config('filesystems.private'))->put('cie.pdf', 'x');
        $task = $order->checklistItems()->create(['position' => 1, 'label' => 'Tarea', 'is_required' => true]);
        $file = $order->attachments()->create(['kind' => 'document', 'original_name' => 'cie.pdf', 'path' => 'cie.pdf', 'mime_type' => 'application/pdf', 'size' => 1]);
        $entry = $order->timeEntries()->create(['user_id' => User::factory()->create(['role' => 'technician'])->id, 'started_at' => now()->subHour(), 'ended_at' => now(), 'duration_minutes' => 60, 'hourly_cost' => 1, 'mileage_rate' => 0]);
        $product = Product::create(['type' => 'product', 'sku' => 'P', 'name' => 'P', 'unit_id' => Unit::firstOrFail()->id, 'tax_rate_id' => TaxRate::firstOrFail()->id, 'sale_price' => 1, 'cost_price' => 1, 'track_stock' => true, 'is_active' => true]);
        $warehouse = Warehouse::create(['code' => 'M', 'name' => 'M']);
        $supplier = Supplier::create(['legal_name' => 'S', 'country' => 'ES', 'payment_terms_days' => 30, 'is_active' => true]);
        $reservation = StockReservation::create(['installation_id' => $order->installation_id, 'work_order_id' => $order->id, 'warehouse_id' => $warehouse->id, 'product_id' => $product->id, 'quantity' => 1, 'consumed_quantity' => 0, 'status' => 'active']);
        $times = ['scheduled_start' => '2027-02-08T09:00', 'scheduled_end' => '2027-02-08T10:00'];
        $url = "/work-orders/{$order->id}";
        $commercial = User::factory()->create(['role' => 'commercial']);

        $actions = [
            ['GET', $url, []],
            ['PATCH', $url, ['status' => 'cancelled']],
            ['PATCH', "$url/details", ['title' => 'Cambiado', 'kind' => 'repair']],
            ['PATCH', "$url/schedule", [...$times, 'reschedule_reason' => 'x']],
            ['PATCH', '/work-orders/bulk-reschedule', ['reason' => 'x', 'items' => [['work_order_id' => $order->id, 'assigned_user_id' => null, ...$times]]]],
            ['POST', "$url/timer", []],
            ['POST', "$url/time-entries", ['user_id' => $commercial->id, 'started_at' => '2026-12-01T09:00', 'ended_at' => '2026-12-01T10:00', 'hourly_cost' => 1, 'mileage_rate' => 0]],
            ['DELETE', "/time-entries/{$entry->id}", []],
            ['PATCH', "$url/checklist/{$task->id}", ['completed' => true]],
            ['POST', "$url/attachments", ['files' => [UploadedFile::fake()->image('foto.jpg')]]],
            ['PATCH', "$url/attachments/{$file->id}/publication", ['action' => 'publish']],
            ['GET', "$url/attachments/{$file->id}", []],
            ['DELETE', "$url/attachments/{$file->id}", []],
            ['POST', "$url/signature", ['signed_by_name' => 'Nadie', 'signature' => self::PNG]],
            ['GET', "$url/signature", []],
            ['POST', "$url/materials", ['warehouse_id' => $warehouse->id, 'product_id' => $product->id, 'quantity' => 1]],
            ['POST', "$url/materials/reserve-kit", []],
            ['POST', "$url/materials/procure", ['supplier_id' => $supplier->id]],
            ['POST', "$url/materials/{$reservation->id}/consume", ['quantity' => 1]],
            ['DELETE', "$url/materials/{$reservation->id}", []],
        ];
        $this->actingAs($commercial);
        foreach ($actions as [$method, $address, $data]) {
            $this->assertSame(403, $this->call($method, $address, $data)->status(), "$method $address");
        }

        $order->refresh();
        $this->assertSame(['Original', 'planned', 'firma.png', null], [$order->title, $order->status, $order->signature_path, $order->scheduled_start]);
        $this->assertNull($task->refresh()->completed_at);
        $this->assertSame([1, 1], [$order->attachments()->count(), $order->timeEntries()->count()]);
        $this->assertSame('active', $reservation->refresh()->status);
        $this->assertDatabaseCount('purchase_documents', 0);
        Storage::disk(config('filesystems.private'))->assertExists('cie.pdf');
    }

    public function test_the_commercial_moves_the_dates_but_not_the_technician_or_the_vehicle(): void
    {
        $commercial = User::factory()->create(['role' => 'commercial']);
        $technician = User::factory()->create(['role' => 'technician']);
        FieldServiceProfile::create(['weekly_schedule' => array_fill(1, 7, [['start' => '12:00', 'end' => '20:00']]), 'user_id' => $technician->id, 'daily_capacity_minutes' => 480]);
        $order = $this->order(['commercial_user_id' => $commercial->id]);
        $order->update(['assigned_user_id' => $technician->id]);
        $url = "/work-orders/{$order->id}";
        $dates = fn (string $day) => ['scheduled_start' => "$day 09:00", 'scheduled_end' => "$day 10:00"];

        $this->actingAs($commercial)->get($url)->assertInertia(fn ($page) => $page->where('canManage', true)->where('canAssign', false)->where('canSign', false));
        $this->patch("$url/schedule", [...$dates('2027-02-08'), 'reschedule_reason' => 'Lo pide el cliente'])->assertSessionHasErrors('schedule_warnings');
        $this->patch("$url/schedule", [...$dates('2027-02-08'), 'reschedule_reason' => 'Lo pide el cliente', 'confirm_warnings' => true])->assertSessionHasNoErrors();
        $this->assertSame(['2027-02-08', $technician->id], [$order->refresh()->scheduled_start->toDateString(), $order->assigned_user_id]);

        $other = $this->order();
        foreach (['assigned_user_id' => null, 'vehicle_required' => true, 'installation_id' => $other->installation_id] as $field => $value) {
            $this->patch("$url/schedule", [...$dates('2027-02-09'), 'reschedule_reason' => 'x', 'confirm_warnings' => true, $field => $value])->assertSessionHasErrors($field);
        }
        $bulk = fn (?int $user, WorkOrder ...$orders) => ['reason' => 'x', 'confirm_warnings' => true, 'items' => array_map(fn ($item) => ['work_order_id' => $item->id, 'assigned_user_id' => $user, ...$dates('2027-02-09')], $orders)];
        $this->patch('/work-orders/bulk-reschedule', $bulk(null, $order))->assertSessionHasErrors('assigned_user_id');
        $this->patch('/work-orders/bulk-reschedule', $bulk($technician->id, $order, $other))->assertForbidden();
        $this->assertSame('2027-02-08', $order->refresh()->scheduled_start->toDateString());
        $this->patch('/work-orders/bulk-reschedule', $bulk($technician->id, $order))->assertSessionHasNoErrors();
        $this->assertSame(['2027-02-09', $technician->id], [$order->refresh()->scheduled_start->toDateString(), $order->assigned_user_id]);
    }

    public function test_only_the_assignee_or_an_administrator_collects_the_signature(): void
    {
        Storage::fake(config('filesystems.private'));
        $commercial = User::factory()->create(['role' => 'commercial']);
        $technician = User::factory()->create(['role' => 'technician']);
        $order = $this->order(['commercial_user_id' => $commercial->id]);
        $order->update(['assigned_user_id' => $technician->id]);
        $data = ['signed_by_name' => 'Ana', 'signature' => self::PNG];

        $this->actingAs($commercial)->post("/work-orders/{$order->id}/signature", $data)->assertForbidden();
        $this->assertNull($order->refresh()->signed_at);
        foreach ([$technician, User::factory()->create(['role' => 'admin'])] as $user) {
            $this->actingAs($user)->get("/work-orders/{$order->id}")->assertInertia(fn ($page) => $page->where('canSign', true));
            $this->post("/work-orders/{$order->id}/signature", $data)->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->assertNotNull($order->refresh()->signed_at);
    }

    public function test_whoever_creates_an_order_for_their_customer_can_open_it(): void
    {
        $commercial = User::factory()->create(['role' => 'commercial']);
        $colleague = User::factory()->create(['role' => 'commercial']);
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Elena']);
        $customer->forceFill(['owner_user_id' => $commercial->id])->save();
        $site = Installation::create(['person_id' => $customer->id, 'commercial_user_id' => User::factory()->create(['role' => 'commercial'])->id, 'service_type' => 'electrical', 'status' => 'survey_booked', 'site_address_line_1' => 'Calle Prueba 2']);

        $this->actingAs($commercial)->followingRedirects()->post('/work-orders', ['installation_id' => $site->id, 'kind' => 'survey', 'title' => 'Visita'])->assertOk();
        $order = WorkOrder::where('installation_id', $site->id)->firstOrFail();
        $this->get('/work-orders')->assertInertia(fn ($page) => $page->where('orders.data.0.id', $order->id));
        $this->actingAs($colleague)->get("/work-orders/{$order->id}")->assertForbidden();
    }

    public function test_the_creation_form_only_offers_installations_the_server_accepts(): void
    {
        $commercial = User::factory()->create(['role' => 'commercial']);
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Elena']);
        $customer->forceFill(['owner_user_id' => $commercial->id])->save();
        $site = fn (string $reference, array $data = []) => Installation::create(['project_reference' => $reference, 'service_type' => 'electrical', 'status' => 'survey_booked', 'site_address_line_1' => 'Calle Prueba 3', ...$data]);
        $sites = [$site('SYN-OWN', ['commercial_user_id' => $commercial->id]), $site('SYN-CUSTOMER', ['person_id' => $customer->id]), $site('SYN-FOREIGN', ['commercial_user_id' => User::factory()->create(['role' => 'commercial'])->id]), $site('SYN-NOBODY')];
        $offered = fn (string $query = '') => collect($this->get('/work-orders/create'.$query)->assertOk()->inertiaProps('installations'))->pluck('project_reference')->sort()->values()->all();

        $this->actingAs($commercial);
        $this->assertSame(['SYN-CUSTOMER', 'SYN-OWN'], $offered());
        $this->assertSame([], $offered('?q=SYN-FOREIGN'));
        $this->get('/work-orders/create?installation='.$sites[2]->id)->assertDontSee('SYN-FOREIGN')->assertInertia(fn ($page) => $page->where('selectedInstallation', null));
        foreach ($sites as $item) {
            $response = $this->post('/work-orders', ['installation_id' => $item->id, 'kind' => 'survey', 'title' => 'Visita']);
            in_array($item->project_reference, ['SYN-CUSTOMER', 'SYN-OWN'], true) ? $response->assertRedirect()->assertSessionHasNoErrors() : $response->assertForbidden();
        }
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->assertCount(4, $offered());
    }

    public function test_the_commercial_of_the_installation_the_assignee_and_an_administrator_keep_access(): void
    {
        $commercial = User::factory()->create(['role' => 'commercial']);
        $technician = User::factory()->create(['role' => 'technician']);
        $order = $this->order(['commercial_user_id' => $commercial->id]);
        $order->update(['assigned_user_id' => $technician->id]);
        foreach ([$commercial, $technician, User::factory()->create(['role' => 'admin'])] as $user) {
            $this->actingAs($user)->patch("/work-orders/{$order->id}/details", ['title' => "Por {$user->id}", 'kind' => 'maintenance'])->assertRedirect();
            $this->assertSame("Por {$user->id}", $order->refresh()->title);
        }
        $this->actingAs(User::factory()->create(['role' => 'technician']))->patch("/work-orders/{$order->id}/details", ['title' => 'No', 'kind' => 'maintenance'])->assertForbidden();
    }
}
