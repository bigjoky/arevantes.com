<?php

namespace Tests\Feature;

use App\Models\Installation;
use App\Models\Permission;
use App\Models\PermissionProfile;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IndividualScheduleAssignmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_schedule_requires_permission_and_assignment(): void
    {
        $profile = PermissionProfile::create(['name' => 'Schedule assigned', 'slug' => 'schedule-assigned']);
        $permission = Permission::firstOrCreate(['key' => 'manage-installations'], ['name' => 'Installations', 'category' => 'operations']);
        $profile->permissions()->sync([$permission->id]);
        $alice = User::factory()->create(['role' => 'commercial', 'permission_profile_id' => $profile->id]);
        $bob = User::factory()->create(['role' => 'commercial', 'permission_profile_id' => $profile->id]);
        $admin = User::factory()->create(['role' => 'admin']);
        $installation = Installation::create(['service_type' => 'solar', 'status' => 'scheduled', 'site_address_line_1' => 'Synthetic']);
        foreach (['own' => $alice->id, 'other' => $bob->id, 'none' => null] as $name => $assignee) {
            $orders[$name] = WorkOrder::create(['installation_id' => $installation->id, 'assigned_user_id' => $assignee, 'number' => 'SCHEDULE-'.$name, 'title' => 'Synthetic', 'kind' => 'maintenance', 'status' => 'planned']);
        }
        $data = ['reschedule_reason' => 'Synthetic', 'assigned_user_id' => null, 'scheduled_start' => '2026-08-12 08:00:00', 'scheduled_end' => '2026-08-12 10:00:00'];
        $this->actingAs($alice)->patch('/work-orders/'.$orders['other']->id.'/schedule', $data)->assertForbidden();
        $this->patch('/work-orders/'.$orders['none']->id.'/schedule', $data)->assertForbidden();
        $this->patch('/work-orders/'.$orders['own']->id.'/schedule', $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('2026-08-12', $orders['own']->fresh()->scheduled_start->toDateString());
        $this->actingAs($admin)->patch('/work-orders/'.$orders['other']->id.'/schedule', $data)->assertRedirect()->assertSessionHasNoErrors();
        $orders['own']->update(['assigned_user_id' => $alice->id]);
        $alice->permissionOverrides()->attach($permission, ['allowed' => false]);
        $this->actingAs($alice)->patch('/work-orders/'.$orders['own']->id.'/schedule', $data)->assertForbidden();
    }
}
