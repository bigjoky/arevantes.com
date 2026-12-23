<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CrmActivity;
use App\Models\FieldServiceProfile;
use App\Models\Installation;
use App\Models\InstallationAsset;
use App\Models\OperationalVehicle;
use App\Models\Person;
use App\Models\Quote;
use App\Models\ServiceTicket;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderTemplate;
use App\Services\AfterSales\MaintenancePlanLifecycle;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** OPS-SIMPLE-05: warnings can be confirmed with a recorded reason in every flow that plans work. */
class ScheduleWarningConfirmationTest extends TestCase
{
    use RefreshDatabase;

    private const REASON = 'Acordado con el cliente';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-02 08:00:00');
    }

    /** Monday to Friday, 8–14 and 15–17. */
    private function technician(): User
    {
        $user = User::factory()->create(['role' => 'technician']);
        FieldServiceProfile::create(['user_id' => $user->id, 'daily_capacity_minutes' => 480, 'is_available' => true, 'skills' => ['electrical', 'electrical_survey'],
            'weekly_schedule' => array_fill(1, 5, [['start' => '08:00', 'end' => '14:00'], ['start' => '15:00', 'end' => '17:00']])]);

        return $user;
    }

    private function admin(): User
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);

        return $admin;
    }

    private function installation(array $values = []): Installation
    {
        return Installation::create(['service_type' => 'electrical', 'status' => 'approved', 'site_address_line_1' => 'Calle Prueba 1', ...$values]);
    }

    private function visit(User $user, array $values = []): array
    {
        return ['type' => 'visit', 'title' => 'Visita', 'priority' => 'normal', 'assigned_user_id' => $user->id, 'starts_at' => '2026-11-03 18:00', 'due_at' => '2026-11-03 19:00', ...$values];
    }

    private function assertConfirmed(Model $planned, User $actor, int $warnings = 1): void
    {
        $log = AuditLog::where('event', 'schedule_warning_confirmed')->where('auditable_type', $planned->getMorphClass())->where('auditable_id', $planned->id)->sole();
        $this->assertSame([$actor->id, self::REASON], [$log->user_id, $log->new_values['reason']]);
        $this->assertCount($warnings, $log->new_values['warnings']);
    }

    public function test_a_visit_beyond_a_warning_needs_a_reason_and_leaves_a_trace(): void
    {
        $user = $this->technician();
        $admin = $this->admin();
        $this->post('/operations/activities', $this->visit($user))->assertSessionHasErrors('schedule_warnings');
        $this->post('/operations/activities', $this->visit($user, ['schedule_warning_reason' => ' ']))->assertSessionHasErrors('schedule_warnings');
        $this->assertSame(0, CrmActivity::count());
        $this->post('/operations/activities', $this->visit($user, ['schedule_warning_reason' => self::REASON]))->assertSessionHasNoErrors();
        $this->assertConfirmed(CrmActivity::sole(), $admin);
    }

    public function test_a_visit_without_warnings_records_nothing(): void
    {
        $user = $this->technician();
        $this->admin();
        $this->post('/operations/activities', $this->visit($user, ['starts_at' => '2026-11-03 09:00', 'due_at' => '2026-11-03 10:00', 'schedule_warning_reason' => self::REASON]))->assertSessionHasNoErrors();
        $this->assertSame(0, AuditLog::where('event', 'schedule_warning_confirmed')->count());
    }

    public function test_a_reason_never_skips_an_overlap(): void
    {
        $user = $this->technician();
        $this->admin();
        $this->post('/operations/activities', $this->visit($user, ['schedule_warning_reason' => self::REASON]))->assertSessionHasNoErrors();
        $this->post('/operations/activities', $this->visit($user, ['schedule_warning_reason' => self::REASON]))->assertSessionHasErrors('scheduled_start')->assertSessionDoesntHaveErrors('schedule_warnings');
        $this->assertSame(1, CrmActivity::count());
    }

    public function test_a_confirmed_visit_only_asks_again_when_its_plan_changes(): void
    {
        $user = $this->technician();
        $admin = $this->admin();
        $this->post('/operations/activities', $this->visit($user, ['schedule_warning_reason' => self::REASON]));
        $visit = CrmActivity::sole();
        $url = '/operations/activities/'.$visit->id;
        $this->patch($url, ['notes' => 'Llevar escalera'])->assertSessionHasNoErrors();
        $this->actingAs($user)->patch($url, ['status' => 'in_progress'])->assertSessionHasNoErrors();
        $this->assertSame(1, AuditLog::where('event', 'schedule_warning_confirmed')->count());

        $this->actingAs($admin)->patch($url, ['starts_at' => '2026-11-04 18:00', 'due_at' => '2026-11-04 19:00'])->assertSessionHasErrors('schedule_warnings');
        $this->assertSame('2026-11-03', $visit->refresh()->starts_at->toDateString());
        $this->patch($url, ['starts_at' => '2026-11-04 18:00', 'due_at' => '2026-11-04 19:00', 'schedule_warning_reason' => self::REASON])->assertSessionHasNoErrors();
        $this->assertSame('2026-11-04', $visit->refresh()->starts_at->toDateString());
        $this->assertSame(2, AuditLog::where('event', 'schedule_warning_confirmed')->count());

        $this->patch($url, ['status' => 'cancelled'])->assertSessionHasNoErrors();
        $this->patch($url, ['status' => 'pending'])->assertSessionHasErrors('schedule_warnings');
    }

    public function test_every_warning_is_told_before_confirming_a_visit_with_a_vehicle(): void
    {
        $user = $this->technician();
        $admin = $this->admin();
        $vehicle = OperationalVehicle::create(['name' => 'Furgoneta', 'registration' => '1234 ABC', 'registration_key' => '1234ABC', 'created_by' => $admin->id, 'status' => 'available']);
        $data = $this->visit($user, ['vehicle_id' => $vehicle->id, 'vehicle_required' => true]);
        $errors = $this->post('/operations/activities', $data)->assertSessionHasErrors('schedule_warnings')->getSession()->get('errors')->first('schedule_warnings');
        $this->assertStringContainsString(__('The selected period is outside configured working hours.'), $errors);
        $this->assertStringContainsString(__('The assignee has no linked staff record. Absences cannot be checked.'), $errors);
        $this->post('/operations/activities', [...$data, 'schedule_warning_reason' => self::REASON])->assertSessionHasNoErrors();
        $this->assertConfirmed(CrmActivity::sole(), $admin, 2);
    }

    public function test_converting_a_visit_into_an_order_confirms_its_warnings_on_the_order(): void
    {
        $user = $this->technician();
        $admin = $this->admin();
        $visit = CrmActivity::create($this->visit($user, ['status' => 'pending', 'installation_id' => $this->installation()->id]));
        $url = '/operations/activities/'.$visit->id.'/work-order';
        $this->post($url, ['kind' => 'survey'])->assertSessionHasErrors('schedule_warnings');
        $this->assertSame([0, null], [WorkOrder::count(), $visit->refresh()->work_order_id]);
        $this->post($url, ['kind' => 'survey', 'schedule_warning_reason' => self::REASON])->assertSessionHasNoErrors();
        $this->assertConfirmed(WorkOrder::sole(), $admin);
    }

    public function test_the_first_visit_of_a_new_project_can_be_confirmed(): void
    {
        $user = $this->technician();
        $admin = $this->admin();
        $data = ['service_type' => 'electrical', 'site_address_line_1' => 'Calle Prueba 1', 'site_country' => 'Spain', 'technician_user_id' => $user->id, 'scheduled_at' => '2026-11-03T18:00'];
        $this->post(route('installations.store'), $data)->assertSessionHasErrors('schedule_warnings');
        $this->assertSame(0, Installation::count());
        $this->post(route('installations.store'), [...$data, 'schedule_warning_reason' => self::REASON])->assertSessionHasNoErrors();
        $this->assertConfirmed(Installation::sole()->workOrders()->sole(), $admin);
    }

    public function test_the_visit_of_an_accepted_quote_can_be_confirmed(): void
    {
        $user = $this->technician();
        $admin = $this->admin();
        $person = Person::create(['category' => 'customer', 'first_name' => 'Cliente']);
        $quote = Quote::create(['person_id' => $person->id, 'created_by' => $admin->id, 'number' => 'PRE-1', 'version' => 1, 'status' => 'accepted', 'approval_status' => 'not_required', 'service_type' => 'electrical',
            'issue_date' => '2026-11-01', 'valid_until' => '2026-12-01', 'amount' => 121, 'subtotal' => 100, 'tax_amount' => 21, 'discount_amount' => 0, 'customer_snapshot' => $person->customerSnapshot()]);
        $data = ['service_type' => 'electrical', 'site_address_line_1' => 'Calle Prueba 1', 'site_country' => 'Spain', 'technician_user_id' => $user->id, 'scheduled_at' => '2026-11-03 18:00'];
        $this->post(route('quotes.project.store', $quote), $data)->assertSessionHasErrors('schedule_warnings');
        $this->assertNull($quote->fresh()->installation_id);
        $this->post(route('quotes.project.store', $quote), [...$data, 'schedule_warning_reason' => self::REASON])->assertSessionHasNoErrors();
        $this->assertConfirmed($quote->fresh()->installation->workOrders()->sole(), $admin);
    }

    public function test_the_visit_of_a_service_cycle_can_be_confirmed(): void
    {
        $user = $this->technician();
        $admin = $this->admin();
        $installation = $this->installation(['status' => 'completed', 'technician_user_id' => $user->id]);
        $asset = InstallationAsset::create(['installation_id' => $installation->id, 'asset_tag' => 'CUADRO-1', 'name' => 'Cuadro', 'category' => 'security_panel', 'status' => 'active']);
        $template = WorkOrderTemplate::create(['name' => 'Revisión', 'service_type' => 'electrical', 'kind' => 'maintenance', 'title' => 'Revisión', 'estimated_duration_minutes' => 60,
            'required_skills' => [], 'checklist' => [], 'required_evidence' => [], 'handover_documents' => [], 'allowed_transitions' => [], 'is_active' => true, 'is_system' => false]);
        $plan = app(MaintenancePlanLifecycle::class)->create(['installation_id' => $installation->id, 'work_order_template_id' => $template->id, 'assigned_user_id' => $user->id, 'name' => 'Mantenimiento',
            'service_level' => 'standard', 'coverage_type' => 'preventive', 'interval_months' => 3, 'starts_on' => today(), 'next_due_on' => today()->addWeek(), 'billing_frequency_months' => 3,
            'billing_amount' => 300, 'next_billing_on' => today()->addWeek(), 'is_active' => true, 'scope' => 'Revisar el cuadro.'], [$asset->id], $admin);
        $this->post(route('after-sales.plans.commitments.store', $plan), ['plan_version' => 1, 'planned_travel_km' => 5, 'approval_note' => 'Revisado y aprobado.'])->assertSessionHasNoErrors();
        $url = route('after-sales.commitments.materialize', $plan->cycleCommitments()->sole());
        $data = ['scheduled_start' => today()->addWeek()->setTime(18, 0)->toDateTimeString(), 'planning_note' => 'Fecha revisada.'];
        $this->post($url, $data)->assertSessionHasErrors('schedule_warnings');
        $this->assertSame([0, 0], [WorkOrder::count(), ServiceTicket::count()]);
        $this->post($url, [...$data, 'schedule_warning_reason' => self::REASON])->assertSessionHasNoErrors();
        $this->assertConfirmed(WorkOrder::sole(), $admin);
    }
}
