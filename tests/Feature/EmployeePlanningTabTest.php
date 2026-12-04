<?php

namespace Tests\Feature;

use App\Models\FieldServiceProfile;
use App\Models\HrEmploymentProfile;
use App\Models\Person;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class EmployeePlanningTabTest extends TestCase
{
    use RefreshDatabase;

    private function employee(): Person
    {
        $person = Person::create(['category' => 'staff', 'first_name' => 'Técnica']);
        HrEmploymentProfile::create(['person_id' => $person->id, 'employment_type' => 'permanent', 'status' => 'active']);

        return $person;
    }

    public function test_planning_tab_lists_what_blocks_planning_and_offers_unlinked_users(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $person = $this->employee();
        $free = User::factory()->create(['role' => 'technician']);

        $this->get('/company/staff/'.$person->id.'?tab=planning')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('company/employee')
            ->where('tab', 'planning')
            ->where('planning.user', null)
            ->where('planning.checks.0.key', 'user')->where('planning.checks.0.ok', false)
            ->where('planning.checks.1.key', 'employment')->where('planning.checks.1.ok', true)
            ->where('planning.checks.2.key', 'schedule')->where('planning.checks.2.ok', false)
            ->where('planning.linkableUsers', fn ($users) => collect($users)->pluck('id')->contains($free->id)));
    }

    public function test_schedule_saved_from_the_profile_makes_the_employee_ready(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $person = $this->employee();
        $tech = User::factory()->create(['role' => 'technician', 'person_id' => $person->id]);

        $this->from('/company/staff/'.$person->id.'?tab=planning')
            ->put('/operations/field-service/users/'.$tech->id, [
                'weekly_schedule' => ['1' => [['start' => '08:00', 'end' => '16:00']]],
                'daily_capacity_minutes' => 480, 'max_travel_km' => 100, 'is_available' => 1,
            ])->assertRedirect('/company/staff/'.$person->id.'?tab=planning');

        $this->assertNotNull(FieldServiceProfile::where('user_id', $tech->id)->value('weekly_schedule'));
        $this->get('/company/staff/'.$person->id.'?tab=planning')->assertInertia(fn (Assert $p) => $p
            ->where('planning.user.id', $tech->id)
            ->where('planning.checks.2.ok', true)
            ->where('planning.checks.3.ok', true)
            ->where('planning.linkableUsers', []));
    }
}
