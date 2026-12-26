<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Installation;
use App\Models\Opportunity;
use App\Models\Person;
use App\Models\SupplyPoint;
use App\Models\User;
use App\Services\Energy\SupplyPointSummary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SupplyPointTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-26 12:00:00');
    }

    private function customer(string $name = 'Ana', ?User $owner = null): Person
    {
        $person = Person::create(['category' => 'customer', 'first_name' => $name]);
        $person->forceFill(['owner_user_id' => $owner?->id])->save();

        return $person;
    }

    private function cups(int $number = 1): string
    {
        $digits = str_pad((string) $number, 16, '0', STR_PAD_LEFT);
        $rest = (int) $digits % 529;
        $letters = 'TRWAGMYFPDXBNJZSQVHLCKE';

        return 'ES'.$digits.$letters[intdiv($rest, 23)].$letters[$rest % 23];
    }

    private function opportunity(Person $person, User $owner, string $code = 'OP-1'): Opportunity
    {
        return Opportunity::create(['person_id' => $person->id, 'owner_user_id' => $owner->id, 'code' => $code, 'title' => 'Solar', 'stage' => 'qualified', 'probability' => 30, 'estimated_value' => 100]);
    }

    public function test_commercial_registers_a_supply_from_the_opportunity(): void
    {
        $user = User::factory()->create(['role' => 'commercial']);
        $person = $this->customer('Ana', $user);
        $opportunity = $this->opportunity($person, $user);

        $this->actingAs($user)->post(route('people.supply-points.store', $person), [
            'name' => 'Vivienda', 'cups' => strtolower(chunk_split($this->cups(), 4, ' ')), 'access_tariff' => '2.0TD',
            'contracted_power_kw' => ['P1' => '4.6', 'P2' => '3.45', 'P5' => '9'], 'data_source' => 'invoice', 'data_verified_on' => '2026-12-01',
            'opportunity_id' => $opportunity->id,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $point = SupplyPoint::sole();
        $this->assertSame($this->cups(), $point->cups);
        $this->assertSame(['P1' => 4.6, 'P2' => 3.45], $point->contracted_power_kw);
        $this->assertNull($point->electrical_phase);
        $this->get(route('opportunities.show', $opportunity))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('supplies.points', 1)->where('supplies.points.0.linked', true)->where('supplies.points.0.consumption', null));
        $this->get(route('people.show', ['person' => $person, 'tab' => 'supplies']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('customerWorkspace.supplies.points.0.name', 'Vivienda')->where('customerWorkspace.supplies.points.0.linked', false));

        $this->patch(route('opportunities.supply-points.link', [$opportunity, $point]), ['linked' => false])->assertRedirect();
        $this->assertDatabaseCount('opportunity_supply_point', 0);
        $audit = AuditLog::where('auditable_type', $point->getMorphClass())->where('event', 'created')->sole();
        $this->assertSame('[REDACTED]', $audit->new_values['cups']);
    }

    public function test_another_commercial_cannot_reach_the_supply_or_its_documents(): void
    {
        Storage::fake(config('filesystems.private'));
        $owner = User::factory()->create(['role' => 'commercial']);
        $other = User::factory()->create(['role' => 'commercial']);
        $person = $this->customer('Ana', $owner);
        $foreign = $this->customer('Eva', $other);
        $point = SupplyPoint::create(['person_id' => $person->id, 'name' => 'Vivienda']);
        $foreignOpportunity = $this->opportunity($foreign, $other);

        $this->actingAs($owner)->post(route('people.supply-points.documents.store', [$person, $point]), ['kind' => 'invoice', 'file' => UploadedFile::fake()->image('factura.png')])->assertSessionHasNoErrors();
        $document = $point->documents()->sole();
        Storage::disk(config('filesystems.private'))->assertExists($document->path);
        $this->get(route('people.supply-points.documents.download', [$person, $point, $document]))->assertOk()->assertDownload('factura.png');
        // Una oportunidad ajena no admite el suministro.
        $this->post(route('people.supply-points.store', $person), ['name' => 'Otro', 'opportunity_id' => $foreignOpportunity->id])->assertNotFound();

        $this->actingAs($other);
        $this->post(route('people.supply-points.store', $person), ['name' => 'X'])->assertForbidden();
        $this->put(route('people.supply-points.update', [$person, $point]), ['name' => 'X'])->assertForbidden();
        $this->get(route('people.supply-points.documents.download', [$person, $point, $document]))->assertForbidden();
        // Ni entrando por un cliente propio.
        $this->put(route('people.supply-points.update', [$foreign, $point]), ['name' => 'X'])->assertNotFound();
        $this->get(route('people.supply-points.documents.download', [$foreign, $point, $document]))->assertNotFound();
        $this->post(route('people.supply-points.consumptions.store', [$foreign, $point]), [])->assertNotFound();
        $this->patch(route('opportunities.supply-points.link', [$foreignOpportunity, $point]), ['linked' => true])->assertNotFound();
        $this->assertSame('Vivienda', $point->fresh()->name);
    }

    public function test_a_cups_has_one_current_holder_and_keeps_the_previous_one(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $previous = $this->customer('Anterior');
        $next = $this->customer('Nueva');
        $point = SupplyPoint::create(['person_id' => $previous->id, 'name' => 'Piso', 'cups' => $this->cups()]);

        $this->post(route('people.supply-points.store', $next), ['name' => 'Piso', 'cups' => 'ES0000'])->assertSessionHasErrors('cups');
        // El punto frontera no lo convierte en otro suministro.
        $this->post(route('people.supply-points.store', $next), ['name' => 'Piso', 'cups' => $this->cups().'0F'])->assertSessionHasErrors('cups');
        $this->put(route('people.supply-points.update', [$previous, $point]), ['name' => 'Piso', 'cups' => $this->cups(), 'holder_until' => '2026-11-30'])->assertSessionHasNoErrors();
        $this->post(route('people.supply-points.store', $next), ['name' => 'Piso', 'cups' => $this->cups(), 'holder_from' => '2026-12-01'])->assertSessionHasNoErrors();
        $this->assertSame(2, SupplyPoint::where('cups', $this->cups())->count());
        $this->put(route('people.supply-points.update', [$previous, $point]), ['name' => 'Piso', 'cups' => $this->cups()])->assertSessionHasErrors('cups');
    }

    public function test_phases_need_evidence(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $person = $this->customer();
        $this->post(route('people.supply-points.store', $person), ['name' => 'Nave', 'electrical_phase' => 'three_phase'])->assertSessionHasErrors(['phase_source', 'phase_verified_on']);
        $this->post(route('people.supply-points.store', $person), ['name' => 'Nave', 'electrical_phase' => 'three_phase', 'phase_source' => 'invoice', 'phase_verified_on' => '2026-12-01'])->assertSessionHasErrors('phase_source');
        $this->assertDatabaseCount('supply_points', 0);
    }

    public function test_consumption_is_partial_until_twelve_months_are_covered(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $person = $this->customer();
        $point = SupplyPoint::create(['person_id' => $person->id, 'name' => 'Vivienda']);
        $add = fn (string $from, string $to, float $kwh) => $this->post(route('people.supply-points.consumptions.store', [$person, $point]), ['starts_on' => $from, 'ends_on' => $to, 'kwh' => $kwh, 'source' => 'invoice']);
        $summary = fn () => app(SupplyPointSummary::class)->consumption($point->consumptions()->get());

        $add('2026-11-01', '2026-11-10', 100)->assertSessionHasNoErrors();
        $this->assertNull($summary()['annual_estimate_kwh']);
        $add('2026-11-11', '2026-11-30', 200)->assertSessionHasNoErrors();
        $this->assertSame([300.0, 30, 365, false, 3650.0], array_values(array_intersect_key($summary(), array_flip(['kwh', 'covered_days', 'window_days', 'complete', 'annual_estimate_kwh']))));
        $add('2026-11-30', '2026-12-05', 50)->assertSessionHasErrors('starts_on');
        $add('2026-12-01', '2026-12-31', 50)->assertSessionHasErrors('ends_on');

        // 730 días a 10 kWh, de los que solo entran los 335 de la ventana.
        $add('2024-11-01', '2026-10-31', 7300)->assertSessionHasNoErrors();
        $result = $summary();
        $this->assertTrue($result['complete']);
        $this->assertTrue($result['prorated']);
        $this->assertSame(3650.0, $result['kwh']);
        $this->assertSame('2025-12-01', $result['from']);
        $this->assertNull($result['annual_estimate_kwh']);
    }

    public function test_discrepancies_with_the_installation_are_shown_without_changing_it(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $person = $this->customer();
        $attributes = ['service_type' => 'solar', 'status' => 'active', 'site_address_line_1' => 'Calle 1'];
        $installation = Installation::create([...$attributes, 'person_id' => $person->id, 'cups' => $this->cups(2), 'electrical_phase' => 'single_phase', 'contracted_power_kw' => 4.6]);
        $foreign = Installation::create([...$attributes, 'person_id' => $this->customer('Eva')->id]);

        $this->post(route('people.supply-points.store', $person), ['name' => 'Casa', 'installation_id' => $foreign->id])->assertSessionHasErrors('installation_id');
        $this->post(route('people.supply-points.store', $person), ['name' => 'Casa', 'installation_id' => $installation->id, 'cups' => $this->cups(), 'electrical_phase' => 'three_phase', 'phase_source' => 'cie', 'phase_verified_on' => '2026-12-01', 'contracted_power_kw' => ['P1' => 4.6]])->assertSessionHasNoErrors();
        $this->get(route('people.show', ['person' => $person, 'tab' => 'supplies']))->assertInertia(fn (Assert $page) => $page->where('customerWorkspace.supplies.points.0.discrepancies', ['cups', 'electrical_phase']));
        $this->assertSame($this->cups(2), $installation->fresh()->cups);
    }

    public function test_only_empty_supplies_can_be_deleted_and_merging_keeps_them(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $person = $this->customer();
        $duplicate = $this->customer('Duplicada');
        $used = SupplyPoint::create(['person_id' => $duplicate->id, 'name' => 'Con datos']);
        $used->consumptions()->create(['starts_on' => '2026-11-01', 'ends_on' => '2026-11-30', 'kwh' => 100, 'source' => 'invoice']);
        $empty = SupplyPoint::create(['person_id' => $duplicate->id, 'name' => 'Error']);

        $this->delete(route('people.supply-points.destroy', [$duplicate, $used]))->assertSessionHasErrors('supply_point');
        $this->delete(route('people.supply-points.destroy', [$duplicate, $empty]))->assertSessionHasNoErrors();
        $this->assertModelMissing($empty);
        $this->post(route('people.merge', $person), ['duplicate_id' => $duplicate->id])->assertRedirect();
        $this->assertSame($person->id, $used->fresh()->person_id);
    }

    public function test_changing_the_customer_of_an_opportunity_unlinks_the_previous_supplies(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $person = $this->customer();
        $next = $this->customer('Nueva');
        $opportunity = $this->opportunity($person, $admin);
        $opportunity->supplyPoints()->attach(SupplyPoint::create(['person_id' => $person->id, 'name' => 'Casa']));

        $this->actingAs($admin)->put(route('opportunities.update', $opportunity), ['person_id' => $next->id, 'owner_user_id' => $admin->id, 'title' => 'Solar', 'stage' => 'qualified', 'probability' => 30, 'estimated_value' => 100, 'change_note' => 'Cliente equivocado'])->assertSessionHasNoErrors();
        $this->assertSame($next->id, $opportunity->fresh()->person_id);
        $this->assertDatabaseCount('opportunity_supply_point', 0);
    }
}
