<?php

namespace Tests\Feature;

use App\Models\CrmActivity;
use App\Models\Installation;
use App\Models\Opportunity;
use App\Models\Permission;
use App\Models\Person;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OperationsActivityAssignmentBoundaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_own_calendar_is_open_but_other_calendars_and_availability_are_not(): void
    {
        $first = User::factory()->create(['role' => 'technician']);
        $second = User::factory()->create(['role' => 'technician']);
        $admin = User::factory()->create(['role' => 'admin']);
        $first->permissionOverrides()->attach(Permission::where('key', 'manage-installations')->firstOrFail(), ['allowed' => true]);
        $installation = Installation::create(['project_reference' => 'SYN-AVAIL', 'service_type' => 'solar', 'status' => 'active', 'site_address_line_1' => 'Synthetic street']);
        $orders = collect([$first->id, $second->id, null])->map(fn ($id, $n) => WorkOrder::create(['installation_id' => $installation->id, 'assigned_user_id' => $id, 'number' => 'SYN-AVAIL-'.$n, 'title' => 'Synthetic', 'kind' => 'installation', 'status' => 'planned']));
        $dates = ['scheduled_start' => '2026-11-26 09:00', 'scheduled_end' => '2026-11-26 10:00'];

        $this->actingAs($first)->get('/operations/calendar/'.$first->id)->assertRedirect(route('operations.calendar', ['owner' => $first->id]));
        $this->get('/operations/calendar/'.$second->id)->assertForbidden();
        $this->get('/operations/calendar/99999999')->assertNotFound();
        foreach ([$orders[0]->id, $orders[1]->id, $orders[2]->id, 99999999] as $id) {
            $this->get('/operations/planning/'.$id.'/availability?'.http_build_query($dates))->assertForbidden();
        }
        $this->actingAs($admin)->get(route('operations.calendar.person', $first))->assertRedirect(route('operations.calendar', ['owner' => $first->id]));
        $this->get(route('operations.planning.availability', [$orders[0], ...$dates]))->assertOk();
        $admin->permissionOverrides()->attach(Permission::where('key', 'manage-operations')->firstOrFail(), ['allowed' => false]);
        $admin->permissionOverrides()->attach(Permission::where('key', 'manage-installations')->firstOrFail(), ['allowed' => false]);
        $this->actingAs($admin->fresh())->get(route('operations.calendar.person', $first))->assertForbidden();
        $this->get(route('operations.planning.availability', [$orders[0], ...$dates]))->assertForbidden();
    }

    public function test_planning_panel_shows_each_non_administrator_only_their_own_work(): void
    {
        $commercial = User::factory()->create(['role' => 'commercial']);
        $technician = User::factory()->create(['role' => 'technician']);
        $admin = User::factory()->create(['role' => 'admin']);
        foreach (['COMMERCIAL' => $commercial->id, 'TECHNICIAN' => $technician->id, 'NOBODY' => null] as $name => $assignee) {
            CrmActivity::create(['assigned_user_id' => $assignee, 'title' => 'SYN-ACTIVITY-'.$name, 'type' => 'task', 'status' => 'pending']);
        }

        foreach (['COMMERCIAL' => $commercial, 'TECHNICIAN' => $technician] as $own => $user) {
            foreach (['operations.tasks', 'operations.calendar', 'operations.index'] as $route) {
                $response = $this->actingAs($user)->get(route($route))->assertOk();
                foreach (['COMMERCIAL', 'TECHNICIAN', 'NOBODY'] as $other) {
                    if ($other !== $own) {
                        $response->assertDontSee('SYN-ACTIVITY-'.$other);
                    }
                }
            }
            $this->get(route('operations.tasks'))->assertSee('SYN-ACTIVITY-'.$own);
        }

        $this->actingAs($admin)->get(route('operations.tasks'))->assertOk()->assertSee('SYN-ACTIVITY-NOBODY');
        $admin->permissionOverrides()->attach(Permission::where('key', 'manage-operations')->firstOrFail(), ['allowed' => false]);
        $this->actingAs($admin->fresh())->get(route('operations.tasks'))->assertForbidden();
    }

    public function test_operations_dashboard_planning_and_agenda_only_show_own_work_orders(): void
    {
        $commercial = User::factory()->create(['role' => 'commercial']);
        $technician = User::factory()->create(['role' => 'technician']);
        $admin = User::factory()->create(['role' => 'admin']);
        $commercial->permissionOverrides()->attach(Permission::where('key', 'manage-installations')->firstOrFail(), ['allowed' => true]);
        $installation = Installation::create(['project_reference' => 'SYN-PANEL', 'service_type' => 'solar', 'status' => 'active', 'site_address_line_1' => 'Synthetic street']);
        foreach (['TECHNICIAN' => $technician->id, 'NOBODY' => null] as $name => $assignee) {
            WorkOrder::create(['installation_id' => $installation->id, 'assigned_user_id' => $assignee, 'number' => 'SYN-WO-'.$name, 'title' => 'Synthetic', 'kind' => 'installation', 'status' => 'planned', 'scheduled_start' => now(), 'scheduled_end' => now()->addHour()]);
        }

        foreach (['operations.index', 'operations.calendar'] as $route) {
            $this->actingAs($commercial)->get(route($route))->assertOk()->assertDontSee('SYN-WO-TECHNICIAN')->assertDontSee('SYN-WO-NOBODY');
            $this->actingAs($technician)->get(route($route))->assertOk()->assertDontSee('SYN-WO-NOBODY');
            $this->actingAs($admin)->get(route($route))->assertOk();
        }
        $admin->permissionOverrides()->attach(Permission::where('key', 'manage-operations')->firstOrFail(), ['allowed' => false]);
        foreach (['operations.index', 'operations.calendar'] as $route) {
            $this->actingAs($admin->fresh())->get(route($route))->assertForbidden();
        }
    }

    public function test_foreign_and_unassigned_activities_and_unverified_opportunity_links_are_denied(): void
    {
        $first = User::factory()->create(['role' => 'commercial']);
        $second = User::factory()->create(['role' => 'commercial']);
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Synthetic']);
        $opportunity = Opportunity::create(['person_id' => $customer->id, 'owner_user_id' => $second->id, 'code' => 'OPS-FOREIGN', 'title' => 'Synthetic', 'stage' => 'qualified', 'probability' => 30, 'estimated_value' => 100]);
        $linked = CrmActivity::create(['opportunity_id' => $opportunity->id, 'assigned_user_id' => $first->id, 'type' => 'task', 'title' => 'Linked', 'priority' => 'normal', 'status' => 'pending']);
        $foreign = CrmActivity::create(['assigned_user_id' => $second->id, 'type' => 'task', 'title' => 'Foreign', 'priority' => 'normal', 'status' => 'pending']);
        $unassigned = CrmActivity::create(['assigned_user_id' => null, 'type' => 'task', 'title' => 'Unassigned', 'priority' => 'normal', 'status' => 'pending']);
        $this->actingAs($first)->post(route('activities.store'), ['opportunity_id' => $opportunity->id, 'assigned_user_id' => $first->id, 'type' => 'task', 'title' => 'Forbidden', 'priority' => 'normal'])->assertForbidden();
        $this->post(route('activities.store'), ['opportunity_id' => 99999999])->assertForbidden();
        foreach ([$linked, $foreign, $unassigned] as $activity) {
            $this->patch(route('activities.update', $activity), ['title' => 'Changed'])->assertForbidden();
            $this->delete(route('activities.destroy', $activity))->assertForbidden();
            $this->assertDatabaseHas('crm_activities', ['id' => $activity->id, 'title' => $activity->title, 'deleted_at' => null]);
        }
        $this->assertDatabaseMissing('crm_activities', ['title' => 'Forbidden']);
        $this->assertDatabaseHas('opportunities', ['id' => $opportunity->id, 'stage' => 'qualified']);
    }

    public function test_assigned_standalone_activity_remains_writable_and_admin_can_create_linked_activity(): void
    {
        $user = User::factory()->create(['role' => 'commercial']);
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($user)->post(route('activities.store'), ['assigned_user_id' => $user->id, 'type' => 'task', 'title' => 'Own standalone', 'priority' => 'normal'])->assertRedirect();
        $activity = CrmActivity::where('title', 'Own standalone')->firstOrFail();
        $this->patch(route('activities.update', $activity), ['title' => 'Own updated'])->assertRedirect();
        $this->assertDatabaseHas('crm_activities', ['id' => $activity->id, 'title' => 'Own updated']);
        $this->delete(route('activities.destroy', $activity))->assertRedirect();
        $this->assertSoftDeleted('crm_activities', ['id' => $activity->id]);

        $customer = Person::create(['category' => 'customer', 'first_name' => 'Synthetic']);
        $opportunity = Opportunity::create(['person_id' => $customer->id, 'owner_user_id' => $user->id, 'code' => 'OPS-ADMIN', 'title' => 'Synthetic', 'stage' => 'qualified', 'probability' => 30, 'estimated_value' => 100]);
        $this->actingAs($admin)->post(route('activities.store'), ['opportunity_id' => $opportunity->id, 'assigned_user_id' => $user->id, 'type' => 'task', 'title' => 'Admin linked', 'priority' => 'normal'])->assertRedirect();
        $this->assertDatabaseHas('crm_activities', ['opportunity_id' => $opportunity->id, 'title' => 'Admin linked']);
    }

    public function test_individual_action_denial_is_preserved_for_assigned_activity(): void
    {
        $user = User::factory()->create(['role' => 'commercial']);
        $activity = CrmActivity::create(['assigned_user_id' => $user->id, 'type' => 'task', 'title' => 'Own', 'priority' => 'normal', 'status' => 'pending']);
        $user->permissionOverrides()->attach(Permission::where('key', 'manage-operations')->firstOrFail(), ['allowed' => false]);
        $this->actingAs($user)->patch(route('activities.update', $activity), ['title' => 'Changed'])->assertForbidden();
        $this->assertDatabaseHas('crm_activities', ['id' => $activity->id, 'title' => 'Own']);
    }
}
