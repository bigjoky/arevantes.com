<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ExternalWorker;
use App\Models\FieldServiceProfile;
use App\Models\HrCalendarHoliday;
use App\Models\HrLeaveRequest;
use App\Models\Installation;
use App\Models\Person;
use App\Models\TimeEntry;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\HumanResources\LeaveCoverageService;
use App\Services\Operations\IndividualCalendar;
use App\Services\Operations\ProjectMarginPortfolio;
use App\Services\Work\OutsiderSchedule;
use App\Services\Work\TechnicianSchedule;
use App\Services\Work\WorkOrderCrew;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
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
            ['key' => 'user:'.$this->lead->id, 'roles' => ['electrician', 'inverter']],
            ['key' => 'user:'.$this->mate->id, 'roles' => ['structure', 'panels']],
        ])->assertSessionHasNoErrors();

        $this->assertSame([$this->lead->id, $this->mate->id], $order->fresh()->people());
        $this->actingAs($this->admin)->get("/work-orders/{$order->id}")->assertInertia(fn (Assert $page) => $page
            ->where('order.crew.1.user.name', 'Luis')->where('order.crew.1.roles', ['structure', 'panels'])->has('crewRoles', 7)->etc());
        $this->assertSame([['name' => 'Ana', 'roles' => ['Electricista', 'Inversor y baterías']], ['name' => 'Luis', 'roles' => ['Montaje de estructura', 'Montaje de placas']]],
            AuditLog::where('event', 'crew_changed')->sole()->new_values['people']);

        $this->crew($order, [['key' => 'user:'.$this->mate->id, 'roles' => ['invented']]])->assertSessionHasErrors('crew.0.roles.0');
        // Changing what someone does keeps them in the team.
        $this->crew($order, [['key' => 'user:'.$this->mate->id, 'roles' => ['safety']]])->assertSessionHasNoErrors();
        $this->assertSame(['safety'], $order->crew()->sole()->roles);
        $this->crew($order, [])->assertSessionHasNoErrors();
        $this->assertSame([$this->lead->id], $order->fresh()->people());
    }

    public function test_only_administration_decides_the_team(): void
    {
        $commercial = User::factory()->create(['role' => 'commercial']);
        $order = $this->order(['created_by' => $commercial->id]);
        $crew = ['crew' => [['key' => 'user:'.$this->mate->id]]];
        $this->actingAs($commercial)->put("/work-orders/{$order->id}/crew", $crew)->assertForbidden();
        $this->actingAs($this->lead)->put("/work-orders/{$order->id}/crew", $crew)->assertForbidden();
        $this->assertSame([$this->lead->id], $order->fresh()->people());
    }

    public function test_a_new_order_is_created_with_its_team_or_not_at_all(): void
    {
        $busy = $this->order(['assigned_user_id' => $this->mate->id]);
        $site = Installation::create(['service_type' => 'solar', 'status' => 'survey_booked', 'site_address_line_1' => 'Calle Prueba 2']);
        $create = fn (string $day) => $this->actingAs($this->admin)->post('/work-orders', ['installation_id' => $site->id, 'kind' => 'maintenance', 'title' => 'Montaje', 'assigned_user_id' => $this->lead->id, 'required_skills' => [],
            'scheduled_start' => "$day 08:00", 'scheduled_end' => "$day 14:00", 'crew' => [['key' => 'user:'.$this->mate->id, 'roles' => ['assistant']]]]);

        $create('2027-01-12')->assertSessionHasErrors('scheduled_start');
        $this->assertStringContainsString('Luis: ', session('errors')->first('scheduled_start'));
        $this->assertSame(1, WorkOrder::count());
        $create('2027-01-13')->assertSessionHasNoErrors();
        $this->assertSame([$this->lead->id, $this->mate->id], WorkOrder::whereKeyNot($busy->id)->sole()->people());
    }

    public function test_work_in_a_team_occupies_each_of_its_people(): void
    {
        $order = $this->order();
        $this->crew($order, [['key' => 'user:'.$this->mate->id]])->assertSessionHasNoErrors();

        $schedule = app(TechnicianSchedule::class);
        $this->assertSame('unavailable', $schedule->availability($this->mate->id, '2027-01-12 10:00', '2027-01-12 12:00')['status']);
        $day = CarbonImmutable::parse('2027-01-12');
        $this->assertSame(360, app(IndividualCalendar::class)->days($this->admin, $this->mate, $day->startOfDay(), $day->endOfDay())[0]['occupied_minutes']);
        $this->actingAs($this->admin)->get("/operations/calendar?week=2027-01-12&owner={$this->mate->id}")
            ->assertInertia(fn (Assert $page) => $page->has('orders', 1)->where('orders.0.id', $order->id)->etc());

        // Two jobs at once for the same companion are told in both.
        $other = $this->order(['assigned_user_id' => null]);
        $this->crew($other, [['key' => 'user:'.$this->mate->id]])->assertSessionHasErrors('scheduled_start');
        $other->crew()->create(['user_id' => $this->mate->id]);
        $this->assertEqualsCanonicalizing([$order->id, $other->id], array_keys($schedule->conflictIds(WorkOrder::all())));
    }

    public function test_moving_an_order_checks_the_whole_team_and_tells_every_warning(): void
    {
        $order = $this->order();
        $this->crew($order, [['key' => 'user:'.$this->mate->id]]);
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
        $this->crew($order, [['key' => 'user:'.$this->mate->id]]);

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
        app(WorkOrderCrew::class)->save($order, [['key' => 'user:'.$this->mate->id, 'roles' => ['panels']]], null, $this->admin->id);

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
        $this->crew($order, [['key' => 'user:'.$this->lead->id, 'roles' => ['electrician']], ['key' => 'user:'.$this->mate->id, 'roles' => ['panels']]]);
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
        $this->crew($order, [['key' => 'user:'.$this->mate->id, 'roles' => ['panels']]]);
        $person = Person::create(['category' => 'staff', 'first_name' => 'Luis']);
        $this->mate->update(['person_id' => $person->id]);
        $third = $this->worker('Eva');
        $third->update(['person_id' => Person::create(['category' => 'staff', 'first_name' => 'Eva'])->id]);
        $leave = HrLeaveRequest::create(['person_id' => $person->id, 'type' => 'vacation', 'start_date' => '2027-01-11', 'end_date' => '2027-01-15', 'requested_days' => 5, 'status' => 'pending']);
        $coverage = app(LeaveCoverageService::class);
        $this->assertCount(1, $conflicts = $coverage->conflicts($leave->fresh('person.user')));
        $this->actingAs($this->admin);
        $coverage->reassign($conflicts, $third->staffProfile()->firstOrFail()->load('user'), $person->load('user'));
        $this->assertSame([$this->lead->id, $third->id], $order->fresh()->people());
        $this->assertCount(0, $coverage->conflicts($leave->fresh('person.user')));
    }

    private function staff(string $name): Person
    {
        return Person::create(['category' => 'staff', 'first_name' => $name, 'last_name' => 'Gil']);
    }

    public function test_people_without_an_account_go_in_the_team(): void
    {
        $order = $this->order();
        $eva = $this->staff('Eva');
        $new = ['key' => 'new:paco', 'name' => ' Paco  Ruiz', 'company' => 'Montajes Sur', 'roles' => ['assistant']];
        $this->crew($order, [['key' => "person:$eva->id", 'roles' => ['panels']], $new])->assertSessionHasNoErrors();

        $paco = ExternalWorker::sole();
        $this->assertSame(['Paco Ruiz', 'Montajes Sur'], [$paco->name, $paco->company]);
        // Users keep being the only ones with access, hours and notices.
        $this->assertSame([$this->lead->id], $order->fresh()->people());
        $this->assertSame(["person:$eva->id", "external:$paco->id"], $order->fresh()->outsiders());
        $this->assertSame(['Eva Gil', 'Paco Ruiz · Montajes Sur'], array_column(AuditLog::where('event', 'crew_changed')->sole()->new_values['people'], 'name'));
        $this->actingAs($this->admin)->get("/work-orders/{$order->id}")->assertInertia(fn (Assert $page) => $page
            ->where('order.crew.0.name', 'Eva Gil')->missing('order.crew.0.person')->where('order.crew.1.name', 'Paco Ruiz · Montajes Sur')
            ->where('crewPeople', fn ($people) => collect($people)->pluck('kind')->unique()->values()->all() === ['user', 'person', 'external'])->etc());
        $this->get('/operations/calendar?week=2027-01-12')->assertInertia(fn (Assert $page) => $page->where('orders.0.crew.1.name', 'Paco Ruiz · Montajes Sur')->etc());
        Sanctum::actingAs($this->lead, ['*']);
        $this->getJson("/api/mobile/v1/work-orders/{$order->id}")->assertOk()->assertJsonPath('data.crew.0.name', 'Eva Gil')->assertJsonPath('data.crew.0.id', null);

        // Writing the same person again does not repeat them, and customers cannot be chosen.
        $later = $this->order(['assigned_user_id' => null, 'scheduled_start' => '2027-01-19 08:00', 'scheduled_end' => '2027-01-19 14:00']);
        $this->crew($later, [[...$new, 'name' => 'paco ruiz']])->assertSessionHasNoErrors();
        $this->assertSame(["external:$paco->id"], $later->fresh()->outsiders());
        $this->assertSame(1, ExternalWorker::count());
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Cliente']);
        $this->crew($later, [['key' => "person:$customer->id"]])->assertSessionHasErrors('crew.0.key');
        $this->crew($later, [['key' => 'new:x', 'name' => ' ']])->assertSessionHasErrors('crew.0.name');
    }

    public function test_people_without_an_account_cannot_be_in_two_jobs_or_go_while_absent(): void
    {
        $eva = $this->staff('Eva');
        $paco = ExternalWorker::create(['name' => 'Paco']);
        $team = [['key' => "person:$eva->id"], ['key' => "external:$paco->id"]];
        $first = $this->order();
        $this->crew($first, $team)->assertSessionHasNoErrors();

        $second = $this->order(['assigned_user_id' => $this->mate->id]);
        $this->crew($second, $team)->assertSessionHasErrors('scheduled_start');
        $this->assertStringContainsString('Eva Gil: ', $message = implode(' ', session('errors')->get('scheduled_start')));
        $this->assertStringContainsString("Paco: Ya va a {$first->number}", $message);
        $second->crew()->create(['external_worker_id' => $paco->id]);
        $schedule = app(TechnicianSchedule::class);
        $this->assertEqualsCanonicalizing([$first->id, $second->id], array_keys($schedule->conflictIds(WorkOrder::all())));
        $this->assertSame('unavailable', $schedule->availabilityForMany(WorkOrder::all())[$second->id]['status']);

        HrLeaveRequest::create(['person_id' => $eva->id, 'type' => 'vacation', 'start_date' => '2027-01-20', 'end_date' => '2027-01-20', 'requested_days' => 1, 'status' => 'approved']);
        $status = fn (string $day) => collect($this->actingAs($this->admin)->getJson("/operations/planning/{$first->id}/availability?scheduled_start=$day+08:00&scheduled_end=$day+14:00")->assertOk()->json('companions'))->pluck('status', 'key');
        $this->assertSame('unavailable', $status('2027-01-20')["person:$eva->id"]);
        $this->assertSame('free', $status('2027-01-20')["external:$paco->id"]);
        $this->assertSame('free', $status('2027-01-12')["person:$eva->id"]);
        $this->patch("/work-orders/{$first->id}/schedule", ['assigned_user_id' => $this->lead->id, 'scheduled_start' => '2027-01-20 08:00', 'scheduled_end' => '2027-01-20 14:00', 'reschedule_reason' => 'Lluvia'])->assertSessionHasErrors('scheduled_start');
        $this->patch("/work-orders/{$first->id}/schedule", ['assigned_user_id' => $this->lead->id, 'scheduled_start' => '2027-01-21 08:00', 'scheduled_end' => '2027-01-21 14:00', 'reschedule_reason' => 'Lluvia'])->assertSessionHasNoErrors();
    }

    public function test_people_without_an_account_can_pass_through_a_holiday_but_not_start_on_it(): void
    {
        $eva = $this->staff('Eva');
        HrCalendarHoliday::create(['holiday_date' => '2027-01-06', 'name' => 'Reyes']);
        $blocks = fn (string $start, string $end) => app(OutsiderSchedule::class)->blocks(["person:$eva->id"], $start, $end)["person:$eva->id"];
        $this->assertSame([], $blocks('2027-01-05 08:00', '2027-01-07 14:00'));
        $this->assertSame([__('The work cannot start or end on a holiday.')], $blocks('2027-01-06 08:00', '2027-01-07 14:00'));
    }

    public function test_a_new_order_can_include_someone_from_outside(): void
    {
        $site = Installation::create(['service_type' => 'solar', 'status' => 'survey_booked', 'site_address_line_1' => 'Calle Prueba 2']);
        $create = fn (string $end) => $this->actingAs($this->admin)->post('/work-orders', ['installation_id' => $site->id, 'kind' => 'maintenance', 'title' => 'Montaje', 'assigned_user_id' => $this->lead->id, 'required_skills' => [],
            'scheduled_start' => '2027-01-12 08:00', 'scheduled_end' => "2027-01-12 $end", 'crew' => [['key' => 'new:paco', 'name' => 'Paco', 'company' => null, 'roles' => ['assistant']]]]);
        // A rejected order leaves nobody in the list.
        $create('20:00')->assertSessionHasErrors('schedule_warnings');
        $this->assertSame(0, ExternalWorker::count());
        $create('14:00')->assertSessionHasNoErrors();
        $this->assertSame(['external:'.ExternalWorker::sole()->id], WorkOrder::sole()->outsiders());
    }

    public function test_getting_or_losing_an_account_keeps_the_place_in_the_team(): void
    {
        $order = $this->order();
        $eva = $this->staff('Eva');
        $this->crew($order, [['key' => "person:$eva->id", 'roles' => ['panels']]]);
        $user = User::factory()->create(['role' => 'technician', 'person_id' => $eva->id]);
        $this->assertSame([$this->lead->id, $user->id], $order->fresh()->people());
        $this->actingAs($user)->get("/work-orders/{$order->id}")->assertOk();
        $this->actingAs($this->admin);
        $user->delete();
        $this->assertSame(["person:$eva->id"], $order->fresh()->outsiders());
        $this->assertSame(['panels'], $order->crew()->sole()->roles);
    }

    public function test_an_absence_without_an_account_is_covered_in_the_team(): void
    {
        $order = $this->order();
        $eva = $this->staff('Eva');
        $this->crew($order, [['key' => "person:$eva->id", 'roles' => ['panels']]]);
        $substitute = $this->staff('Luis');
        $this->mate->update(['person_id' => $substitute->id]);
        $leave = HrLeaveRequest::create(['person_id' => $eva->id, 'type' => 'vacation', 'start_date' => '2027-01-11', 'end_date' => '2027-01-15', 'requested_days' => 5, 'status' => 'pending']);
        $coverage = app(LeaveCoverageService::class);
        $this->assertCount(1, $conflicts = $coverage->conflicts($leave->fresh('person.user')));
        $this->actingAs($this->admin);
        $coverage->reassign($conflicts, $substitute->load('user'), $eva->load('user'));
        $this->assertSame([$this->lead->id, $this->mate->id], $order->fresh()->people());
        $this->assertSame([], $order->fresh()->outsiders());
    }

    public function test_only_administration_keeps_the_list_of_external_workers(): void
    {
        $commercial = User::factory()->create(['role' => 'commercial']);
        $this->actingAs($commercial)->post('/operations/external-workers', ['name' => 'Paco'])->assertForbidden();
        $this->actingAs($this->admin)->post('/operations/external-workers', ['name' => 'Paco', 'company' => 'Sur'])->assertSessionHasNoErrors();
        $this->post('/operations/external-workers', ['name' => 'paco ', 'company' => 'SUR'])->assertSessionHasErrors('name');
        $paco = ExternalWorker::sole();
        $this->put("/operations/external-workers/{$paco->id}", ['name' => 'Paco Ruiz', 'company' => 'Sur', 'is_active' => false])->assertSessionHasNoErrors();
        $this->get('/operations/field-service')->assertInertia(fn (Assert $page) => $page->where('externalWorkers.0.name', 'Paco Ruiz')->where('externalWorkers.0.is_active', false)->etc());

        // Whoever can no longer be chosen stays in the teams they were in.
        $order = $this->order();
        $this->crew($order, [['key' => "external:$paco->id"]])->assertSessionHasErrors('crew.0.key');
        $order->crew()->create(['external_worker_id' => $paco->id]);
        $this->crew($order, [['key' => "external:$paco->id", 'roles' => ['safety']]])->assertSessionHasNoErrors();
        $this->assertSame(['safety'], $order->crew()->sole()->roles);
    }

    public function test_hours_and_cost_of_people_without_an_account_are_recorded(): void
    {
        config(['work.default_hourly_cost' => 20, 'work.mileage_rate' => 0.25]);
        $order = $this->order();
        $eva = $this->staff('Eva');
        $paco = ExternalWorker::create(['name' => 'Paco', 'company' => 'Sur']);
        $hours = fn (array $data, ?User $as = null) => $this->actingAs($as ?? $this->admin)->post("/work-orders/{$order->id}/time-entries", ['started_at' => '2027-01-12 08:00', 'ended_at' => '2027-01-12 10:00', 'travel_km' => 10, 'mileage_rate' => 0.25, 'hourly_cost' => 30, ...$data]);

        $hours(['worker' => "person:$eva->id"])->assertSessionHasErrors('worker');
        $this->crew($order, [['key' => "person:$eva->id"], ['key' => "external:$paco->id"]])->assertSessionHasNoErrors();
        $hours([])->assertSessionHasErrors('user_id');
        $hours(['worker' => "person:$eva->id", 'cost_by_invoice' => true])->assertSessionHasNoErrors();
        $hours(['worker' => "external:$paco->id"])->assertSessionHasNoErrors();
        // An invoiced subcontractor keeps the hours, and the cost is not counted a second time.
        $hours(['worker' => "external:$paco->id", 'cost_by_invoice' => true, 'hourly_cost' => ''])->assertSessionHasNoErrors();
        $this->assertSame([62.5, 62.5, 0.0], TimeEntry::orderBy('id')->get()->map->cost->all());

        $this->get("/work-orders/{$order->id}?tab=hours")->assertInertia(fn (Assert $page) => $page
            ->where('hoursTotal', ['minutes' => 360, 'travel_km' => 30, 'cost' => 125])
            ->where('content.data', fn ($rows) => collect($rows)->pluck('name')->sort()->values()->all() === ['Eva Gil', 'Paco · Sur', 'Paco · Sur'])
            ->where('timeOutsiders.0.hourly_cost', 30)->where('timeOutsiders.1.cost_by_invoice', true)->etc());
        $margin = app(ProjectMarginPortfolio::class)->analyze(collect([$order->installation]))->first();
        $this->assertSame(125.0, $margin['actual_labour_cost']);

        // Whoever does not see costs uses the last one of that person without being told.
        $commercial = User::factory()->create(['role' => 'commercial']);
        $order->installation->update(['commercial_user_id' => $commercial->id]);
        $this->assertFalse($commercial->can('view-finance'));
        $hours(['worker' => "person:$eva->id", 'hourly_cost' => 999], $commercial)->assertSessionHasNoErrors();
        $this->assertSame('30.00', TimeEntry::latest('id')->first()->hourly_cost);
        $this->get("/work-orders/{$order->id}?tab=hours")->assertInertia(fn (Assert $page) => $page->missing('content.data.0.cost')->missing('content.data.0.cost_by_invoice')->missing('timeOutsiders.0.hourly_cost')->etc());

        // Leaving the team or getting an account does not erase the hours already done.
        $this->crew($order, [])->assertSessionHasNoErrors();
        User::factory()->create(['role' => 'technician', 'person_id' => $eva->id]);
        $this->assertSame(4, $order->timeEntries()->count());
    }

    public function test_the_whole_team_gets_the_notice_in_the_inbox_but_not_who_makes_the_change(): void
    {
        $order = $this->order();
        $this->crew($order, [['key' => 'user:'.$this->lead->id, 'roles' => []], ['key' => 'user:'.$this->mate->id, 'roles' => []]])->assertSessionHasNoErrors();
        $kinds = fn (User $user) => $user->notifications()->pluck('data')->pluck('kind')->sort()->values()->all();
        $this->assertSame(['work_order_assigned'], $kinds($this->mate));

        $order->refresh()->update(['scheduled_start' => '2027-01-13 08:00', 'scheduled_end' => '2027-01-13 14:00']);
        $this->assertSame(['work_order_assigned', 'work_order_updated'], $kinds($this->mate));
        $this->assertContains('work_order_updated', $kinds($this->lead));

        $order->refresh()->update(['status' => 'in_progress']);
        $this->assertCount(2, $kinds($this->mate));
        $this->assertSame([], $kinds($this->admin));

        $this->actingAs($this->mate);
        $order->refresh()->update(['instructions' => 'Llevar escalera']);
        $this->assertCount(2, $kinds($this->mate));
    }

    public function test_a_team_member_uses_the_order_in_the_app_but_does_not_move_its_material(): void
    {
        $order = $this->order();
        $token = fn (User $user) => Sanctum::actingAs($user, ['mobile']);
        $token($this->mate);
        $this->getJson("/api/mobile/v1/installations/{$order->installation_id}")->assertForbidden();

        $this->crew($order, [['key' => 'user:'.$this->lead->id, 'roles' => []], ['key' => 'user:'.$this->mate->id, 'roles' => []]])->assertSessionHasNoErrors();
        $token($this->mate);
        $this->getJson("/api/mobile/v1/installations/{$order->installation_id}")->assertOk();
        $this->getJson("/api/mobile/v1/work-orders/{$order->id}")->assertOk()->assertJsonPath('data.can_lead', false);
        $this->postJson("/api/mobile/v1/work-orders/{$order->id}/materials/unplanned", [], ['Idempotency-Key' => (string) Str::uuid()])->assertForbidden();
    }
}
