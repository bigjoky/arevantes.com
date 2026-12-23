<?php

namespace Tests\Feature;

use App\Models\Installation;
use App\Models\InstallationAsset;
use App\Models\MaintenancePlan;
use App\Models\PermissionProfile;
use App\Models\ServiceTicket;
use App\Models\User;
use App\Support\WorkspaceNavigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AfterSalesSpaceTest extends TestCase
{
    use RefreshDatabase;

    private int $sequence = 0;

    public function test_incidents_are_paginated_filtered_and_counted_beyond_the_page(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $project = $this->project('ARV-UNO');
        $other = $this->project('ARV-DOS');
        for ($i = 0; $i < 16; $i++) {
            $this->ticket($project);
        }
        $late = $this->ticket($other, ['title' => 'Inversor parado', 'resolution_due_at' => now()->subHour(), 'first_responded_at' => now()]);
        $done = $this->ticket($other, ['status' => 'resolved', 'priority' => 'urgent', 'resolved_at' => now()]);

        $this->get('/after-sales')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('tickets', 15)->where('pagination.total', 18)->missing('pagination.data')
            ->where('counts.pending', 17)->where('counts.overdue', 1)->where('counts.unassigned', 17)->where('counts.resolved', 1)
            ->where('metrics.open', 17)->where('metrics.resolution_breaches', 1)->missing('installations'));
        $this->get('/after-sales?page=2')->assertInertia(fn (Assert $page) => $page->has('tickets', 3)->where('tickets.2.id', $done->id));
        $this->get('/after-sales?status=overdue')->assertInertia(fn (Assert $page) => $page->has('tickets', 1)->where('tickets.0.id', $late->id));
        $this->get('/after-sales?search=INVERSOR')->assertInertia(fn (Assert $page) => $page->has('tickets', 1));
        $this->get('/after-sales?search=arv-dos')->assertInertia(fn (Assert $page) => $page->has('tickets', 2));
        $this->get('/after-sales?ticket='.$late->id)->assertInertia(fn (Assert $page) => $page->has('tickets', 1));
        $this->get('/after-sales?installation='.$other->id)->assertInertia(fn (Assert $page) => $page->has('tickets', 2)->where('project.name', 'ARV-DOS'));
        $this->get('/after-sales?status=nope')->assertStatus(422);
    }

    public function test_averages_stay_unavailable_until_there_is_data(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->get('/after-sales')->assertInertia(fn (Assert $page) => $page
            ->where('metrics.total', 0)->where('metrics.average_first_response_minutes', null)
            ->where('metrics.average_resolution_minutes', null)->where('metrics.satisfaction', null));
        $ticket = $this->ticket($this->project('ARV-UNO'));
        $this->patch('/after-sales/tickets/'.$ticket->id, ['status' => 'resolved', 'resolution' => ''])->assertSessionHasErrors('resolution');
        $this->patch('/after-sales/tickets/'.$ticket->id, ['status' => 'resolved', 'resolution' => 'Cambiado', 'satisfaction_rating' => 4])->assertSessionHasNoErrors();
        $this->get('/after-sales')->assertInertia(fn (Assert $page) => $page->where('metrics.satisfaction', 4)->where('metrics.average_resolution_minutes', 0));
    }

    public function test_an_incident_can_be_created_without_technician(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        User::factory()->create(['role' => 'technician']);
        $this->post('/after-sales/tickets', ['installation_id' => $this->project('ARV-UNO')->id, 'assigned_user_id' => '', 'kind' => 'incident', 'priority' => 'normal', 'title' => 'Sin asignar'])->assertSessionHasNoErrors();
        $this->assertNull(ServiceTicket::sole()->assigned_user_id);
    }

    public function test_technicians_only_count_their_own_or_unassigned_records(): void
    {
        $technician = User::factory()->create(['role' => 'technician']);
        $other = User::factory()->create(['role' => 'technician']);
        $project = $this->project('ARV-UNO');
        foreach ([$technician->id, $other->id, null] as $assigned) {
            $this->ticket($project, ['assigned_user_id' => $assigned]);
            $this->plan($project, ['assigned_user_id' => $assigned]);
        }
        $this->actingAs($technician)->get('/after-sales')->assertInertia(fn (Assert $page) => $page->has('tickets', 2)->where('counts.total', 2)->where('metrics.total', 2));
        $this->get('/maintenance')->assertInertia(fn (Assert $page) => $page->has('plans', 2)->where('metrics.total', 2));
        $this->get('/contracts-services')->assertInertia(fn (Assert $page) => $page->has('plans', 2)->where('metrics.annual_recurring_value', null));
    }

    public function test_plans_contracts_and_equipment_have_their_own_states(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $project = $this->project('ARV-UNO');
        $due = $this->plan($project, ['next_due_on' => today()->subDay(), 'billing_amount' => 50, 'billing_frequency_months' => 3]);
        $renewal = $this->plan($project, ['contract_ends_on' => today()->addDays(10), 'renewal_notice_days' => 30]);
        $paused = $this->plan($project, ['is_active' => false, 'contract_ends_on' => today()->subDay()]);

        $this->get('/maintenance?status=due')->assertInertia(fn (Assert $page) => $page->has('plans', 1)->where('plans.0.id', $due->id)->where('counts.total', 3));
        $this->get('/contracts-services?status=renewal')->assertInertia(fn (Assert $page) => $page
            ->has('plans', 1)->where('plans.0.id', $renewal->id)->where('metrics.renewals_due', 1)->where('metrics.annual_recurring_value', 200));
        $this->get('/contracts-services?status=expired')->assertInertia(fn (Assert $page) => $page->has('plans', 1)->where('plans.0.id', $paused->id));

        foreach ([today()->addDays(30), today()->subDay(), null] as $index => $ends) {
            InstallationAsset::create(['installation_id' => $project->id, 'asset_tag' => 'EQ-'.$index, 'name' => 'Inversor '.$index, 'category' => 'inverter', 'status' => 'active', 'warranty_ends_on' => $ends]);
        }
        $this->get('/assets')->assertInertia(fn (Assert $page) => $page->has('equipment', 3)->has('warranties', 0)
            ->where('counts.expiring', 1)->where('counts.expired', 1)->where('counts.undated', 1));
        $this->get('/assets?status=expired')->assertInertia(fn (Assert $page) => $page->has('equipment', 1)->where('equipment.0.asset_tag', 'EQ-1'));
        $this->get('/assets?view=warranties')->assertInertia(fn (Assert $page) => $page->has('equipment', 0)->has('warranties', 0));
        $this->get('/quality/service')->assertInertia(fn (Assert $page) => $page->where('view', 'deviations')->where('pagination.total', 0));
        $this->get('/quality/service?view=plans&status=draft')->assertInertia(fn (Assert $page) => $page->where('view', 'plans')->where('pagination.total', 0));
        $this->get('/quality/service?view=plans&status=dismissed')->assertSessionHasErrors('status');
    }

    public function test_former_addresses_and_the_improvements_tool_remain_reachable(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get('/after-sales?view=installations&project=1')->assertRedirect(route('maintenance.index', ['view' => 'installations', 'project' => 1]));
        $this->get('/after-sales?plan=7')->assertRedirect(route('maintenance.index', ['plan' => 7]));

        $links = fn (User $user) => collect(app(WorkspaceNavigation::class)->for($user))
            ->flatMap(fn ($module) => $module['children'] ?? [])->flatMap(fn ($section) => $section['links'])->pluck('href');
        $this->assertNotContains('/improvement-decisions', $links($admin));
        $this->assertContains('/improvement-decisions', collect(app(WorkspaceNavigation::class)->availableLinks($admin))->pluck('href'));
        // Purchasing decides on its proposals without access to after-sales.
        $this->assertContains('/improvement-decisions', $links(User::factory()->create(['role' => 'commercial', 'permission_profile_id' => PermissionProfile::where('slug', 'purchasing')->firstOrFail()->id])));
    }

    private function project(string $reference): Installation
    {
        return Installation::create(['project_reference' => $reference, 'site_name' => 'Obra '.$reference, 'site_address_line_1' => 'Calle Mayor 1', 'site_city' => 'Madrid', 'site_country' => 'ES', 'service_type' => 'solar', 'status' => 'completed']);
    }

    private function ticket(Installation $project, array $data = []): ServiceTicket
    {
        return ServiceTicket::create(['installation_id' => $project->id, 'number' => 'SAT-'.++$this->sequence, 'kind' => 'incident', 'priority' => 'normal', 'status' => 'open', 'title' => 'Aviso', ...$data]);
    }

    private function plan(Installation $project, array $data = []): MaintenancePlan
    {
        return MaintenancePlan::create(['installation_id' => $project->id, 'name' => 'Plan '.++$this->sequence, 'interval_months' => 12, 'starts_on' => today(), 'next_due_on' => today()->addMonth(), 'is_active' => true, ...$data]);
    }
}
