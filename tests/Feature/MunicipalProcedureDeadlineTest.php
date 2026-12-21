<?php

namespace Tests\Feature;

use App\Models\Installation;
use App\Models\MunicipalProcedure;
use App\Models\User;
use App\Notifications\ActionSummaryNotification;
use App\Services\MunicipalProcedures\MunicipalProcedureDeadlines;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MunicipalProcedureDeadlineTest extends TestCase
{
    use RefreshDatabase;

    private function procedure(string $type, array $attributes = [], array $installation = []): MunicipalProcedure
    {
        return Installation::create($installation + ['service_type' => 'solar', 'status' => 'active', 'site_address_line_1' => 'Calle Larios', 'site_city' => 'Málaga'])
            ->municipalProcedures()->create($attributes + ['municipality' => 'malaga', 'type' => $type, 'status' => 'draft', 'data' => []]);
    }

    private function deadline(MunicipalProcedure $procedure, string $today): ?array
    {
        return app(MunicipalProcedureDeadlines::class)->for($procedure, CarbonImmutable::parse($today));
    }

    public function test_requirement_deadline_becomes_critical_when_it_is_close_or_overdue(): void
    {
        $procedure = $this->procedure('works_declaration', ['status' => 'requirement', 'requirement_due_on' => '2026-12-27']);

        $this->assertSame('warning', $this->deadline($procedure, '2026-12-14')['severity']);
        $this->assertSame('critical', $this->deadline($procedure, '2026-12-24')['severity']);
        $this->assertSame(-1, $this->deadline($procedure, '2026-12-28')['days']);
        $procedure->status = 'submitted';
        $this->assertNull($this->deadline($procedure, '2026-12-28'));
    }

    public function test_ibi_deadline_is_31_january_of_the_next_year_that_can_be_claimed(): void
    {
        $procedure = $this->procedure('ibi_bonus', ['data' => ['installation_date' => '2026-05-10']]);

        $this->assertSame('neutral', $this->deadline($procedure, '2026-11-01')['severity']);
        $december = $this->deadline($procedure, '2026-12-20');
        $this->assertSame(['2027-01-31', 'warning'], [$december['date'], $december['severity']]);
        $this->assertSame('critical', $this->deadline($procedure, '2027-01-31')['severity']);
        $this->assertSame('2028-01-31', $this->deadline($procedure, '2027-02-01')['date']);
        $this->assertNull($this->deadline($procedure, '2029-02-01'));
    }

    public function test_icio_deadline_uses_real_dates_only(): void
    {
        $this->assertNull($this->deadline($this->procedure('icio_bonus'), '2026-12-14'));
        $this->assertSame('warning', $this->deadline($this->procedure('icio_bonus', [], ['scheduled_date' => '2026-12-20']), '2026-12-14')['severity']);
        $this->assertSame('critical', $this->deadline($this->procedure('icio_bonus', [], ['completed_date' => '2026-12-01']), '2026-12-14')['severity']);
    }

    public function test_overview_orders_by_deadline_and_filters(): void
    {
        $this->travelTo('2026-12-14 10:00:00');
        $user = User::factory()->create(['role' => 'admin']);
        $this->procedure('works_declaration', [], ['project_reference' => 'SIN-PLAZO']);
        $this->procedure('ibi_bonus', ['data' => ['installation_date' => '2026-05-10']], ['project_reference' => 'IBI']);
        $this->procedure('works_declaration', ['status' => 'requirement', 'requirement_due_on' => '2026-12-16'], ['project_reference' => 'URGENTE']);
        $this->procedure('works_declaration', ['status' => 'archived'], ['project_reference' => 'ARCHIVADO']);

        $this->actingAs($user)->get(route('municipal-procedures.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('municipal-procedures/index')
                ->has('procedures.data', 3)
                ->where('procedures.data.0.installation.reference', 'URGENTE')
                ->where('procedures.data.0.deadline.severity', 'critical')
                ->where('procedures.data.1.installation.reference', 'IBI')
                ->where('procedures.data.2.deadline', null)
                ->where('attentionCount', 1));
        $this->get(route('municipal-procedures.index', ['status' => 'attention']))->assertInertia(fn (Assert $page) => $page->has('procedures.data', 1));
        $this->get(route('municipal-procedures.index', ['status' => 'archived']))->assertInertia(fn (Assert $page) => $page->has('procedures.data', 1));
        $this->get(route('municipal-procedures.index', ['q' => 'ibi']))->assertInertia(fn (Assert $page) => $page->has('procedures.data', 1));
        $this->get(route('municipal-procedures.index', ['q' => 'úrgente']))->assertInertia(fn (Assert $page) => $page->has('procedures.data', 1)->where('procedures.data.0.installation.reference', 'URGENTE'));
    }

    public function test_action_center_and_daily_reminder_only_reach_managers(): void
    {
        Notification::fake();
        $this->travelTo('2026-12-14 10:00:00');
        $admin = User::factory()->create(['role' => 'admin']);
        $technician = User::factory()->create(['role' => 'technician']);
        $procedure = $this->procedure('works_declaration', ['status' => 'requirement', 'requirement_due_on' => '2026-12-16']);

        $groups = collect($this->actingAs($admin)->getJson(route('action-center'))->assertOk()->json('groups'));
        $this->assertContains('municipal-procedure-'.$procedure->id, $groups->flatMap(fn ($group) => $group['items'])->pluck('id'));

        $this->artisan('crm:send-reminders')->assertSuccessful();
        Notification::assertSentTo($admin, ActionSummaryNotification::class, fn ($notification) => $notification->toArray($admin)['category'] === 'municipal_procedures');
        Notification::assertNotSentTo($technician, ActionSummaryNotification::class, fn ($notification) => $notification->toArray($technician)['category'] === 'municipal_procedures');
    }
}
