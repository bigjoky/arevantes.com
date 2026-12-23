<?php

namespace Tests\Feature;

use App\Models\Installation;
use App\Models\Permission;
use App\Models\PermissionProfile;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BulkAssignmentAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_bulk_requires_permission_and_assignment_for_every_locked_order(): void
    {
        $profile = PermissionProfile::create(['name' => 'Bulk assigned', 'slug' => 'bulk-assigned']);
        $permission = Permission::firstOrCreate(['key' => 'manage-installations'], ['name' => 'Installations', 'category' => 'operations']);
        $profile->permissions()->sync([$permission->id]);
        $alice = User::factory()->create(['role' => 'commercial', 'permission_profile_id' => $profile->id]);
        $bob = User::factory()->create(['role' => 'commercial', 'permission_profile_id' => $profile->id]);
        $admin = User::factory()->create(['role' => 'admin']);
        $installation = Installation::create(['service_type' => 'solar', 'status' => 'scheduled', 'site_address_line_1' => 'Synthetic']);
        foreach (['own' => $alice->id, 'other' => $bob->id, 'none' => null] as $name => $assignee) {
            $orders[$name] = WorkOrder::create(['installation_id' => $installation->id, 'assigned_user_id' => $assignee, 'number' => 'BULK-'.$name, 'title' => 'Synthetic', 'kind' => 'maintenance', 'status' => 'planned']);
        }
        $item = fn (WorkOrder $order) => ['work_order_id' => $order->id, 'assigned_user_id' => null, 'scheduled_start' => '2026-08-12 08:00:00', 'scheduled_end' => '2026-08-12 10:00:00'];
        $payload = fn (array $items) => ['reason' => 'Synthetic', 'items' => $items];
        $this->actingAs($alice)->patch('/work-orders/bulk-reschedule', $payload([$item($orders['own']), $item($orders['other'])]))->assertForbidden();
        $this->assertNull($orders['own']->fresh()->scheduled_start);
        $this->patch('/work-orders/bulk-reschedule', $payload([$item($orders['none'])]))->assertForbidden();
        $this->patch('/work-orders/bulk-reschedule', $payload([$item($orders['own'])]))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('2026-08-12', $orders['own']->fresh()->scheduled_start->toDateString());
        $this->actingAs($admin)->patch('/work-orders/bulk-reschedule', $payload([$item($orders['other'])]))->assertRedirect()->assertSessionHasNoErrors();
        $alice->permissionOverrides()->attach($permission, ['allowed' => false]);
        $this->actingAs($alice)->patch('/work-orders/bulk-reschedule', $payload([$item($orders['own'])]))->assertForbidden();
    }
}
