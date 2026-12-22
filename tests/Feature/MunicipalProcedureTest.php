<?php

namespace Tests\Feature;

use App\Models\Installation;
use App\Models\MunicipalProcedure;
use App\Models\Person;
use App\Models\User;
use App\Services\MunicipalProcedures\MunicipalProcedureChecklist;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MunicipalProcedureTest extends TestCase
{
    use RefreshDatabase;

    private function installation(array $overrides = []): Installation
    {
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Ana', 'last_name' => 'Titular', 'tax_id' => '12345678Z']);

        return Installation::create($overrides + [
            'person_id' => $customer->id,
            'service_type' => 'solar',
            'status' => 'active',
            'project_reference' => 'MUN-1',
            'site_address_line_1' => 'Calle Larios',
            'site_street_number' => '1',
            'site_city' => 'Málaga',
            'site_postal_code' => '29005',
            'cadastral_reference' => '9872023VH5797S0001WX',
            'system_power_kw' => 4.5,
            'panel_count' => 10,
        ]);
    }

    private function manager(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function completeWorksData(): array
    {
        return ['data' => [
            'property_kind' => 'vivienda', 'soil_class' => 'urbano_no_atu',
            'protected_building' => false, 'heritage_environment' => false, 'archaeology_zone' => false, 'safo' => false,
            'works_description' => 'Instalación de 10 módulos fotovoltaicos sobre cubierta plana.',
            'pem_amount' => 5400, 'start_within_months' => 2, 'execution_months' => 1,
            'technician_name' => 'Técnica Competente', 'technician_registration' => 'COPITIMA 1234',
        ]];
    }

    public function test_page_lists_catalogue_and_detects_malaga(): void
    {
        $installation = $this->installation();

        $this->actingAs($this->manager())
            ->get(route('installations.municipal-procedures.index', $installation))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('installations/municipal-procedures')
                ->where('detectedMunicipality', 'malaga')
                ->has('municipalities.0.procedures', 3)
                ->where('canManage', true));
    }

    public function test_works_declaration_flows_from_draft_to_granted_with_registry_data(): void
    {
        $user = $this->manager();
        $installation = $this->installation();
        $this->actingAs($user)->post(route('installations.municipal-procedures.store', $installation), [
            'municipality' => 'malaga', 'type' => 'works_declaration',
        ])->assertRedirect();
        $procedure = MunicipalProcedure::sole();
        $this->assertSame('draft', $procedure->status);
        // Sin contestar las condiciones urbanísticas no se da por admisible la declaración.
        $title = collect(app(MunicipalProcedureChecklist::class)->for($procedure))->firstWhere('key', 'title');
        $this->assertSame('missing', $title['status']);

        // Sin datos no puede marcarse como lista.
        $this->patch(route('installations.municipal-procedures.transition', [$installation, $procedure]), ['action' => 'prepare'])
            ->assertSessionHasErrors('action');

        $this->patch(route('installations.municipal-procedures.update', [$installation, $procedure]), $this->completeWorksData())
            ->assertSessionHasNoErrors();
        $this->patch(route('installations.municipal-procedures.transition', [$installation, $procedure]), ['action' => 'prepare'])
            ->assertSessionHasNoErrors();
        $this->assertSame('ready', $procedure->fresh()->status);

        $this->patch(route('installations.municipal-procedures.transition', [$installation, $procedure]), ['action' => 'submit'])
            ->assertSessionHasErrors('registry_number');
        $this->patch(route('installations.municipal-procedures.transition', [$installation, $procedure]), [
            'action' => 'submit', 'registry_number' => 'GMU-2026-0001', 'submitted_on' => now()->toDateString(),
        ])->assertSessionHasNoErrors();
        $this->patch(route('installations.municipal-procedures.transition', [$installation, $procedure]), [
            'action' => 'grant', 'resolved_on' => now()->toDateString(),
        ])->assertSessionHasNoErrors();

        $procedure->refresh();
        $this->assertSame('granted', $procedure->status);
        $this->assertSame('GMU-2026-0001', $procedure->registry_number);
        $this->assertSame(['created', 'updated', 'prepare', 'submit', 'grant'], $procedure->events()->reorder('id')->pluck('type')->all());

        // Un trámite concedido no admite duplicado.
        $this->post(route('installations.municipal-procedures.store', $installation), ['municipality' => 'malaga', 'type' => 'works_declaration'])
            ->assertSessionHasErrors('type');
    }

    public function test_protected_building_requires_a_licence_and_blocks_the_declaration(): void
    {
        $user = $this->manager();
        $installation = $this->installation();
        $this->actingAs($user)->post(route('installations.municipal-procedures.store', $installation), ['municipality' => 'malaga', 'type' => 'works_declaration']);
        $procedure = MunicipalProcedure::sole();
        $data = $this->completeWorksData();
        $data['data']['protected_building'] = true;
        $this->patch(route('installations.municipal-procedures.update', [$installation, $procedure]), $data);

        $title = collect(app(MunicipalProcedureChecklist::class)->for($procedure->fresh()))->firstWhere('key', 'title');
        $this->assertSame('blocked', $title['status']);
        $this->patch(route('installations.municipal-procedures.transition', [$installation, $procedure]), ['action' => 'prepare'])
            ->assertSessionHasErrors('action');
    }

    public function test_icio_bonus_is_blocked_once_the_installation_is_finished(): void
    {
        $installation = $this->installation(['completed_date' => '2026-11-30']);
        $this->actingAs($this->manager())->post(route('installations.municipal-procedures.store', $installation), ['municipality' => 'malaga', 'type' => 'icio_bonus']);

        $deadline = collect(app(MunicipalProcedureChecklist::class)->for(MunicipalProcedure::sole()))->firstWhere('key', 'deadline');
        $this->assertSame('blocked', $deadline['status']);
    }

    public function test_ibi_years_follow_the_31_january_rule_and_three_year_limit(): void
    {
        $checklist = app(MunicipalProcedureChecklist::class);

        $this->assertSame([2027, 2028], $checklist->ibiYears('2025-06-01', CarbonImmutable::parse('2026-12-13'))['years']);
        $this->assertSame([2026, 2027, 2028], $checklist->ibiYears('2025-06-01', CarbonImmutable::parse('2026-01-20'))['years']);
        $this->assertSame([], $checklist->ibiYears('2020-06-01', CarbonImmutable::parse('2026-12-13'))['years']);
    }

    public function test_ibi_procedure_takes_installation_date_and_outside_malaga_is_blocked(): void
    {
        $installation = $this->installation(['completed_date' => '2026-10-01', 'site_city' => 'Marbella']);
        $this->actingAs($this->manager())->post(route('installations.municipal-procedures.store', $installation), ['municipality' => 'malaga', 'type' => 'ibi_bonus']);
        $procedure = MunicipalProcedure::sole();

        $this->assertSame('2026-10-01', $procedure->value('installation_date'));
        $municipality = collect(app(MunicipalProcedureChecklist::class)->for($procedure))->firstWhere('key', 'municipality');
        $this->assertSame('blocked', $municipality['status']);
    }

    public function test_pdf_is_generated_and_viewers_cannot_modify(): void
    {
        $installation = $this->installation();
        $this->actingAs($this->manager())->post(route('installations.municipal-procedures.store', $installation), ['municipality' => 'malaga', 'type' => 'works_declaration']);
        $procedure = MunicipalProcedure::sole();

        $response = $this->get(route('installations.municipal-procedures.pdf', [$installation, $procedure]));
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());

        $viewer = User::factory()->create(['role' => 'technician']);
        if ($viewer->can('manage-installations')) {
            $this->markTestSkipped('El rol técnico gestiona instalaciones en esta configuración.');
        }
        $this->actingAs($viewer)
            ->patch(route('installations.municipal-procedures.update', [$installation, $procedure]), $this->completeWorksData())
            ->assertForbidden();
    }

    public function test_procedure_of_another_installation_is_not_found(): void
    {
        $user = $this->manager();
        $first = $this->installation();
        $second = $this->installation(['project_reference' => 'MUN-2']);
        $this->actingAs($user)->post(route('installations.municipal-procedures.store', $first), ['municipality' => 'malaga', 'type' => 'icio_bonus']);

        $this->get(route('installations.municipal-procedures.pdf', [$second, MunicipalProcedure::sole()]))->assertNotFound();
    }
}
