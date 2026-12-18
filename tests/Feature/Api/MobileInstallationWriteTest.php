<?php

namespace Tests\Feature\Api;

use App\Models\AssetRma;
use App\Models\Installation;
use App\Models\InstallationAsset;
use App\Models\Permission;
use App\Models\PermissionProfile;
use App\Models\ServiceTicket;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobileInstallationWriteTest extends TestCase
{
    use RefreshDatabase;

    private function installation(array $attributes = []): Installation
    {
        return Installation::create([
            'service_type' => 'solar',
            'status' => 'completed',
            'project_reference' => 'PRJ-2026-0042',
            'site_name' => 'Casa Escritura',
            'site_address_line_1' => 'Calle Sol',
            'site_street_number' => '4',
            'site_city' => 'Granada',
            'site_postal_code' => '18001',
            'site_country' => 'ES',
            ...$attributes,
        ]);
    }

    private function send(User $user, string $uri, array $body, ?string $key = null): TestResponse
    {
        Sanctum::actingAs($user, ['mobile']);

        return $this->withHeader('Idempotency-Key', $key ?? (string) Str::uuid())->postJson("/api/mobile/v1/{$uri}", $body);
    }

    private function asset(Installation $installation, array $attributes = []): InstallationAsset
    {
        return $installation->assets()->create([
            'asset_tag' => 'AST-'.Str::random(6), 'name' => 'Inversor', 'category' => 'inverter',
            'manufacturer' => 'Huawei', 'model' => 'SUN2000', 'serial_number' => 'HV-2240 01', 'status' => 'active',
            ...$attributes,
        ]);
    }

    private function assetBody(array $overrides = []): array
    {
        return [
            'client_uuid' => (string) Str::uuid(), 'category' => 'battery', 'manufacturer' => 'BYD',
            'model' => 'HVS 7.7', 'serial_number' => 'BYD-0001', 'commissioned_at' => now()->subHours(3)->toISOString(),
            'warranty_ends_on' => '2036-01-01', 'notes' => 'Montada en garaje', ...$overrides,
        ];
    }

    public function test_asset_registration_follows_access_and_permissions(): void
    {
        $installation = $this->installation();
        $this->send(User::factory()->create(['role' => 'commercial']), "installations/{$installation->id}/assets", $this->assetBody())->assertForbidden();

        $technician = User::factory()->create(['role' => 'technician']);
        $installation->update(['technician_user_id' => $technician->id]);
        $this->send($technician, "installations/{$installation->id}/assets", $this->assetBody())->assertCreated();

        $commercial = User::factory()->create(['role' => 'commercial']);
        $installation->update(['commercial_user_id' => $commercial->id]);
        $this->send($commercial, "installations/{$installation->id}/assets", $this->assetBody(['serial_number' => 'BYD-0002']))->assertCreated();

        $denied = User::factory()->create(['role' => 'technician', 'permission_profile_id' => PermissionProfile::where('slug', 'technician')->value('id')]);
        $denied->permissionOverrides()->attach(Permission::where('key', 'manage-installation-assets')->firstOrFail(), ['allowed' => false]);
        $installation->update(['technician_user_id' => $denied->id]);
        $this->send($denied, "installations/{$installation->id}/assets", $this->assetBody(['serial_number' => 'BYD-0003']))->assertForbidden();
        $this->assertDatabaseCount('installation_assets', 2);
    }

    public function test_asset_is_registered_idempotently_and_appears_in_the_sheet(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $installation = $this->installation();
        $order = WorkOrder::create(['installation_id' => $installation->id, 'number' => 'WO-'.Str::random(5), 'title' => 'Orden en curso']);
        $body = $this->assetBody(['work_order_id' => $order->id]);
        $key = (string) Str::uuid();

        $response = $this->send($admin, "installations/{$installation->id}/assets", $body, $key)
            ->assertCreated()
            ->assertJsonPath('data.client_uuid', $body['client_uuid'])
            ->assertJsonPath('data.name', 'BYD HVS 7.7')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.warranty_ends_on', '2036-01-01')
            ->assertJsonPath('data.open_rma', null);
        $this->send($admin, "installations/{$installation->id}/assets", $body, $key)
            ->assertCreated()
            ->assertHeader('Idempotency-Replayed', 'true')
            ->assertJsonPath('data.id', $response->json('data.id'));
        $this->send($admin, "installations/{$installation->id}/assets", $body)
            ->assertStatus(409)
            ->assertJsonPath('data.id', $response->json('data.id'));
        $this->assertDatabaseCount('installation_assets', 1);
        $this->assertDatabaseHas('asset_events', ['type' => 'commissioned', 'work_order_id' => $order->id, 'details' => 'Montada en garaje']);

        $this->getJson("/api/mobile/v1/installations/{$installation->id}")
            ->assertOk()
            ->assertJsonPath('data.assets.0.client_uuid', $body['client_uuid'])
            ->assertJsonPath('data.history.0.type', 'asset_event');
    }

    public function test_asset_validation_and_duplicate_serial(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $installation = $this->installation();
        $this->asset($installation);

        $this->send($admin, "installations/{$installation->id}/assets", ['client_uuid' => 'no'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['client_uuid', 'category', 'serial_number']);
        $this->send($admin, "installations/{$installation->id}/assets", $this->assetBody(['serial_number' => 'hv224001']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['serial_number']);
        $this->send($admin, "installations/{$installation->id}/assets", ['category' => 'x'])
            ->assertUnprocessable();
        $this->assertDatabaseCount('installation_assets', 1);

        $this->withHeaders(['Idempotency-Key' => ''])->postJson("/api/mobile/v1/installations/{$installation->id}/assets", $this->assetBody())
            ->assertUnprocessable();
    }

    public function test_asset_replacement(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $installation = $this->installation();
        $old = $this->asset($installation);
        $occurredAt = now()->subDay()->startOfSecond();
        $body = [
            'client_uuid' => (string) Str::uuid(), 'occurred_at' => $occurredAt->toISOString(), 'reason' => 'Avería de placa',
            'replacement' => ['manufacturer' => 'Huawei', 'model' => 'SUN2000-6KTL', 'serial_number' => 'HV-9999'],
        ];

        $this->send($admin, "installations/{$installation->id}/assets/{$old->id}/replace", $body)
            ->assertCreated()
            ->assertJsonPath('data.removed.id', $old->id)
            ->assertJsonPath('data.removed.status', 'replaced')
            ->assertJsonPath('data.removed.removed_at', $occurredAt->toISOString())
            ->assertJsonPath('data.replacement.client_uuid', $body['client_uuid'])
            ->assertJsonPath('data.replacement.category', 'inverter')
            ->assertJsonPath('data.replacement.serial_number', 'HV-9999');
        $this->assertDatabaseHas('asset_events', ['installation_asset_id' => $old->id, 'type' => 'replacement', 'details' => 'Avería de placa']);

        $this->send($admin, "installations/{$installation->id}/assets/{$old->id}/replace", [...$body, 'client_uuid' => (string) Str::uuid(), 'replacement' => ['serial_number' => 'HV-7777']])
            ->assertUnprocessable();
        $other = $this->installation(['project_reference' => 'PRJ-OTHER']);
        $this->send($admin, "installations/{$other->id}/assets/{$old->id}/replace", $body)->assertNotFound();
        $this->assertDatabaseCount('installation_assets', 2);
    }

    public function test_service_ticket_is_opened_like_the_web(): void
    {
        $technician = User::factory()->create(['role' => 'technician']);
        $installation = $this->installation(['technician_user_id' => $technician->id]);
        $asset = $this->asset($installation);
        $reportedAt = now()->subHours(2)->startOfSecond();
        $body = [
            'client_uuid' => (string) Str::uuid(), 'title' => 'Batería no carga', 'description' => 'Sin carga desde ayer',
            'kind' => 'incident', 'priority' => 'high', 'asset_id' => $asset->id, 'reported_at' => $reportedAt->toISOString(),
        ];
        $key = (string) Str::uuid();

        $response = $this->send($technician, "installations/{$installation->id}/service-tickets", $body, $key)
            ->assertCreated()
            ->assertJsonPath('data.client_uuid', $body['client_uuid'])
            ->assertJsonPath('data.kind', 'incident')
            ->assertJsonPath('data.priority', 'high')
            ->assertJsonPath('data.status', 'assigned');
        $this->assertMatchesRegularExpression('/^SAT-\d{4}-\d{5}$/', $response->json('data.number'));
        $this->assertNotNull($response->json('data.resolution_due_at'));
        $ticket = ServiceTicket::firstOrFail();
        $this->assertSame($technician->id, $ticket->assigned_user_id);
        $this->assertNotNull($ticket->work_order_id);
        $this->assertDatabaseHas('asset_events', ['installation_asset_id' => $asset->id, 'service_ticket_id' => $ticket->id, 'type' => 'fault', 'occurred_at' => $reportedAt->toDateTimeString()]);

        $this->send($technician, "installations/{$installation->id}/service-tickets", $body, $key)->assertCreated()->assertHeader('Idempotency-Replayed', 'true');
        $this->send($technician, "installations/{$installation->id}/service-tickets", $body)->assertStatus(409);
        $this->assertDatabaseCount('service_tickets', 1);

        $this->getJson("/api/mobile/v1/installations/{$installation->id}")
            ->assertOk()
            ->assertJsonPath('data.service_tickets.0.client_uuid', $body['client_uuid'])
            ->assertJsonPath('data.can_open_tickets', true)
            ->assertJsonPath('data.can_manage_assets', true)
            ->assertJsonPath('data.can_request_rma', true)
            ->assertJsonPath('data.options.ticket_kinds.0', ['value' => 'incident', 'label' => 'Incidencia'])
            ->assertJsonPath('data.options.asset_categories.0.value', 'inverter');
    }

    public function test_service_ticket_reuses_given_work_order_and_validates(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $installation = $this->installation();
        $order = WorkOrder::create(['installation_id' => $installation->id, 'number' => 'WO-'.Str::random(5), 'title' => 'Orden en curso']);
        $foreignAsset = $this->asset($this->installation(['project_reference' => 'PRJ-OTHER']));

        $this->send($admin, "installations/{$installation->id}/service-tickets", [
            'client_uuid' => (string) Str::uuid(), 'title' => 'Ruido', 'kind' => 'warranty', 'priority' => 'normal',
            'reported_at' => now()->toISOString(), 'work_order_id' => $order->id,
        ])->assertCreated();
        $this->assertSame($order->id, ServiceTicket::firstOrFail()->work_order_id);
        $this->assertDatabaseCount('work_orders', 1);

        $this->send($admin, "installations/{$installation->id}/service-tickets", [
            'client_uuid' => (string) Str::uuid(), 'title' => 'X', 'kind' => 'otro', 'priority' => 'max',
            'reported_at' => now()->addDay()->toISOString(), 'asset_id' => $foreignAsset->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['kind', 'priority', 'reported_at', 'asset_id']);

        $stranger = User::factory()->create(['role' => 'technician']);
        $this->send($stranger, "installations/{$installation->id}/service-tickets", [])->assertForbidden();
    }

    public function test_rma_is_requested_once(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $installation = $this->installation();
        $asset = $this->asset($installation);
        $reportedAt = now()->subHour()->startOfSecond();
        $body = ['client_uuid' => (string) Str::uuid(), 'reason' => 'No arranca', 'fault_description' => 'Error 2001', 'reported_at' => $reportedAt->toISOString()];

        $this->send($admin, "installations/{$installation->id}/assets/{$asset->id}/rma", $body)
            ->assertCreated()
            ->assertJsonPath('data.id', $asset->id)
            ->assertJsonPath('data.status', 'rma')
            ->assertJsonPath('data.open_rma.status', 'requested');
        $rma = AssetRma::firstOrFail();
        $this->assertSame("No arranca\n\nError 2001", $rma->reason);
        $this->assertSame($body['client_uuid'], $rma->client_uuid);
        $this->assertTrue($rma->requested_at->equalTo($reportedAt));

        $this->send($admin, "installations/{$installation->id}/assets/{$asset->id}/rma", [...$body, 'client_uuid' => (string) Str::uuid()])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Este activo ya tiene un RMA activo.');
        $this->send($admin, "installations/{$installation->id}/assets/{$asset->id}/rma", $body)->assertStatus(409);
        $this->assertDatabaseCount('asset_rmas', 1);

        $technician = User::factory()->create(['role' => 'technician']);
        $installation->update(['technician_user_id' => $technician->id]);
        $this->send($technician, "installations/{$installation->id}/assets/{$asset->id}/rma", [...$body, 'client_uuid' => (string) Str::uuid()])
            ->assertUnprocessable();
    }

    public function test_technician_profile_gets_the_asset_permission(): void
    {
        $technician = User::factory()->create(['role' => 'technician', 'permission_profile_id' => PermissionProfile::where('slug', 'technician')->value('id')]);
        $installation = $this->installation(['technician_user_id' => $technician->id]);
        $asset = $this->asset($installation);

        $this->assertTrue($technician->can('manage-installation-assets'));
        $this->assertFalse($technician->can('manage-installations'));
        $this->send($technician, "installations/{$installation->id}/assets/{$asset->id}/rma", ['client_uuid' => (string) Str::uuid(), 'reason' => 'No arranca', 'reported_at' => now()->toISOString()])
            ->assertCreated();
        $this->getJson("/api/mobile/v1/installations/{$installation->id}")
            ->assertJsonPath('data.can_manage_assets', true)
            ->assertJsonPath('data.can_request_rma', true);
    }
}
