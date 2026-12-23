<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CrmActivity;
use App\Models\FieldServiceProfile;
use App\Models\HrCalendarHoliday;
use App\Models\Installation;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Operations\IndividualCalendar;
use App\Services\Work\TechnicianSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Planning and closing problems found in docs/operations-simplification-review.md (B1–B8). */
class OperationsUnblockedPlanningTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    /** Monday to Friday, 8–14 and 15–17: eight working hours. */
    private function technician(array $profile = []): User
    {
        $user = User::factory()->create(['role' => 'technician']);
        FieldServiceProfile::create(['user_id' => $user->id, 'daily_capacity_minutes' => 480, 'is_available' => true, 'skills' => [],
            'weekly_schedule' => array_fill(1, 5, [['start' => '08:00', 'end' => '14:00'], ['start' => '15:00', 'end' => '17:00']]), ...$profile]);

        return $user;
    }

    private function order(array $values = []): WorkOrder
    {
        $installation = Installation::create(['service_type' => 'electrical', 'status' => 'survey_booked', 'site_address_line_1' => 'Calle Prueba 1']);

        return WorkOrder::create(['installation_id' => $installation->id, 'number' => 'OPS-'.str()->uuid(), 'title' => 'Trabajo de prueba', 'kind' => 'maintenance', 'status' => 'planned', ...$values]);
    }

    private function admin(): User
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);

        return $admin;
    }

    private function decide(User $user, string $start, string $end): string
    {
        return app(TechnicianSchedule::class)->availability($user->id, $start, $end)['status'];
    }

    public function test_a_job_can_last_several_days_and_cross_a_weekend(): void
    {
        $user = $this->technician();
        $this->assertSame('available', $this->decide($user, '2026-11-03 08:00', '2026-11-05 17:00'));
        $this->assertSame('available', $this->decide($user, '2026-11-06 08:00', '2026-11-09 17:00'));
        $load = app(TechnicianSchedule::class)->availability($user->id, '2026-11-06 08:00', '2026-11-09 17:00')['daily_load'];
        $this->assertSame([480, 0, 0, 480], array_column($load, 'proposed_minutes'));
    }

    public function test_the_break_of_a_split_shift_is_not_work_and_going_beyond_it_is_only_a_warning(): void
    {
        $user = $this->technician();
        $this->assertSame('available', $this->decide($user, '2026-11-03 08:00', '2026-11-03 17:00'));
        $this->assertSame('warning', $this->decide($user, '2026-11-03 08:00', '2026-11-03 18:00'));
        $this->assertSame('warning', $this->decide($user, '2026-11-07 09:00', '2026-11-07 10:00'));
        $user->fieldServiceProfile->update(['daily_capacity_minutes' => 240]);
        $this->assertSame('warning', $this->decide($user, '2026-11-03 08:00', '2026-11-03 17:00'));
    }

    public function test_work_without_dates_and_old_open_calls_do_not_block_the_technician(): void
    {
        $user = $this->technician();
        $this->order(['assigned_user_id' => $user->id]);
        $this->order(['assigned_user_id' => $user->id]);
        CrmActivity::create(['title' => 'Llamada', 'type' => 'call', 'status' => 'pending', 'assigned_user_id' => $user->id, 'starts_at' => '2026-10-01 09:00']);
        $this->assertSame('available', $this->decide($user, '2026-11-03 09:00', '2026-11-03 10:00'));
        CrmActivity::create(['title' => 'Llamada del día', 'type' => 'call', 'status' => 'pending', 'assigned_user_id' => $user->id, 'starts_at' => '2026-11-03 12:00']);
        $this->assertSame('unknown', $this->decide($user, '2026-11-03 09:00', '2026-11-03 10:00'));
        $this->assertSame('available', $this->decide($user, '2026-11-04 09:00', '2026-11-04 10:00'));
    }

    public function test_the_individual_calendar_applies_the_same_rule_to_work_without_dates(): void
    {
        $user = $this->technician();
        $this->order(['assigned_user_id' => $user->id]);
        $this->admin();
        $this->get('/operations/calendar?week=2026-11-03&owner='.$user->id)->assertInertia(fn (Assert $page) => $page->where('calendarDays.0.incomplete', false));
    }

    public function test_a_technician_without_working_hours_can_be_planned_with_a_recorded_confirmation(): void
    {
        $user = $this->technician(['weekly_schedule' => null]);
        $admin = $this->admin();
        $order = $this->order();
        $data = ['assigned_user_id' => $user->id, 'scheduled_start' => '2026-11-03 09:00', 'scheduled_end' => '2026-11-03 10:00', 'reschedule_reason' => 'Acordado por teléfono'];
        $this->patch('/work-orders/'.$order->id.'/schedule', $data)->assertSessionHasErrors('schedule_warnings');
        $this->assertNull($order->refresh()->scheduled_start);
        $this->patch('/work-orders/'.$order->id.'/schedule', [...$data, 'confirm_warnings' => true])->assertSessionHasNoErrors();
        $this->assertSame($user->id, $order->refresh()->assigned_user_id);
        $log = AuditLog::where('event', 'schedule_warning_confirmed')->sole();
        $this->assertSame([$admin->id, $order->id, 'Acordado por teléfono'], [$log->user_id, $log->auditable_id, $log->new_values['reason']]);
        $this->assertCount(1, $log->new_values['warnings']);
        $this->get('/work-orders/'.$order->id.'?tab=activity')->assertInertia(fn (Assert $page) => $page
            ->where('content.data', fn ($rows) => collect($rows)->where('event', 'updated')->every(fn ($row) => $row['confirmation'] === null)
                && collect($rows)->firstWhere('event', 'schedule_warning_confirmed')['confirmation']['reason'] === 'Acordado por teléfono'));
    }

    public function test_a_holiday_in_the_middle_of_a_job_is_a_day_off(): void
    {
        $user = $this->technician();
        HrCalendarHoliday::create(['holiday_date' => '2026-11-04', 'name' => 'Festivo']);
        $schedule = app(TechnicianSchedule::class);
        $this->assertSame('available', $this->decide($user, '2026-11-03 08:00', '2026-11-05 17:00'));
        $this->assertSame([480, 0, 480], array_column($schedule->availability($user->id, '2026-11-03 08:00', '2026-11-05 17:00')['daily_load'], 'proposed_minutes'));
        $this->assertSame('warning', $this->decide($user, '2026-11-02 08:00', '2026-11-04 00:00'));
        foreach ([['2026-11-04 08:00', '2026-11-05 17:00'], ['2026-11-03 08:00', '2026-11-04 17:00'], ['2026-11-04 08:00', '2026-11-04 17:00']] as [$start, $end]) {
            $this->assertSame('unavailable', $this->decide($user, $start, $end));
        }

        $admin = $this->admin();
        $order = $this->order();
        $data = ['assigned_user_id' => $user->id, 'scheduled_start' => '2026-11-03 08:00', 'scheduled_end' => '2026-11-05 17:00', 'reschedule_reason' => 'Obra de tres días'];
        $this->patch('/work-orders/'.$order->id.'/schedule', $data)->assertSessionHasNoErrors();
        $day = collect(app(IndividualCalendar::class)->days($admin, $user, CarbonImmutable::parse('2026-11-02'), CarbonImmutable::parse('2026-11-08')))->firstWhere('date', '2026-11-04');
        $this->assertSame(['Festivo', 0, 0, false], [$day['holiday'], $day['occupied_minutes'], $day['available_minutes'], $day['conflict']]);
    }

    public function test_confirming_never_skips_overlaps_holidays_or_missing_skills(): void
    {
        $user = $this->technician();
        $this->admin();
        $busy = $this->order(['assigned_user_id' => $user->id, 'scheduled_start' => '2026-11-03 09:00', 'scheduled_end' => '2026-11-03 11:00']);
        $order = $this->order();
        $data = ['assigned_user_id' => $user->id, 'scheduled_start' => '2026-11-03 10:00', 'scheduled_end' => '2026-11-03 19:00', 'reschedule_reason' => 'Urgente', 'confirm_warnings' => true];
        $this->patch('/work-orders/'.$order->id.'/schedule', $data)->assertSessionHasErrors('scheduled_start');
        $busy->update(['status' => 'cancelled']);
        HrCalendarHoliday::create(['holiday_date' => '2026-11-03', 'name' => 'Festivo']);
        $this->patch('/work-orders/'.$order->id.'/schedule', $data)->assertSessionHasErrors('scheduled_start');
        HrCalendarHoliday::query()->delete();
        $order->update(['required_skills' => ['solar']]);
        $this->patch('/work-orders/'.$order->id.'/schedule', $data)->assertSessionHasErrors('assigned_user_id');
        $this->assertNull($order->refresh()->scheduled_start);
        $this->assertSame(0, AuditLog::where('event', 'schedule_warning_confirmed')->count());
    }

    public function test_a_new_order_can_be_created_outside_hours_only_with_a_reason_and_can_then_start(): void
    {
        $user = $this->technician();
        $this->admin();
        $installation = $this->order()->installation;
        $data = ['installation_id' => $installation->id, 'assigned_user_id' => $user->id, 'title' => 'Avería de noche', 'kind' => 'repair', 'scheduled_start' => '2026-11-03 20:00', 'scheduled_end' => '2026-11-03 21:00'];
        $this->post('/work-orders', $data)->assertSessionHasErrors('schedule_warnings');
        $this->assertSame(0, WorkOrder::where('title', 'Avería de noche')->count());
        $this->post('/work-orders', [...$data, 'schedule_warning_reason' => 'Corte de suministro'])->assertSessionHasNoErrors();
        $order = WorkOrder::where('title', 'Avería de noche')->sole();
        $this->assertSame('Corte de suministro', AuditLog::where('event', 'schedule_warning_confirmed')->where('auditable_id', $order->id)->sole()->new_values['reason']);
        $order->update(['required_skills' => []]);
        $this->patch('/work-orders/'.$order->id, ['status' => 'in_progress'])->assertSessionHasNoErrors();
        $this->assertSame('in_progress', $order->refresh()->status);
    }

    public function test_finished_installation_closes_whatever_the_time_or_the_rest_of_the_agenda(): void
    {
        $user = $this->technician();
        $this->admin();
        $order = $this->order(['kind' => 'installation', 'status' => 'in_progress', 'assigned_user_id' => $user->id, 'signed_at' => now()]);
        $order->attachments()->create(['kind' => 'photo', 'original_name' => 'a.jpg', 'path' => 'a.jpg', 'mime_type' => 'image/jpeg', 'size' => 1]);
        $this->order(['assigned_user_id' => $user->id]);
        $this->travelTo('2026-11-08 23:30');
        $user->fieldServiceProfile->update(['is_available' => false]);
        $this->patch('/work-orders/'.$order->id, ['status' => 'completed', 'completion_notes' => 'Hecho'])->assertSessionHasNoErrors();
        $this->assertSame('completed', $order->refresh()->status);
    }

    public function test_an_order_is_closed_from_its_own_page_with_classified_photos_and_signature(): void
    {
        Storage::fake(config('filesystems.private'));
        $this->admin();
        $order = $this->order(['status' => 'in_progress', 'required_evidence' => [['key' => 'result', 'label' => 'Resultado final']]]);
        $page = fn () => $this->get('/work-orders/'.$order->id);
        $page()->assertInertia(fn (Assert $p) => $p->where('completion.evidence.0.is_complete', false)->where('completion.signed_at', null)->where('completion.photos', 0));
        $this->post('/work-orders/'.$order->id.'/attachments', ['files' => [UploadedFile::fake()->image('fin.jpg')], 'evidence_key' => 'result'])->assertSessionHasNoErrors();
        $this->post('/work-orders/'.$order->id.'/signature', ['signed_by_name' => 'Cliente', 'signature' => self::PNG])->assertSessionHasNoErrors();
        $page()->assertInertia(fn (Assert $p) => $p->where('completion.evidence.0.is_complete', true)->where('completion.signed_by_name', 'Cliente')->missing('order.signature_path'));
        $this->patch('/work-orders/'.$order->id, ['status' => 'completed', 'completion_notes' => 'Hecho'])->assertSessionHasNoErrors();
        $this->assertSame('completed', $order->refresh()->status);
    }

    public function test_blocking_needs_a_reason_that_is_kept_and_shown(): void
    {
        $this->admin();
        $order = $this->order();
        CrmActivity::create(['title' => 'Trabajo', 'type' => 'visit', 'status' => 'pending', 'work_order_id' => $order->id]);
        $this->patch('/work-orders/'.$order->id, ['status' => 'blocked'])->assertSessionHasErrors('blocked_reason');
        $this->patch('/work-orders/'.$order->id, ['status' => 'blocked', 'blocked_reason' => 'Falta el inversor'])->assertSessionHasNoErrors();
        $this->get('/work-orders/'.$order->id)->assertInertia(fn (Assert $p) => $p->where('order.activities.0.blocked_reason', 'Falta el inversor'));
    }

    public function test_a_closed_order_keeps_its_tasks_signature_details_and_evidence(): void
    {
        Storage::fake(config('filesystems.private'));
        $this->admin();
        $order = $this->order(['status' => 'completed', 'completed_at' => now(), 'signed_at' => now(), 'signed_by_name' => 'Cliente']);
        $item = $order->checklistItems()->create(['label' => 'Comprobar', 'is_required' => true, 'position' => 1, 'completed_at' => now()]);
        $photo = $order->attachments()->create(['kind' => 'photo', 'original_name' => 'a.jpg', 'path' => 'a.jpg', 'mime_type' => 'image/jpeg', 'size' => 1]);
        $photo->forceFill(['created_at' => now()->subHour()])->save();
        $this->patch('/work-orders/'.$order->id.'/checklist/'.$item->id, ['completed' => false])->assertStatus(422);
        $this->post('/work-orders/'.$order->id.'/signature', ['signed_by_name' => 'Otra persona', 'signature' => self::PNG])->assertStatus(422);
        $this->patch('/work-orders/'.$order->id.'/details', ['title' => 'Cambiado', 'kind' => 'repair'])->assertStatus(422);
        $this->delete('/work-orders/'.$order->id.'/attachments/'.$photo->id)->assertStatus(422);
        $order->refresh();
        $this->assertSame(['Cliente', 'Trabajo de prueba', 'maintenance'], [$order->signed_by_name, $order->title, $order->kind]);
        $this->assertNotNull($item->refresh()->completed_at);
        $this->travel(5)->minutes();
        $late = $order->attachments()->create(['kind' => 'document', 'original_name' => 'b.pdf', 'path' => 'b.pdf', 'mime_type' => 'application/pdf', 'size' => 1]);
        $this->delete('/work-orders/'.$order->id.'/attachments/'.$late->id)->assertRedirect();
    }

    public function test_the_mobile_api_protects_closed_orders_but_accepts_repeated_sync(): void
    {
        $user = $this->technician();
        $order = $this->order(['status' => 'completed', 'completed_at' => now(), 'assigned_user_id' => $user->id]);
        $item = $order->checklistItems()->create(['label' => 'Comprobar', 'is_required' => true, 'position' => 1, 'completed_at' => now()]);
        Sanctum::actingAs($user, ['*']);
        $url = '/api/mobile/v1/work-orders/'.$order->id.'/checklist/'.$item->id;
        $this->withHeader('Idempotency-Key', (string) str()->uuid())->patchJson($url, ['completed' => true])->assertOk();
        $this->withHeader('Idempotency-Key', (string) str()->uuid())->patchJson($url, ['completed' => false])->assertStatus(422)->assertJsonPath('message', __('This work order is closed and can no longer be changed.'));
        $this->assertNotNull($item->refresh()->completed_at);
    }

    public function test_filtering_a_month_stays_in_that_month(): void
    {
        $this->admin();
        $this->get('/operations/calendar?view=month&week=2026-12-15')->assertInertia(fn (Assert $p) => $p->where('range.start', '2026-11-30')->where('range.anchor', '2026-12-15'));
        $this->get('/operations/calendar?view=month&week=2026-12-15&kind=repair')->assertInertia(fn (Assert $p) => $p->where('range.end', '2027-01-03'));
    }

    public function test_upcoming_work_includes_every_kind(): void
    {
        $this->admin();
        $order = $this->order(['kind' => 'maintenance', 'scheduled_start' => now()->addDays(2), 'scheduled_end' => now()->addDays(2)->addHour()]);
        $this->get('/operations')->assertInertia(fn (Assert $p) => $p->where('upcoming.0.id', $order->id));
    }
}
