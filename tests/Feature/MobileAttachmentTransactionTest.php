<?php

namespace Tests\Feature;

use App\Models\Installation;
use App\Models\Permission;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderAttachment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobileAttachmentTransactionTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrator_can_upload_and_denied_permission_still_blocks_assignee(): void
    {
        Storage::fake('local');
        $technician = User::factory()->create(['role' => 'technician']);
        $admin = User::factory()->create(['role' => 'admin']);
        $installation = Installation::create(['service_type' => 'solar', 'status' => 'scheduled', 'site_address_line_1' => 'Synthetic']);
        $order = WorkOrder::create(['installation_id' => $installation->id, 'assigned_user_id' => $technician->id, 'number' => 'ATTACH-ACCESS', 'title' => 'Synthetic', 'status' => 'planned']);
        $call = fn () => $this->withHeader('Idempotency-Key', (string) \Illuminate\Support\Str::uuid())->postJson('/api/mobile/v1/work-orders/'.$order->id.'/attachments', ['file' => UploadedFile::fake()->image('synthetic.png')]);
        Sanctum::actingAs($admin, ['mobile']);
        $call()->assertCreated();
        $permission = Permission::where('key', 'manage-operations')->firstOrFail();
        $technician->permissionOverrides()->attach($permission, ['allowed' => false]);
        Sanctum::actingAs($technician, ['mobile']);
        $call()->assertForbidden();
        $this->assertSame(1, $order->attachments()->count());
    }

    public function test_failed_insert_removes_new_attachment_file(): void
    {
        Storage::fake('local');
        $user = User::factory()->create(['role' => 'technician']);
        $installation = Installation::create(['service_type' => 'solar', 'status' => 'scheduled', 'site_address_line_1' => 'Synthetic']);
        $order = WorkOrder::create(['installation_id' => $installation->id, 'assigned_user_id' => $user->id, 'number' => 'ATTACH-ROLLBACK', 'title' => 'Synthetic', 'status' => 'planned']);
        Event::listen('eloquent.creating: '.WorkOrderAttachment::class, fn () => throw new \RuntimeException('Synthetic database failure'));
        Sanctum::actingAs($user, ['mobile']);
        $this->withoutExceptionHandling();
        try {
            $this->withHeader('Idempotency-Key', (string) \Illuminate\Support\Str::uuid())->postJson('/api/mobile/v1/work-orders/'.$order->id.'/attachments', ['file' => UploadedFile::fake()->image('synthetic.png')]);
            $this->fail('Expected synthetic failure.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Synthetic database failure', $exception->getMessage());
        }
        $this->assertSame([], Storage::disk('local')->allFiles('work-orders/'.$order->id));
        $this->assertSame(0, $order->attachments()->count());
    }
}
