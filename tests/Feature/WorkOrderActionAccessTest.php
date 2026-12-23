<?php

namespace Tests\Feature;

use App\Models\Installation;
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
