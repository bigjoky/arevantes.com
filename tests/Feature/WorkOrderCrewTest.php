<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\FieldServiceProfile;
use App\Models\HrLeaveRequest;
use App\Models\Installation;
use App\Models\Person;
use App\Models\TimeEntry;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\HumanResources\LeaveCoverageService;
use App\Services\Operations\IndividualCalendar;
use App\Services\Work\TechnicianSchedule;
use App\Services\Work\WorkOrderCrew;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WorkOrderCrewTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $lead;

    private User $mate;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin']);
        [$this->lead, $this->mate] = [$this->worker('Ana'), $this->worker('Luis')];
    }

    private function worker(string $name): User
    {
        $user = User::factory()->create(['role' => 'technician', 'name' => $name]);
        FieldServiceProfile::create(['user_id' => $user->id, 'skills' => [], 'daily_capacity_minutes' => 480, 'max_travel_km' => 100, 'is_available' => true,
            'weekly_schedule' => array_fill_keys(['1', '2', '3', '4', '5'], [['start' => '08:00', 'end' => '16:00']])]);

        return $user;
    }

    private function order(array $data = []): WorkOrder
    {
        static $next = 0;
        $site = Installation::create(['service_type' => 'solar', 'status' => 'survey_booked', 'site_address_line_1' => 'Calle Prueba 1']);

        return WorkOrder::create(['installation_id' => $site->id, 'assigned_user_id' => $this->lead->id, 'number' => 'WO-CREW-'.++$next, 'title' => 'Montaje', 'kind' => 'maintenance', 'status' => 'planned',
            'scheduled_start' => '2027-01-12 08:00', 'scheduled_end' => '2027-01-12 14:00', ...$data]);
    }

    private function crew(WorkOrder $order, array $crew, array $extra = [])
    {
        return $this->actingAs($this->admin)->put("/work-orders/{$order->id}/crew", ['crew' => $crew, ...$extra]);
    }

    public function test_the_team_and_what_each_person_does_are_recorded(): void
    {
        $order = $this->order();
        $this->crew($order, [
            ['user_id' => $this->lead->id, 'roles' => ['electrician', 'inverter']],
            ['user_id' => $this->mate->id, 'roles' => ['structure', 'panels']],
        ])->assertSessionHasNoErrors();

        $this->assertSame([$this->lead->id, $this->mate->id], $order->fresh()->people());
        $this->actingAs($this->admin)->get("/work-orders/{$order->id}")->assertInertia(fn (Assert $page) => $page
            ->where('order.crew.1.user.name', 'Luis')->where('order.crew.1.roles', ['structure', 'panels'])->has('crewRoles', 7)->etc());
        $this->assertSame([['name' => 'Ana', 'roles' => ['Electricista', 'Inversor y baterías']], ['name' => 'Luis', 'roles' => ['Montaje de estructura', 'Montaje de placas']]],
            AuditLog::where('event', 'crew_changed')->sole()->new_values['people']);

        $this->crew($order, [['user_id' => $this->mate->id, 'roles' => ['invented']]])->assertSessionHasErrors('crew.0.roles.0');
        $this->crew($order, [])->assertSessionHasNoErrors();
        $this->assertSame([$this->lead->id], $order->fresh()->people());
    }

    public function test_only_administration_decides_the_team(): void
    {
        $commercial = User::factory()->create(['role' => 'commercial']);
        $order = $this->order(['created_by' => $commercial->id]);
        $crew = ['crew' => [['user_id' => $this->mate->id]]];
        $this->actingAs($commercial)->put("/work-orders/{$order->id}/crew", $crew)->assertForbidden();
        $this->actingAs($this->lead)->put("/work-orders/{$order->id}/crew", $crew)->assertForbidden();
        $this->assertSame([$this->lead->id], $order->fresh()->people());
    }

    public function test_a_new_order_is_created_with_its_team_or_not_at_all(): void
    {
        $busy = $this->order(['assigned_user_id' => $this->mate->id]);
        $site = Installation::create(['service_type' => 'solar', 'status' => 'survey_booked', 'site_address_line_1' => 'Calle Prueba 2']);
        $create = fn (string $day) => $this->actingAs($this->admin)->post('/work-orders', ['installation_id' => $site->id, 'kind' => 'maintenance', 'title' => 'Montaje', 'assigned_user_id' => $this->lead->id, 'required_skills' => [],
            'scheduled_start' => "$day 08:00", 'scheduled_end' => "$day 14:00", 'crew' => [['user_id' => $this->mate->id, 'roles' => ['assistant']]]]);

        $create('2027-01-12')->assertSessionHasErrors('scheduled_start');
        $this->assertStringContainsString('Luis: ', session('errors')->first('scheduled_start'));
        $this->assertSame(1, WorkOrder::count());
        $create('2027-01-13')->assertSessionHasNoErrors();
        $this->assertSame([$this->lead->id, $this->mate->id], WorkOrder::whereKeyNot($busy->id)->sole()->people());
    }

    public function test_work_in_a_team_occupies_each_of_its_people(): void
    {
        $order = $this->order();
        $this->crew($order, [['user_id' => $this->mate->id]])->assertSessionHasNoErrors();

        $schedule = app(TechnicianSchedule::class);
        $this->assertSame('unavailable', $schedule->availability($this->mate->id, '2027-01-12 10:00', '2027-01-12 12:00')['status']);
        $day = CarbonImmutable::parse('2027-01-12');
        $this->assertSame(360, app(IndividualCalendar::class)->days($this->admin, $this->mate, $day->startOfDay(), $day->endOfDay())[0]['occupied_minutes']);
        $this->actingAs($this->admin)->get("/operations/calendar?week=2027-01-12&owner={$this->mate->id}")
            ->assertInertia(fn (Assert $page) => $page->has('orders', 1)->where('orders.0.id', $order->id)->etc());

        // Two jobs at once for the same companion are told in both.
        $other = $this->order(['assigned_user_id' => null]);
        $this->crew($other, [['user_id' => $this->mate->id]])->assertSessionHasErrors('scheduled_start');
        $other->crew()->create(['user_id' => $this->mate->id]);
        $this->assertEqualsCanonicalizing([$order->id, $other->id], array_keys($schedule->conflictIds(WorkOrder::all())));
    }

    public function test_moving_an_order_checks_the_whole_team_and_tells_every_warning(): void
    {
        $order = $this->order();
        $this->crew($order, [['user_id' => $this->mate->id]]);
        $move = fn (string $day, string $from, string $to, array $extra = []) => $this->actingAs($this->admin)->patch("/work-orders/{$order->id}/schedule", ['assigned_user_id' => $this->lead->id, 'scheduled_start' => "$day $from", 'scheduled_end' => "$day $to", 'reschedule_reason' => 'Lluvia', ...$extra]);

        $this->order(['assigned_user_id' => $this->mate->id, 'scheduled_start' => '2027-01-14 08:00', 'scheduled_end' => '2027-01-14 10:00']);
        $check = fn (string $day) => $this->actingAs($this->admin)->getJson("/operations/planning/{$order->id}/availability?scheduled_start=$day+08:00&scheduled_end=$day+14:00")->assertOk()->collect('companions')->firstWhere('name', 'Luis')['status'];
        $this->assertSame('unavailable', $check('2027-01-14'));
        $this->assertSame('available', $check('2027-01-13'));
        $move('2027-01-14', '08:00', '14:00')->assertSessionHasErrors('scheduled_start');

        $move('2027-01-15', '10:00', '18:00')->assertSessionHasErrors('schedule_warnings');
        $this->assertStringContainsString('Luis: ', session('errors')->first('schedule_warnings'));
        $move('2027-01-15', '10:00', '18:00', ['confirm_warnings' => true])->assertSessionHasNoErrors();
        $this->assertSame('2027-01-15', $order->fresh()->scheduled_start->toDateString());
    }

    public function test_companions_work_on_the_order_but_only_the_person_in_charge_closes_it(): void
    {
        $order = $this->order(['assigned_user_id' => $this->lead->id]);
        $task = $order->checklistItems()->create(['label' => 'Revisar', 'position' => 1, 'is_required' => true]);
        $this->actingAs($this->mate)->get("/work-orders/{$order->id}")->assertForbidden();
        $this->crew($order, [['user_id' => $this->mate->id]]);

        $this->actingAs($this->mate)->get("/work-orders/{$order->id}")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('canLead', false)->where('transitions', [])->where('canStart', true)->where('canSign', false)->etc());
        $this->patch("/work-orders/{$order->id}/checklist/{$task->id}", ['completed' => true])->assertRedirect();
        $this->assertNotNull($task->fresh()->completed_at);
        $this->patch("/work-orders/{$order->id}", ['status' => 'cancelled'])->assertForbidden();
        $this->patch("/work-orders/{$order->id}/details", ['title' => 'Otro', 'kind' => 'maintenance'])->assertForbidden();
        $this->post("/work-orders/{$order->id}/signature", ['signed_by_name' => 'Cliente', 'signature' => 'data:image/png;base64,'.base64_encode("\x89PNG\r\n\x1a\nx")])->assertForbidden();
        $this->post("/work-orders/{$order->id}/timer")->assertRedirect();
        $this->assertSame('in_progress', $order->fresh()->status);

        // Nobody with a running timer is taken out of the team.
        $this->crew($order, [])->assertSessionHasErrors('crew');
        TimeEntry::query()->update(['ended_at' => now(), 'duration_minutes' => 1]);
        $this->crew($order, [])->assertSessionHasNoErrors();
        $this->actingAs($this->mate)->get("/work-orders/{$order->id}")->assertForbidden();
    }

    public function test_the_mobile_app_gives_the_order_to_the_whole_team(): void
    {
        $order = $this->order();
        Sanctum::actingAs($this->mate, ['*']);
        $this->getJson('/api/mobile/v1/work-orders')->assertOk()->assertJsonCount(0, 'data');
        app(WorkOrderCrew::class)->save($order, [['user_id' => $this->mate->id, 'roles' => ['panels']]], null, $this->admin->id);

        $this->getJson('/api/mobile/v1/work-orders')->assertOk()->assertJsonPath('data.0.id', $order->id)
            ->assertJsonPath('data.0.can_lead', false)->assertJsonPath('data.0.allowed_transitions', [])->assertJsonPath('data.0.crew.0.roles', ['panels']);
        $this->patchJson("/api/mobile/v1/work-orders/{$order->id}/status", ['status' => 'in_progress'], ['Idempotency-Key' => (string) str()->uuid()])->assertForbidden();
        Sanctum::actingAs($this->lead, ['*']);
        $this->getJson("/api/mobile/v1/work-orders/{$order->id}")->assertOk()->assertJsonPath('data.can_lead', true);
    }

    public function test_reassigning_passes_the_functions_to_the_new_person_in_charge(): void
    {
        $order = $this->order();
        $third = $this->worker('Eva');
        $this->crew($order, [['user_id' => $this->lead->id, 'roles' => ['electrician']], ['user_id' => $this->mate->id, 'roles' => ['panels']]]);
        $order->fresh()->update(['assigned_user_id' => $third->id]);
        $this->assertSame([$third->id, $this->mate->id], $order->fresh()->people());
        $this->assertSame(['electrician'], $order->crew()->where('user_id', $third->id)->sole()->roles);

        $order->fresh()->update(['assigned_user_id' => $this->mate->id]);
        $this->assertSame([$this->mate->id], $order->fresh()->people());
        $this->assertSame(['panels'], $order->crew()->sole()->roles);
    }

    public function test_an_absence_replaces_the_companion_and_not_the_person_in_charge(): void
    {
        $order = $this->order();
        $this->crew($order, [['user_id' => $this->mate->id, 'roles' => ['panels']]]);
        $person = Person::create(['category' => 'staff', 'first_name' => 'Luis']);
        $this->mate->update(['person_id' => $person->id]);
        $third = $this->worker('Eva');
        $third->update(['person_id' => Person::create(['category' => 'staff', 'first_name' => 'Eva'])->id]);
        $leave = HrLeaveRequest::create(['person_id' => $person->id, 'type' => 'vacation', 'start_date' => '2027-01-11', 'end_date' => '2027-01-15', 'requested_days' => 5, 'status' => 'pending']);
        $coverage = app(LeaveCoverageService::class);
        $this->assertCount(1, $conflicts = $coverage->conflicts($leave->fresh('person.user')));
        $this->actingAs($this->admin);
        $coverage->reassign($conflicts, $third->staffProfile()->firstOrFail()->load('user'), $this->mate->id);
        $this->assertSame([$this->lead->id, $third->id], $order->fresh()->people());
        $this->assertCount(0, $coverage->conflicts($leave->fresh('person.user')));
    }
}
