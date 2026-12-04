<?php

namespace Tests\Feature;

use App\Models\FieldServiceProfile;
use App\Models\HrLeaveRequest;
use App\Models\Installation;
use App\Models\Permission;
use App\Models\PermissionProfile;
use App\Models\Person;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\HumanResources\LeaveCoverageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

class LeaveCoverageAssignmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_http_leave_approval_rolls_back_if_orders_are_not_assigned_to_actor(): void
    {
        $profile = PermissionProfile::create(['name' => 'Coverage HTTP', 'slug' => 'coverage-http']);
        $profile->permissions()->sync(Permission::whereIn('key', ['manage-staff', 'manage-installations'])->pluck('id'));
        $actor = User::factory()->create(['role' => 'commercial', 'permission_profile_id' => $profile->id]);
        $person = Person::create(['category' => 'staff', 'first_name' => 'Absent']);
        $employee = User::factory()->create(['role' => 'technician', 'person_id' => $person->id]);
        $replacement = Person::create(['category' => 'staff', 'first_name' => 'Replacement']);
        $technician = User::factory()->create(['role' => 'technician', 'person_id' => $replacement->id]);
        FieldServiceProfile::create(['user_id' => $technician->id, 'weekly_schedule' => array_fill(1, 7, [['start' => '00:00', 'end' => '24:00']]), 'daily_capacity_minutes' => 1440, 'is_available' => true]);
        $installation = Installation::create(['service_type' => 'solar', 'status' => 'scheduled', 'site_address_line_1' => 'Synthetic']);
        foreach ([1, 2] as $index) {
            $orders[] = WorkOrder::create(['installation_id' => $installation->id, 'assigned_user_id' => $employee->id, 'number' => 'HTTP-COVER-'.$index, 'title' => 'Synthetic', 'kind' => 'maintenance', 'status' => 'planned', 'scheduled_start' => '2026-08-12 0'.$index.':00:00', 'scheduled_end' => '2026-08-12 0'.($index + 1).':00:00']);
        }
        $leave = HrLeaveRequest::create(['person_id' => $person->id, 'type' => 'vacation', 'start_date' => '2026-08-12', 'end_date' => '2026-08-13', 'requested_days' => 2, 'status' => 'pending']);
        $this->actingAs($actor)->put(route('human-resources.leave.update', $leave), ['status' => 'approved', 'substitute_person_id' => $replacement->id])->assertForbidden();
        $this->assertSame('pending', $leave->fresh()->status);
        foreach ($orders as $order) {
            $this->assertSame($employee->id, $order->fresh()->assigned_user_id);
            $this->assertDatabaseMissing('work_order_reschedules', ['work_order_id' => $order->id]);
        }
    }

    public function test_coverage_reassignment_checks_all_orders_before_mutating(): void
    {
        $profile = PermissionProfile::create(['name' => 'Coverage limited', 'slug' => 'coverage-limited']);
        $permission = Permission::firstOrCreate(['key' => 'manage-installations'], ['name' => 'Installations', 'category' => 'operations']);
        $profile->permissions()->sync([$permission->id]);
        $actor = User::factory()->create(['role' => 'commercial', 'permission_profile_id' => $profile->id]);
        $other = User::factory()->create(['role' => 'commercial', 'permission_profile_id' => $profile->id]);
        $admin = User::factory()->create(['role' => 'admin']);
        $person = Person::create(['category' => 'staff', 'first_name' => 'Synthetic']);
        $substitute = User::factory()->create(['role' => 'technician', 'person_id' => $person->id]);
        FieldServiceProfile::create(['user_id' => $substitute->id, 'weekly_schedule' => array_fill(1, 7, [['start' => '00:00', 'end' => '24:00']]), 'daily_capacity_minutes' => 1440, 'is_available' => true]);
        $installation = Installation::create(['service_type' => 'solar', 'status' => 'scheduled', 'site_address_line_1' => 'Synthetic']);
        foreach (['own' => $actor->id, 'foreign' => $other->id, 'none' => null] as $name => $assignee) {
            $orders[$name] = WorkOrder::create(['installation_id' => $installation->id, 'assigned_user_id' => $assignee, 'number' => 'COVER-'.$name, 'title' => 'Synthetic', 'kind' => 'maintenance', 'status' => 'planned', 'scheduled_start' => '2026-08-10 08:00:00', 'scheduled_end' => '2026-08-10 09:00:00']);
        }
        $service = app(LeaveCoverageService::class);
        $this->actingAs($actor);
        foreach ([collect([$orders['own'], $orders['foreign']]), collect([$orders['none']])] as $batch) {
            try {
                $service->reassign($batch, $person);
                $this->fail('Unassigned order was accepted.');
            } catch (HttpExceptionInterface $exception) {
                $this->assertSame(403, $exception->getStatusCode());
            }
        }
        $this->assertSame($actor->id, $orders['own']->fresh()->assigned_user_id);
        $this->assertDatabaseMissing('work_order_reschedules', ['work_order_id' => $orders['own']->id]);
        $service->reassign(collect([$orders['own']]), $person);
        $this->assertSame($substitute->id, $orders['own']->fresh()->assigned_user_id);
        $adminSubstitutePerson = Person::create(['category' => 'staff', 'first_name' => 'Second synthetic']);
        $adminSubstitute = User::factory()->create(['role' => 'technician', 'person_id' => $adminSubstitutePerson->id]);
        FieldServiceProfile::create(['user_id' => $adminSubstitute->id, 'weekly_schedule' => array_fill(1, 7, [['start' => '00:00', 'end' => '24:00']]), 'daily_capacity_minutes' => 1440, 'is_available' => true]);
        $this->actingAs($admin);
        $service->reassign(collect([$orders['none']]), $adminSubstitutePerson);
        $this->assertSame($adminSubstitute->id, $orders['none']->fresh()->assigned_user_id);
        $denied = User::factory()->create(['role' => 'commercial', 'permission_profile_id' => $profile->id]);
        $orders['foreign']->update(['assigned_user_id' => $denied->id]);
        $denied->permissionOverrides()->attach($permission, ['allowed' => false]);
        $this->actingAs($denied);
        try {
            $service->reassign(collect([$orders['foreign']]), $person);
            $this->fail('Explicit denial was ignored.');
        } catch (HttpExceptionInterface $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $this->assertSame($denied->id, $orders['foreign']->fresh()->assigned_user_id);
    }
}
