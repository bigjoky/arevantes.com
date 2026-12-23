<?php

namespace Tests\Feature;

use App\Models\AssetRma;
use App\Models\FieldServiceProfile;
use App\Models\Installation;
use App\Models\InstallationAsset;
use App\Models\MaintenancePlan;
use App\Models\ServiceTicket;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\AfterSales\ServiceWorkGenerator;
use App\Services\Work\TechnicianSchedule;
use App\Services\Work\WorkOrderFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class FieldServiceOperationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_assignment_checks_skills_zone_and_daily_capacity_before_planning(): void
    {
        $technician = User::factory()->create(['role' => 'technician']);
        FieldServiceProfile::create(['weekly_schedule' => array_fill(1, 7, [['start' => '00:00', 'end' => '24:00']]),
            'user_id' => $technician->id,
            'daily_capacity_minutes' => 120,
            'service_zones' => ['28001'],
            'skills' => ['solar'],
            'is_available' => true,
        ]);

        $this->expectException(ValidationException::class);
        app(TechnicianSchedule::class)->assertAvailable(
            $technician->id,
            '2026-08-10 08:00:00',
            '2026-08-10 11:00:00',
            null,
            ['ev_charger'],
            '08001',
        );
    }

    public function test_assignment_checks_technician_qualifications_even_when_work_is_not_scheduled_yet(): void
    {
        $technician = User::factory()->create(['role' => 'technician']);
        FieldServiceProfile::create(['weekly_schedule' => array_fill(1, 7, [['start' => '00:00', 'end' => '24:00']]),
            'user_id' => $technician->id,
            'daily_capacity_minutes' => 480,
            'service_zones' => ['28001'],
            'skills' => ['solar'],
            'is_available' => true,
        ]);

        $this->expectException(ValidationException::class);
        app(TechnicianSchedule::class)->assertAvailable(
            $technician->id,
            null,
            null,
            null,
            ['ev_charger'],
            '28001',
        );
    }

    public function test_field_service_profiles_and_templates_can_be_configured(): void
    {
        $commercial = User::factory()->create(['role' => 'commercial']);
        $technician = User::factory()->create(['role' => 'technician']);
        FieldServiceProfile::create(['user_id' => $technician->id, 'weekly_schedule' => array_fill(1, 7, [['start' => '00:00', 'end' => '24:00']]), 'daily_capacity_minutes' => 1440, 'is_available' => true]);

        $this->actingAs($commercial)->get(route('field-service.index'))->assertOk();
        $this->put(route('field-service.profiles.update', $technician), [
            'daily_capacity_minutes' => 420,
            'max_travel_km' => 100,
            'home_postal_code' => '28001',
            'service_zones' => ['Madrid centro'],
            'skills' => ['solar', 'commissioning'],
            'is_available' => true,
        ])->assertRedirect();
        $this->post(route('work-order-templates.store'), [
            'name' => 'Solar commissioning',
            'kind' => 'commissioning',
            'title' => 'Commission solar installation',
            'estimated_duration_minutes' => 180,
            'required_skills' => ['solar', 'commissioning'],
            'checklist' => [
                ['label' => 'Verify protections', 'is_required' => true],
                ['label' => 'Capture production evidence', 'is_required' => true],
            ],
        ])->assertRedirect();

        $this->assertDatabaseHas('field_service_profiles', [
            'user_id' => $technician->id,
            'daily_capacity_minutes' => 420,
        ]);
        $this->assertDatabaseHas('work_order_templates', [
            'name' => 'Solar commissioning',
            'estimated_duration_minutes' => 180,
        ]);
    }

    public function test_planning_flags_excessive_travel_between_consecutive_jobs(): void
    {
        $technician = User::factory()->create(['role' => 'technician']);
        FieldServiceProfile::create(['weekly_schedule' => array_fill(1, 7, [['start' => '00:00', 'end' => '24:00']]),
            'user_id' => $technician->id,
            'daily_capacity_minutes' => 480,
            'max_travel_km' => 10,
            'skills' => [],
            'service_zones' => [],
            'is_available' => true,
        ]);
        $firstInstallation = $this->installation();
        $firstInstallation->update(['site_latitude' => 40.4168, 'site_longitude' => -3.7038]);
        $secondInstallation = $this->installation();
        $secondInstallation->update(['site_latitude' => 41.3874, 'site_longitude' => 2.1686]);
        $factory = app(WorkOrderFactory::class);
        $first = $factory->create([
            'installation_id' => $firstInstallation->id,
            'assigned_user_id' => $technician->id,
            'title' => 'Madrid visit',
            'kind' => 'maintenance',
            'scheduled_start' => '2026-08-10 08:00:00',
            'scheduled_end' => '2026-08-10 09:00:00',
        ]);
        $second = $factory->create([
            'installation_id' => $secondInstallation->id,
            'assigned_user_id' => $technician->id,
            'title' => 'Barcelona visit',
            'kind' => 'maintenance',
            'scheduled_start' => '2026-08-10 10:00:00',
            'scheduled_end' => '2026-08-10 11:00:00',
        ]);
        $orders = WorkOrder::with('installation')->whereKey([$first->id, $second->id])->get();

        $issues = app(TechnicianSchedule::class)->planningIssues($orders);

        $this->assertSame('travel', collect($issues[$first->id])->firstWhere('type', 'travel')['type']);
        $this->assertSame('travel', collect($issues[$second->id])->firstWhere('type', 'travel')['type']);
    }

    public function test_bulk_rescheduling_requires_a_reason_and_keeps_an_audit_trail(): void
    {
        $commercial = User::factory()->create(['role' => 'admin']);
        $installation = $this->installation();
        $installation->update(['status' => 'approved']);
        $order = app(WorkOrderFactory::class)->create([
            'installation_id' => $installation->id,
            'title' => 'Commissioning',
            'kind' => 'commissioning',
            'scheduled_start' => '2026-08-10 08:00:00',
            'scheduled_end' => '2026-08-10 10:00:00',
        ], $commercial->id);

        $this->actingAs($commercial)->patch(route('work-orders.bulk-reschedule'), [
            'reason' => 'Customer requested a new date',
            'items' => [[
                'work_order_id' => $order->id,
                'scheduled_start' => '2026-08-12 08:00:00',
                'scheduled_end' => '2026-08-12 10:00:00',
            ]],
        ])->assertRedirect();

        $this->assertSame('2026-08-12', $order->refresh()->scheduled_start->toDateString());
        $this->assertDatabaseHas('work_order_reschedules', [
            'work_order_id' => $order->id,
            'reason' => 'Customer requested a new date',
        ]);
    }

    public function test_bulk_rescheduling_is_atomic_when_a_later_assignment_conflicts(): void
    {
        $commercial = User::factory()->create(['role' => 'admin']);
        $technician = User::factory()->create(['role' => 'technician']);
        FieldServiceProfile::create(['weekly_schedule' => array_fill(1, 7, [['start' => '00:00', 'end' => '24:00']]),
            'user_id' => $technician->id,
            'daily_capacity_minutes' => 480,
            'service_zones' => [],
            'skills' => [],
            'is_available' => true,
        ]);
        $installation = $this->installation();
        $factory = app(WorkOrderFactory::class);
        $first = $factory->create([
            'installation_id' => $installation->id,
            'assigned_user_id' => $technician->id,
            'title' => 'First visit',
            'kind' => 'maintenance',
            'scheduled_start' => '2026-08-10 08:00:00',
            'scheduled_end' => '2026-08-10 09:00:00',
        ], $commercial->id);
        $second = $factory->create([
            'installation_id' => $installation->id,
            'assigned_user_id' => $technician->id,
            'title' => 'Second visit',
            'kind' => 'maintenance',
            'scheduled_start' => '2026-08-10 09:00:00',
            'scheduled_end' => '2026-08-10 10:00:00',
        ], $commercial->id);
        $factory->create([
            'installation_id' => $installation->id,
            'assigned_user_id' => $technician->id,
            'title' => 'Existing visit',
            'kind' => 'maintenance',
            'scheduled_start' => '2026-08-10 13:00:00',
            'scheduled_end' => '2026-08-10 15:00:00',
        ], $commercial->id);

        $this->actingAs($commercial)->patch(route('work-orders.bulk-reschedule'), [
            'reason' => 'Rebalance the day',
            'items' => [
                [
                    'work_order_id' => $first->id,
                    'assigned_user_id' => $technician->id,
                    'scheduled_start' => '2026-08-10 10:00:00',
                    'scheduled_end' => '2026-08-10 11:00:00',
                ],
                [
                    'work_order_id' => $second->id,
                    'assigned_user_id' => $technician->id,
                    'scheduled_start' => '2026-08-10 13:30:00',
                    'scheduled_end' => '2026-08-10 14:30:00',
                ],
            ],
        ])->assertSessionHasErrors('scheduled_start');

        $this->assertSame('2026-08-10 08:00:00', $first->refresh()->scheduled_start->format('Y-m-d H:i:s'));
        $this->assertSame('2026-08-10 09:00:00', $second->refresh()->scheduled_start->format('Y-m-d H:i:s'));
        $this->assertDatabaseCount('work_order_reschedules', 0);
    }

    public function test_assets_keep_the_complete_replacement_trace(): void
    {
        $commercial = User::factory()->create(['role' => 'commercial']);
        $installation = $this->installation();
        $installation->update(['commercial_user_id' => $commercial->id]);
        $asset = InstallationAsset::create([
            'installation_id' => $installation->id,
            'asset_tag' => 'AST-OLD',
            'name' => 'Main inverter',
            'category' => 'inverter',
            'serial_number' => 'OLD-001',
            'status' => 'active',
        ]);

        $this->actingAs($commercial)->post(route('installations.assets.replace', [$installation, $asset]), [
            'asset_tag' => 'AST-NEW',
            'name' => 'Main inverter',
            'category' => 'inverter',
            'serial_number' => 'NEW-001',
            'status' => 'active',
            'commissioned_at' => '2026-08-06 12:00:00',
        ])->assertRedirect();

        $replacement = InstallationAsset::where('asset_tag', 'AST-NEW')->firstOrFail();
        $this->assertSame('replaced', $asset->refresh()->status);
        $this->assertSame($replacement->id, $asset->replaced_by_asset_id);
        $this->assertTrue($asset->events()->where('type', 'replacement')->exists());
        $this->assertTrue($replacement->events()->where('type', 'commissioned')->exists());
    }

    public function test_an_asset_rma_is_numbered_linked_and_added_to_the_technical_history(): void
    {
        $commercial = User::factory()->create(['role' => 'commercial']);
        $installation = $this->installation();
        $installation->update(['commercial_user_id' => $commercial->id]);
        $asset = InstallationAsset::create([
            'installation_id' => $installation->id,
            'asset_tag' => 'AST-RMA-001',
            'name' => 'Main inverter',
            'category' => 'inverter',
            'status' => 'active',
        ]);

        $this->actingAs($commercial)->post(route('installations.assets.rmas.store', [$installation, $asset]), [
            'provider' => 'Solar Manufacturer',
            'external_reference' => 'EXT-7788',
            'reason' => 'The inverter shuts down under load.',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $rma = AssetRma::firstOrFail();
        $this->assertSame('RMA-'.now()->format('Y').'-00001', $rma->number);
        $this->assertSame('requested', $rma->status);
        $this->assertSame($commercial->id, $rma->opened_by);
        $this->assertSame('rma', $asset->refresh()->status);
        $this->assertTrue($asset->events()->where('type', 'rma')->where('summary', 'like', "%{$rma->number}%")->exists());

        $this->actingAs($commercial)->post(route('installations.assets.rmas.store', [$installation, $asset]), [
            'reason' => 'Duplicated request.',
        ])->assertStatus(422);

        $this->assertDatabaseCount('asset_rmas', 1);
    }

    public function test_an_rma_follows_its_workflow_and_restores_the_asset_when_resolved(): void
    {
        $commercial = User::factory()->create(['role' => 'commercial']);
        $installation = $this->installation();
        $installation->update(['commercial_user_id' => $commercial->id]);
        $asset = InstallationAsset::create([
            'installation_id' => $installation->id,
            'asset_tag' => 'AST-RMA-002',
            'name' => 'EV charger',
            'category' => 'charger',
            'status' => 'rma',
        ]);
        $rma = AssetRma::create([
            'installation_asset_id' => $asset->id,
            'opened_by' => $commercial->id,
            'number' => 'RMA-2026-00002',
            'status' => 'requested',
            'reason' => 'Connector failure.',
            'requested_at' => now(),
        ]);

        $url = fn () => route('installations.assets.rmas.update', [$installation, $asset, $rma]);
        $this->actingAs($commercial)->patch($url(), ['status' => 'shipped'])
            ->assertStatus(422);
        $this->assertSame('requested', $rma->refresh()->status);

        foreach (['approved', 'shipped', 'received'] as $status) {
            $this->actingAs($commercial)->patch($url(), ['status' => $status])
                ->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->assertNotNull($rma->refresh()->shipped_at);

        $this->actingAs($commercial)->patch($url(), [
            'status' => 'resolved',
            'resolution' => 'Replacement unit received and commissioned.',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('resolved', $rma->refresh()->status);
        $this->assertNotNull($rma->resolved_at);
        $this->assertSame($commercial->id, $rma->closed_by);
        $this->assertSame('active', $asset->refresh()->status);
        $this->assertSame(4, $asset->events()->where('type', 'rma')->count());
    }

    public function test_due_maintenance_generates_the_ticket_and_required_work_order(): void
    {
        $technician = User::factory()->create(['role' => 'technician']);
        FieldServiceProfile::create(['user_id' => $technician->id, 'weekly_schedule' => array_fill(1, 7, [['start' => '00:00', 'end' => '24:00']]), 'daily_capacity_minutes' => 1440, 'is_available' => true]);
        $installation = $this->installation();
        $plan = MaintenancePlan::create([
            'installation_id' => $installation->id,
            'assigned_user_id' => $technician->id,
            'name' => 'Quarterly inspection',
            'interval_months' => 3,
            'lead_days' => 14,
            'starts_on' => today(),
            'next_due_on' => today()->addDays(7),
            'is_active' => true,
            'generate_work_order' => true,
        ]);

        $this->assertSame(1, app(ServiceWorkGenerator::class)->generateDueMaintenance());
        $ticket = ServiceTicket::where('maintenance_plan_id', $plan->id)->firstOrFail();
        $this->assertSame(1, $ticket->maintenance_plan_version);
        $order = WorkOrder::findOrFail($ticket->work_order_id);
        $this->assertSame('maintenance', $order->kind);
        $this->assertSame($technician->id, $order->assigned_user_id);
        $this->assertGreaterThan(0, $order->checklistItems()->where('is_required', true)->count());
    }

    private function installation(): Installation
    {
        return Installation::create([
            'service_type' => 'solar',
            'status' => 'completed',
            'site_address_line_1' => 'Calle Técnica 1',
            'site_postal_code' => '28001',
        ]);
    }
}
