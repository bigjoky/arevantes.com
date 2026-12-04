<?php

namespace Tests\Feature;

use App\Models\Installation;
use App\Models\Permission;
use App\Models\PermissionProfile;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkOrderCreateAssignmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_creation_requires_permission_and_assigned_installation(): void
    {
        $profile = PermissionProfile::create(['name' => 'Order creation', 'slug' => 'order-creation']);
        $permission = Permission::firstOrCreate(['key' => 'manage-installations'], ['name' => 'Installations', 'category' => 'operations']);
        $profile->permissions()->sync([$permission->id]);
        $alice = User::factory()->create(['role' => 'commercial', 'permission_profile_id' => $profile->id]);
        $bob = User::factory()->create(['role' => 'commercial', 'permission_profile_id' => $profile->id]);
        $admin = User::factory()->create(['role' => 'admin']);
        foreach (['own' => $alice->id, 'other' => $bob->id, 'none' => null] as $name => $assignee) {
            $sites[$name] = Installation::create(['commercial_user_id' => $assignee, 'service_type' => 'solar', 'status' => 'survey_booked', 'site_address_line_1' => 'Synthetic']);
        }
        $payload = fn (Installation $site) => ['installation_id' => $site->id, 'kind' => 'survey', 'title' => 'Synthetic'];
        $this->actingAs($alice)->post(route('work-orders.store'), $payload($sites['other']))->assertForbidden();
        $this->post(route('work-orders.store'), $payload($sites['none']))->assertForbidden();
        $this->assertSame(0, WorkOrder::count());
        $this->post(route('work-orders.store'), $payload($sites['own']))->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('work-orders.store'), $payload($sites['other']))->assertRedirect()->assertSessionHasNoErrors();
        $alice->permissionOverrides()->attach($permission, ['allowed' => false]);
        $this->actingAs($alice)->post(route('work-orders.store'), $payload($sites['own']))->assertForbidden();
    }
}
