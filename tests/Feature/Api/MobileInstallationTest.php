<?php

namespace Tests\Feature\Api;

use App\Ai\Agents\InstallationSnapshot;
use App\Jobs\GenerateInstallationBriefing;
use App\Models\AiGeneration;
use App\Models\AssetEvent;
use App\Models\AssetRma;
use App\Models\CrmActivity;
use App\Models\Installation;
use App\Models\InstallationAsset;
use App\Models\MaintenancePlan;
use App\Models\MonitoringAlert;
use App\Models\Permission;
use App\Models\Person;
use App\Models\ServiceCycleCommitment;
use App\Models\ServiceTicket;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Deye\DeyeCloudClient;
use App\Services\Huawei\FusionSolarClient;
use App\Services\Work\WorkOrderCrew;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class MobileInstallationTest extends TestCase
{
    use RefreshDatabase;

    private function mobileAs(User $user): self
    {
        Sanctum::actingAs($user, ['mobile']);

        return $this;
    }

    private function installation(array $attributes = []): Installation
    {
        return Installation::create([
            'service_type' => 'solar',
            'status' => 'completed',
            'project_reference' => 'PRJ-2026-0012',
            'site_name' => 'Casa Sol',
            'site_address_line_1' => 'Calle Sol',
            'site_street_number' => '4',
            'site_city' => 'Granada',
            'site_postal_code' => '18001',
            'site_country' => 'ES',
            ...$attributes,
        ]);
    }

    private function setPermission(User $user, string $key, bool $allowed): void
    {
        $user->permissionOverrides()->attach(Permission::where('key', $key)->firstOrFail(), ['allowed' => $allowed]);
    }

    private function sheet(User $user, Installation $installation): TestResponse
    {
        return $this->mobileAs($user)->getJson("/api/mobile/v1/installations/{$installation->id}");
    }

    public function test_the_whole_crew_of_the_order_opens_the_sheet(): void
    {
        $installation = $this->installation();
        $lead = User::factory()->create(['role' => 'technician']);
        $companion = User::factory()->create(['role' => 'technician']);
        $order = WorkOrder::create(['installation_id' => $installation->id, 'number' => 'WO-CREW', 'title' => 'Montaje', 'assigned_user_id' => $lead->id]);
        $this->sheet($companion, $installation)->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => 'admin']));
        app(WorkOrderCrew::class)->save($order, [['key' => "user:{$companion->id}", 'roles' => ['electrician']]], 'Prueba', auth()->id());
        $this->sheet($companion, $installation)->assertOk();
    }

    public function test_the_sheet_hides_contact_details_of_who_asked_not_to_be_contacted(): void
    {
        $customer = Person::forceCreate(['category' => 'customer', 'first_name' => 'Ana', 'phone' => '600111222', 'email' => 'ana@example.test', 'do_not_contact' => false]);
        $installation = $this->installation(['person_id' => $customer->id]);
        $admin = User::factory()->create(['role' => 'admin']);
        $this->sheet($admin, $installation)->assertOk()->assertJsonPath('data.customer.phone', '600111222')->assertJsonPath('data.customer.email', 'ana@example.test');

        $customer->forceFill(['do_not_contact' => true])->save();
        $this->sheet($admin, $installation)->assertOk()
            ->assertJsonPath('data.customer.name', 'Ana')
            ->assertJsonPath('data.customer.phone', null)
            ->assertJsonPath('data.customer.email', null);
    }

    public function test_access_is_granted_by_each_rule_and_denied_without_any(): void
    {
        $installation = $this->installation();
        $stranger = User::factory()->create(['role' => 'technician']);
        $this->sheet($stranger, $installation)->assertForbidden();

        $this->sheet(User::factory()->create(['role' => 'admin']), $installation)->assertOk();

        $technician = User::factory()->create(['role' => 'technician']);
        $installation->update(['technician_user_id' => $technician->id]);
        $this->sheet($technician, $installation)->assertOk();

        $commercial = User::factory()->create(['role' => 'commercial']);
        $installation->update(['commercial_user_id' => $commercial->id]);
        $this->sheet($commercial, $installation)->assertOk();

        $assignee = User::factory()->create(['role' => 'technician']);
        WorkOrder::create(['installation_id' => $installation->id, 'assigned_user_id' => $assignee->id, 'number' => 'WO-1', 'title' => 'Revisión']);
        $this->sheet($assignee, $installation)->assertOk();

        $activityOwner = User::factory()->create(['role' => 'technician']);
        CrmActivity::create(['installation_id' => $installation->id, 'assigned_user_id' => $activityOwner->id, 'type' => 'task', 'title' => 'Llamar', 'status' => 'pending', 'priority' => 'normal']);
        $this->sheet($activityOwner, $installation)->assertOk();

        $this->sheet($stranger, $installation)->assertForbidden();
    }

    public function test_work_order_from_an_unconfirmed_service_cycle_does_not_grant_access(): void
    {
        $installation = $this->installation();
        $technician = User::factory()->create(['role' => 'technician']);
        $order = WorkOrder::create(['installation_id' => $installation->id, 'assigned_user_id' => $technician->id, 'number' => 'WO-2', 'title' => 'Mantenimiento']);
        $plan = MaintenancePlan::create(['installation_id' => $installation->id, 'name' => 'Plan anual', 'version' => 1, 'service_level' => 'standard', 'coverage_type' => 'full', 'response_minutes' => 240, 'resolution_minutes' => 2880, 'interval_months' => 12, 'starts_on' => today(), 'next_due_on' => today(), 'is_active' => true]);
        $ticket = ServiceTicket::create(['installation_id' => $installation->id, 'maintenance_plan_id' => $plan->id, 'work_order_id' => $order->id, 'number' => 'SAT-1', 'kind' => 'maintenance', 'priority' => 'normal', 'status' => 'open', 'title' => 'Ciclo']);
        $commitment = ServiceCycleCommitment::create([
            'maintenance_plan_id' => $plan->id, 'maintenance_plan_version' => 1, 'service_ticket_id' => $ticket->id, 'work_order_id' => $order->id,
            'period_starts_on' => today(), 'period_ends_on' => today()->addMonths(12)->subDay(), 'status' => 'approved', 'schedule_status' => 'proposed',
            'planned_visits' => 1, 'planned_minutes' => 120, 'planned_travel_km' => 10, 'planned_revenue' => 300, 'planned_labor_cost' => 100,
            'planned_material_cost' => 20, 'planned_travel_cost' => 5, 'capacity_snapshot' => ['assigned_user_id' => $technician->id],
            'approval_note' => 'Ciclo aprobado.', 'approved_at' => now(),
        ]);

        $this->sheet($technician, $installation)->assertForbidden();

        $commitment->update(['schedule_status' => 'confirmed', 'schedule_confirmed_at' => now()]);
        $this->sheet($technician, $installation)->assertOk();
    }

    public function test_sheet_returns_the_installation_context(): void
    {
        $technician = User::factory()->create(['role' => 'technician', 'name' => 'Técnica Ruiz']);
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Ana', 'last_name' => 'López', 'phone' => '612345678', 'email' => 'ana@example.com', 'country' => 'Spain']);
        $installation = $this->installation([
            'person_id' => $customer->id,
            'technician_user_id' => $technician->id,
            'system_power_kw' => 6.6, 'panel_count' => 12, 'inverter_brand' => 'Huawei',
            'huawei_station_code' => 'NE=1', 'huawei_station_name' => 'Casa Sol', 'huawei_status' => 'healthy',
            'huawei_current_power_kw' => 3.2, 'huawei_today_energy_kwh' => 14.1, 'huawei_synced_at' => now(),
        ]);
        $installation->remoteStation()->create(['provider' => 'huawei', 'remote_identifier' => 'NE=1', 'name' => 'Casa Sol', 'connection_status' => 'online', 'discovered_at' => now(), 'last_seen_at' => now()]);
        MonitoringAlert::create(['installation_id' => $installation->id, 'provider' => 'huawei', 'status' => 'fault', 'message' => 'Inversor sin red', 'occurrences' => 3, 'started_at' => now()->subHour(), 'last_seen_at' => now()]);
        MonitoringAlert::create(['installation_id' => $installation->id, 'provider' => 'huawei', 'status' => 'fault', 'message' => 'Resuelta', 'occurrences' => 1, 'started_at' => now()->subDay(), 'last_seen_at' => now()->subDay(), 'resolved_at' => now()]);
        $inverter = InstallationAsset::create(['installation_id' => $installation->id, 'asset_tag' => 'INV-1', 'name' => 'Inversor', 'category' => 'inverter', 'status' => 'rma', 'warranty_starts_on' => '2025-01-01', 'warranty_ends_on' => '2035-01-01', 'service_count' => 2]);
        InstallationAsset::create(['installation_id' => $installation->id, 'asset_tag' => 'BAT-0', 'name' => 'Batería antigua', 'category' => 'battery', 'status' => 'removed', 'removed_at' => now()->subYear()]);
        AssetRma::create(['installation_asset_id' => $inverter->id, 'number' => 'RMA-1', 'status' => 'requested', 'reason' => 'Fallo', 'requested_at' => now()]);
        AssetEvent::create(['installation_asset_id' => $inverter->id, 'type' => 'serviced', 'summary' => 'Revisión anual', 'occurred_at' => now()->subDays(3)]);
        WorkOrder::create(['installation_id' => $installation->id, 'number' => 'WO-9', 'title' => 'Puesta en marcha', 'status' => 'completed', 'completed_at' => now()->subDays(10)]);
        WorkOrder::create(['installation_id' => $installation->id, 'number' => 'WO-10', 'title' => 'Abierta', 'status' => 'planned']);
        ServiceTicket::create(['installation_id' => $installation->id, 'number' => 'SAT-5', 'kind' => 'incident', 'priority' => 'high', 'status' => 'open', 'title' => 'No produce', 'resolution_due_at' => now()->addDay()]);
        ServiceTicket::create(['installation_id' => $installation->id, 'number' => 'SAT-4', 'kind' => 'incident', 'priority' => 'normal', 'status' => 'resolved', 'title' => 'Cerrada', 'resolved_at' => now()]);
        $installation->aiGenerations()->create(['user_id' => $technician->id, 'status' => 'completed', 'mode' => 'quick', 'structured_response' => ['summary' => 'Todo correcto'], 'completed_at' => now()]);
        $installation->aiGenerations()->create(['user_id' => $technician->id, 'status' => 'failed', 'mode' => 'quick']);

        $response = $this->sheet($technician, $installation)->assertOk();

        $response->assertJsonPath('data.project_reference', 'PRJ-2026-0012')
            ->assertJsonPath('data.address.line_1', 'Calle Sol')
            ->assertJsonPath('data.address.street_number', '4')
            ->assertJsonPath('data.customer.name', 'Ana López')
            ->assertJsonPath('data.technician.name', 'Técnica Ruiz')
            ->assertJsonPath('data.commercial', null)
            ->assertJsonPath('data.system', ['system_power_kw' => 6.6, 'panel_count' => 12, 'inverter_brand' => 'Huawei'])
            ->assertJsonPath('data.monitoring.provider', 'huawei')
            ->assertJsonPath('data.monitoring.current_power_kw', 3.2)
            ->assertJsonPath('data.monitoring.connection_status', 'online')
            ->assertJsonCount(1, 'data.alerts')
            ->assertJsonPath('data.alerts.0.message', 'Inversor sin red')
            ->assertJsonPath('data.assets.0.asset_tag', 'INV-1')
            ->assertJsonPath('data.assets.0.warranty_ends_on', '2035-01-01')
            ->assertJsonPath('data.assets.0.open_rma', ['number' => 'RMA-1', 'status' => 'requested'])
            ->assertJsonPath('data.assets.1.asset_tag', 'BAT-0')
            ->assertJsonPath('data.assets.1.open_rma', null)
            ->assertJsonCount(1, 'data.service_tickets')
            ->assertJsonPath('data.service_tickets.0.number', 'SAT-5')
            ->assertJsonCount(2, 'data.history')
            ->assertJsonPath('data.history.0.type', 'asset_event')
            ->assertJsonPath('data.history.1.type', 'work_order')
            ->assertJsonPath('data.history.1.title', 'WO-9 · Puesta en marcha')
            ->assertJsonPath('data.briefing.status', 'completed')
            ->assertJsonPath('data.briefing.result', ['summary' => 'Todo correcto'])
            ->assertJsonStructure(['data' => ['monitoring' => ['can_refresh', 'synced_at', 'last_seen_at'], 'can_request_briefing', 'updated_at', 'latitude', 'cadastral_reference']]);
    }

    public function test_sheet_omits_monitoring_without_a_station(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->sheet($admin, $this->installation())
            ->assertOk()
            ->assertJsonPath('data.monitoring', null)
            ->assertJsonPath('data.customer', null)
            ->assertJsonPath('data.briefing', null)
            ->assertJsonPath('data.system', []);
    }

    public function test_briefing_can_be_requested_and_polled(): void
    {
        Queue::fake();
        InstallationSnapshot::fake();
        $technician = User::factory()->create(['role' => 'technician']);
        $this->setPermission($technician, 'use-ai', true);
        $installation = $this->installation(['technician_user_id' => $technician->id]);

        $uuid = $this->mobileAs($technician)
            ->postJson("/api/mobile/v1/installations/{$installation->id}/briefing")
            ->assertAccepted()
            ->assertJsonPath('data.status', 'queued')
            ->assertJsonPath('data.mode', 'quick')
            ->json('data.uuid');
        Queue::assertPushed(GenerateInstallationBriefing::class);

        AiGeneration::where('uuid', $uuid)->update(['status' => 'processing', 'started_at' => now()]);
        $this->getJson("/api/mobile/v1/installations/{$installation->id}/briefing/{$uuid}")
            ->assertOk()
            ->assertJsonPath('data.status', 'running');
        $this->getJson("/api/mobile/v1/installations/{$installation->id}")
            ->assertOk()
            ->assertJsonPath('data.briefing.uuid', $uuid)
            ->assertJsonPath('data.briefing.status', 'running');

        AiGeneration::where('uuid', $uuid)->update(['status' => 'completed', 'structured_response' => ['summary' => 'Listo'], 'completed_at' => now()]);
        $this->getJson("/api/mobile/v1/installations/{$installation->id}/briefing/{$uuid}")
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.result.summary', 'Listo');

        $this->postJson("/api/mobile/v1/installations/{$installation->id}/briefing", ['mode' => 'operational'])
            ->assertAccepted()
            ->assertJsonPath('data.mode', 'operational');
    }

    public function test_briefing_requires_use_ai_and_installation_access(): void
    {
        Queue::fake();
        InstallationSnapshot::fake();
        $technician = User::factory()->create(['role' => 'technician']);
        $installation = $this->installation(['technician_user_id' => $technician->id]);
        $this->setPermission($technician, 'use-ai', false);

        $this->mobileAs($technician)->postJson("/api/mobile/v1/installations/{$installation->id}/briefing")->assertForbidden();
        $this->sheet($technician, $installation)->assertJsonPath('data.can_request_briefing', false);

        $outsider = User::factory()->create(['role' => 'technician']);
        $this->setPermission($outsider, 'use-ai', true);
        $this->mobileAs($outsider)->postJson("/api/mobile/v1/installations/{$installation->id}/briefing")->assertForbidden();

        $other = $this->installation(['project_reference' => 'PRJ-OTHER']);
        $foreign = $other->aiGenerations()->create(['user_id' => $outsider->id, 'status' => 'queued', 'mode' => 'quick']);
        $admin = User::factory()->create(['role' => 'admin']);
        $this->mobileAs($admin)->getJson("/api/mobile/v1/installations/{$installation->id}/briefing/{$foreign->uuid}")->assertNotFound();
        Queue::assertNothingPushed();
    }

    public function test_monitoring_refresh_syncs_the_station_provider(): void
    {
        $technician = User::factory()->create(['role' => 'technician']);
        $this->setPermission($technician, 'sync-installations', true);
        $installation = $this->installation(['technician_user_id' => $technician->id, 'deye_station_id' => '77', 'deye_status' => 'disconnected']);
        $deye = Mockery::mock(DeyeCloudClient::class);
        $deye->shouldReceive('sync')->once()->andReturnUsing(function (Installation $synced): void {
            $synced->update(['deye_status' => 'healthy', 'deye_current_power_kw' => 4.25, 'deye_synced_at' => now()]);
            MonitoringAlert::create(['installation_id' => $synced->id, 'provider' => 'deye', 'status' => 'fault', 'message' => 'Fallo de string', 'occurrences' => 1, 'started_at' => now(), 'last_seen_at' => now()]);
        });
        $this->app->instance(DeyeCloudClient::class, $deye);
        $huawei = Mockery::mock(FusionSolarClient::class);
        $huawei->shouldNotReceive('sync');
        $this->app->instance(FusionSolarClient::class, $huawei);

        $this->mobileAs($technician)
            ->postJson("/api/mobile/v1/installations/{$installation->id}/monitoring/refresh")
            ->assertOk()
            ->assertJsonPath('data.monitoring.provider', 'deye')
            ->assertJsonPath('data.monitoring.status', 'healthy')
            ->assertJsonPath('data.monitoring.current_power_kw', 4.25)
            ->assertJsonPath('data.alerts.0.message', 'Fallo de string');
    }

    public function test_monitoring_refresh_reports_provider_failures(): void
    {
        $technician = User::factory()->create(['role' => 'technician']);
        $this->setPermission($technician, 'sync-installations', true);
        $installation = $this->installation(['technician_user_id' => $technician->id, 'huawei_station_code' => 'NE=1']);
        $huawei = Mockery::mock(FusionSolarClient::class);
        $huawei->shouldReceive('sync')->once()->andThrow(new RuntimeException('FusionSolar error 407: access frequency is too high'));
        $huawei->shouldReceive('sync')->once()->andThrow(new RuntimeException('FusionSolar authentication failed.'));
        $this->app->instance(FusionSolarClient::class, $huawei);

        $this->mobileAs($technician)->postJson("/api/mobile/v1/installations/{$installation->id}/monitoring/refresh")->assertStatus(429)->assertJsonStructure(['message']);
        $this->postJson("/api/mobile/v1/installations/{$installation->id}/monitoring/refresh")->assertStatus(502)->assertJsonStructure(['message']);

        $withoutStation = $this->installation(['technician_user_id' => $technician->id, 'project_reference' => 'PRJ-NONE']);
        $this->postJson("/api/mobile/v1/installations/{$withoutStation->id}/monitoring/refresh")->assertUnprocessable();
    }

    public function test_monitoring_refresh_requires_sync_installations(): void
    {
        $technician = User::factory()->create(['role' => 'technician']);
        $this->setPermission($technician, 'sync-installations', false);
        $installation = $this->installation(['technician_user_id' => $technician->id, 'deye_station_id' => '77']);
        $deye = Mockery::mock(DeyeCloudClient::class);
        $deye->shouldNotReceive('sync');
        $this->app->instance(DeyeCloudClient::class, $deye);

        $this->mobileAs($technician)->postJson("/api/mobile/v1/installations/{$installation->id}/monitoring/refresh")->assertForbidden();
        $this->sheet($technician, $installation)->assertJsonPath('data.monitoring.can_refresh', false);
    }
}
