<?php

namespace Tests\Feature;

use App\Models\Installation;
use App\Models\Permission;
use App\Models\PermissionProfile;
use App\Models\TimeEntry;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AssignedSearchAndMobileTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_and_mobile_orders_require_assignment_for_every_non_admin(): void
    {
        $profile = PermissionProfile::create(['name' => 'Assigned operations', 'slug' => 'assigned-operations']);
        $permission = Permission::firstOrCreate(['key' => 'manage-operations'], ['name' => 'Operations', 'category' => 'operations']);
        $profile->permissions()->sync([$permission->id]);
        $alice = User::factory()->create(['role' => 'commercial', 'permission_profile_id' => $profile->id]);
        $bob = User::factory()->create(['role' => 'commercial', 'permission_profile_id' => $profile->id]);
        $admin = User::factory()->create(['role' => 'admin']);
        $installation = Installation::create(['service_type' => 'solar', 'status' => 'scheduled', 'site_address_line_1' => 'Synthetic']);
        foreach (['OWN' => $alice->id, 'OTHER' => $bob->id, 'NONE' => null] as $name => $assignee) {
            $orders[$name] = WorkOrder::create(['installation_id' => $installation->id, 'assigned_user_id' => $assignee, 'number' => 'AUDIT-'.$name, 'title' => 'Synthetic '.$name, 'kind' => 'maintenance', 'status' => 'planned']);
        }
        $this->actingAs($alice)->getJson('/search?q=AUDIT')->assertOk()->assertJsonCount(1, 'results')->assertJsonFragment(['title' => 'AUDIT-OWN · Synthetic OWN'])->assertJsonMissing(['title' => 'AUDIT-OTHER · Synthetic OTHER'])->assertJsonMissing(['title' => 'AUDIT-NONE · Synthetic NONE']);
        $this->actingAs($admin)->getJson('/search?q=AUDIT')->assertOk()->assertJsonFragment(['title' => 'AUDIT-OTHER · Synthetic OTHER']);
        Sanctum::actingAs($alice, ['mobile']);
        $this->getJson('/api/mobile/v1/work-orders/'.$orders['OWN']->id)->assertOk();
        $this->getJson('/api/mobile/v1/work-orders/'.$orders['OTHER']->id)->assertForbidden();
        $this->getJson('/api/mobile/v1/work-orders/'.$orders['NONE']->id)->assertForbidden();
        Sanctum::actingAs($admin, ['mobile']);
        $this->getJson('/api/mobile/v1/work-orders/'.$orders['OTHER']->id)->assertOk();
        $alice->permissionOverrides()->attach($permission, ['allowed' => false]);
        Sanctum::actingAs($alice, ['mobile']);
        $this->getJson('/api/mobile/v1/work-orders/'.$orders['OWN']->id)->assertForbidden();
    }

    public function test_mobile_timer_stops_being_visible_and_writable_after_reassignment(): void
    {
        $technician = User::factory()->create(['role' => 'technician']);
        $other = User::factory()->create(['role' => 'technician']);
        $installation = Installation::create(['service_type' => 'solar', 'status' => 'scheduled', 'site_address_line_1' => 'Synthetic']);
        $order = WorkOrder::create(['installation_id' => $installation->id, 'assigned_user_id' => $technician->id, 'number' => 'AUDIT-TIMER', 'title' => 'Synthetic', 'status' => 'planned']);
        $entry = TimeEntry::create(['work_order_id' => $order->id, 'user_id' => $technician->id, 'started_at' => now()->subHour(), 'hourly_cost' => 0, 'mileage_rate' => 0]);
        Sanctum::actingAs($technician, ['mobile']);
        $this->getJson('/api/mobile/v1/work-orders')->assertJsonPath('running_time_entry.id', $entry->id);
        $order->update(['assigned_user_id' => $other->id]);
        $this->getJson('/api/mobile/v1/work-orders')->assertJsonPath('running_time_entry', null);
        $this->withHeader('Idempotency-Key', (string) \Illuminate\Support\Str::uuid())->patchJson('/api/mobile/v1/time-entries/'.$entry->id.'/stop')->assertForbidden();
        $this->assertNull($entry->fresh()->ended_at);
    }

    public function test_mobile_arrival_requires_current_assignment_and_permission(): void
    {
        $first = User::factory()->create(['role' => 'technician']);
        $second = User::factory()->create(['role' => 'technician']);
        $admin = User::factory()->create(['role' => 'admin']);
        $installation = Installation::create(['service_type' => 'solar', 'status' => 'scheduled', 'site_address_line_1' => 'Synthetic']);
        $own = WorkOrder::create(['installation_id' => $installation->id, 'assigned_user_id' => $first->id, 'number' => 'ARRIVAL-OWN', 'title' => 'Synthetic', 'status' => 'planned']);
        $other = WorkOrder::create(['installation_id' => $installation->id, 'assigned_user_id' => $second->id, 'number' => 'ARRIVAL-OTHER', 'title' => 'Synthetic', 'status' => 'planned']);
        $none = WorkOrder::create(['installation_id' => $installation->id, 'number' => 'ARRIVAL-NONE', 'title' => 'Synthetic', 'status' => 'planned']);
        $payload = ['latitude' => 40, 'longitude' => -3, 'arrived_at' => now()->subMinute()->toIso8601String()];
        $call = fn (WorkOrder $order) => $this->withHeader('Idempotency-Key', (string) \Illuminate\Support\Str::uuid())->postJson('/api/mobile/v1/work-orders/'.$order->id.'/arrivals', $payload);
        Sanctum::actingAs($first, ['mobile']);
        $call($own)->assertCreated();
        $call($other)->assertForbidden();
        $call($none)->assertForbidden();
        $this->assertSame(0, $other->visits()->count());
        Sanctum::actingAs($admin, ['mobile']);
        $call($other)->assertCreated();
        $permission = Permission::where('key', 'manage-operations')->firstOrFail();
        $first->permissionOverrides()->attach($permission, ['allowed' => false]);
        Sanctum::actingAs($first, ['mobile']);
        $call($own)->assertForbidden();
    }
}
