<?php

namespace Tests\Feature;

use App\Models\EnergyStudy;
use App\Models\Opportunity;
use App\Models\Person;
use App\Models\Quote;
use App\Models\SupplyPoint;
use App\Models\User;
use App\Services\Energy\StudyReport;
use App\Services\Energy\SupplyPointSummary;
use App\Services\Energy\TariffSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class EnergyStudyTest extends TestCase
{
    use RefreshDatabase;

    private Person $person;

    private SupplyPoint $point;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-28 12:00:00');
        config(['services.pvgis.url' => 'https://pvgis.test/api', 'services.pvgis.first_year' => 2023, 'services.pvgis.last_year' => 2023]);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->person = Person::create(['category' => 'customer', 'first_name' => 'Ana']);
        $this->point = SupplyPoint::create(['person_id' => $this->person->id, 'name' => 'Vivienda', 'access_tariff' => '2.0TD', 'has_self_consumption' => false]);
    }

    /** Medio kWh cada hora, salvo los días indicados, que faltan. */
    private function curve(string $from = '2025-12-01', string $to = '2026-11-30', array $missing = [], ?float $export = null, ?float $hourlyExport = null): int
    {
        $import = $this->point->imports()->create(['original_name' => 'curva.csv', 'file_hash' => str_repeat('a', 64), 'source_unit' => 'kWh', 'starts_on' => $from, 'ends_on' => $to, 'days' => 1, 'kwh' => 1, 'export_kwh' => $export, 'quality' => []]);
        $rows = [];
        for ($day = CarbonImmutable::parse($from, 'Europe/Madrid'); $day->toDateString() <= $to; $day = $day->addDay()) {
            if (! in_array($day->toDateString(), $missing, true)) {
                $hours = intdiv($day->addDay()->getTimestamp() - $day->getTimestamp(), 3600);
                $rows[] = ['supply_point_id' => $this->point->id, 'import_id' => $import->id, 'day' => $day->toDateString(), 'grid_kwh' => json_encode(array_fill(0, $hours, 0.5)), 'export_kwh' => $hourlyExport === null ? null : json_encode(array_fill(0, $hours, $hourlyExport))];
            }
        }
        DB::table('supply_point_days')->insert($rows);

        return $import->id;
    }

    /** 1000 W por kWp de 10 a 14 h UTC todos los días del año, por el factor de cada año. */
    private function sun(array $factors = [2023 => 1]): void
    {
        $hourly = [];
        foreach ($factors as $year => $factor) {
            for ($instant = gmmktime(0, 0, 0, 1, 1, $year); $instant < gmmktime(0, 0, 0, 1, 1, $year + 1); $instant += 3600) {
                $hour = (int) gmdate('G', $instant);
                $hourly[] = ['time' => gmdate('Ymd:H', $instant).'10', 'P' => $hour >= 10 && $hour < 14 ? 1000.0 * $factor : 0.0, 'G(i)' => 0.0, 'Int' => 0.0];
            }
        }
        Http::fake(['pvgis.test/*' => Http::response(['inputs' => ['meteo_data' => ['radiation_db' => 'PVGIS-SARAH3']], 'outputs' => ['hourly' => $hourly]])]);
    }

    private function study(array $changes = []): TestResponse
    {
        return $this->post(route('people.supply-points.studies.store', [$this->person, $this->point]), [
            'latitude' => '37.8882', 'longitude' => '-4.7794', 'surfaces' => [['kwp' => 2, 'tilt' => 30, 'azimuth' => 0]], 'loss_percent' => 0,
            'price_mode' => 'single', 'prices' => ['single' => 0.2], 'surplus_price' => 0.05, 'taxes_included' => '0',
            'investment' => 1000, 'maintenance' => 0, 'degradation_percent' => 0, 'horizon_years' => 10, ...$changes,
        ]);
    }

    private function results(array $changes = []): array
    {
        $this->study($changes)->assertSessionHasNoErrors()->assertRedirect();

        return EnergyStudy::latest('id')->firstOrFail()->results;
    }

    public function test_the_figures_match_a_case_worked_out_by_hand(): void
    {
        $this->curve();
        $this->sun();
        // 365 días × 4 h: produce 2 kWh/h, se usan 0,5 y sobran 1,5.
        $result = $this->results();
        $this->assertEquals(4380, $result['demand_kwh']);
        $this->assertEquals(876, $result['current_cost']);
        $this->assertEquals(2920, $result['production']['kwh']);
        $solar = $result['scenarios']['solar'];
        $this->assertEquals([730, 2190, 3650], [$solar['used_kwh'], $solar['surplus_kwh'], $solar['grid_kwh']]);
        $this->assertEquals([25.0, 16.7], [$solar['self_consumption_percent'], $solar['coverage_percent']]);
        // 730 × 0,20 + 2190 × 0,05
        $this->assertEquals(255.5, $solar['savings']);
        $this->assertEquals(109.5, $solar['compensation']);
        $this->assertEquals(3.9, $solar['payback_years']);
        $this->assertEquals(1555, $solar['net_benefit']);
        $this->assertArrayNotHasKey('battery', $result['scenarios']);
        $this->assertEqualsWithDelta(4380, array_sum(array_column($result['months'], 'demand_kwh')), 0.1);

        Http::assertSent(fn ($request) => $request['lat'] == 37.89 && $request['lon'] == -4.78 && $request['peakpower'] == 1 && $request['loss'] == 0);
        // La misma orientación y lugar no vuelve a consultar PVGIS.
        $this->results(['surfaces' => [['kwp' => 4, 'tilt' => 30, 'azimuth' => 0]], 'loss_percent' => 50, 'inverter_kw' => 1]);
        Http::assertSentCount(1);
        $this->assertEquals(1460, EnergyStudy::latest('id')->first()->results['production']['kwh']);
    }

    public function test_the_battery_moves_surplus_with_its_limits_and_losses(): void
    {
        $this->curve();
        $this->sun();
        $battery = ['usable_kwh' => 2, 'power_kw' => 1, 'efficiency_percent' => 100, 'investment' => 500];
        $row = $this->results(['with_battery' => '1', 'battery' => $battery])['scenarios']['battery'];
        // 2 kWh diarios más: 4 h de medio kWh al caer el sol.
        $this->assertEquals([1460, 1460, 2920], [$row['used_kwh'], $row['surplus_kwh'], $row['grid_kwh']]);
        $this->assertEquals([365, 1500], [$row['savings'], $row['investment']]);

        $lossy = $this->results(['with_battery' => '1', 'battery' => [...$battery, 'efficiency_percent' => 80]])['scenarios']['battery'];
        $this->assertEquals([1314, 1460], [$lossy['used_kwh'], $lossy['surplus_kwh']]);
        $slow = $this->results(['with_battery' => '1', 'battery' => [...$battery, 'power_kw' => 0.25]])['scenarios']['battery'];
        // A 0,25 kW solo guarda 1 kWh en las cuatro horas de sol.
        $this->assertEquals(1095, $slow['used_kwh']);
    }

    public function test_compensation_never_exceeds_the_energy_bill_of_the_month(): void
    {
        $this->curve();
        $this->sun();
        $row = $this->results(['surplus_price' => 0.4])['scenarios']['solar'];
        $this->assertEquals([0, 730, 876], [$row['energy_cost'], $row['compensation'], $row['savings']]);
    }

    public function test_costs_and_wear_can_leave_the_investment_unrecovered(): void
    {
        $this->curve();
        $this->sun();
        $row = $this->results(['maintenance' => 300])['scenarios']['solar'];
        $this->assertNull($row['payback_years']);
        $this->assertEquals(-1445, $row['net_benefit']);
        // 255,5 × (1 + 0,95) − 1000
        $this->assertEqualsWithDelta(-501.78, $this->results(['degradation_percent' => 5, 'horizon_years' => 2])['scenarios']['solar']['net_benefit'], 0.01);
    }

    public function test_each_weather_year_is_simulated_apart_and_averaged(): void
    {
        config(['services.pvgis.first_year' => 2020, 'services.pvgis.last_year' => 2021]);
        $this->curve('2023-03-01', '2024-02-29');
        $this->sun([2020 => 0, 2021 => 1]);
        $result = $this->results();
        // 366 días por el 29 de febrero, que en el año no bisiesto usa el sol del 28.
        $this->assertEquals([0, 2928, 1464], [$result['production']['min_kwh'], $result['production']['max_kwh'], $result['production']['kwh']]);
        $this->assertEquals(366, $result['scenarios']['solar']['used_kwh']);
        $this->assertEquals([0, 256.2], [$result['scenarios']['solar']['savings_min'], $result['scenarios']['solar']['savings_max']]);
    }

    public function test_tariff_periods_follow_the_cnmc_schedule(): void
    {
        $cases = [
            ['2026-01-07 09:00', 'P2', 'P1'], ['2026-01-07 08:00', 'P2', 'P2'], ['2026-01-07 10:00', 'P1', 'P1'], ['2026-01-07 14:00', 'P2', 'P2'],
            ['2026-01-07 21:59', 'P1', 'P1'], ['2026-01-07 22:00', 'P2', 'P2'], ['2026-01-07 07:59', 'P3', 'P6'], ['2026-01-10 12:00', 'P3', 'P6'],
            ['2026-01-06 12:00', 'P3', 'P6'], ['2026-12-08 12:00', 'P3', 'P6'], ['2026-04-02 12:00', 'P1', 'P4'], ['2026-03-04 12:00', 'P1', 'P2'],
            ['2026-06-03 19:00', 'P1', 'P3'], ['2026-06-03 15:00', 'P2', 'P4'], ['2026-10-07 15:00', 'P2', 'P5'], ['2026-08-05 12:00', 'P1', 'P3'], ['2026-11-04 08:30', 'P2', 'P3'],
        ];
        foreach ($cases as [$moment, $three, $six]) {
            $local = CarbonImmutable::parse($moment, 'Europe/Madrid');
            $this->assertSame([$three, $six], [TariffSchedule::period($local, '2.0TD', 'peninsula'), TariffSchedule::period($local, '3.0TD', 'peninsula')], $moment);
        }
        $this->curve();
        $this->sun();
        $this->study(['price_mode' => 'periods', 'prices' => ['P1' => 0.2, 'P2' => 0.2]])->assertSessionHasErrors('prices.P3');
        $this->assertEquals(255.5, $this->results(['price_mode' => 'periods', 'prices' => ['P1' => 0.2, 'P2' => 0.2, 'P3' => 0.2]])['scenarios']['solar']['savings']);
        $this->assertLessThan(876, $this->results(['price_mode' => 'periods', 'prices' => ['P1' => 0.2, 'P2' => 0.2, 'P3' => 0.1]])['current_cost']);
    }

    public function test_missing_days_are_filled_and_counted_or_block_the_study(): void
    {
        $this->sun();
        $this->study()->assertSessionHasErrors('study');
        $import = $this->curve(missing: ['2026-03-29', '2026-05-04', '2026-05-05']);
        $result = $this->results();
        $this->assertSame(3, $result['filled_days']);
        $this->assertEquals(4380, $result['demand_kwh']);

        DB::table('supply_point_days')->where('import_id', $import)->whereBetween('day', ['2026-07-01', '2026-08-15'])->delete();
        $this->study()->assertSessionHasErrors('study');
        $this->assertDatabaseCount('energy_studies', 1);
    }

    public function test_each_territory_has_its_own_schedule(): void
    {
        // Tablas del artículo 7 de la Circular 3/2020: temporada alta, media alta, media y baja de cada territorio.
        $cases = [
            'balearics' => [['06-03 14:00', 'P2', 'P1'], ['06-03 09:00', 'P2', 'P2'], ['05-06 11:00', 'P1', 'P2'], ['12-02 11:00', 'P1', 'P3'], ['03-04 11:00', 'P1', 'P4'], ['03-04 15:00', 'P2', 'P5']],
            'canaries' => [['07-08 11:00', 'P1', 'P1'], ['07-08 08:00', 'P2', 'P3'], ['11-04 11:00', 'P1', 'P2'], ['11-04 22:00', 'P2', 'P3'], ['01-07 11:00', 'P1', 'P2'], ['01-07 08:00', 'P2', 'P4'], ['04-01 11:00', 'P1', 'P4'], ['04-01 15:00', 'P2', 'P5']],
            'ceuta' => [['01-07 10:00', 'P2', 'P1'], ['01-07 18:00', 'P2', 'P4'], ['07-08 22:00', 'P1', 'P2'], ['07-08 23:00', 'P2', 'P3'], ['03-04 11:00', 'P1', 'P2'], ['03-04 08:00', 'P2', 'P4'], ['04-01 11:00', 'P1', 'P3'], ['04-01 08:00', 'P2', 'P5']],
            'melilla' => [['01-07 14:00', 'P1', 'P1'], ['01-07 15:00', 'P2', 'P2'], ['02-04 19:00', 'P1', 'P2'], ['06-03 11:00', 'P1', 'P3'], ['04-01 11:00', 'P1', 'P4'], ['04-01 07:00', 'P3', 'P6'], ['01-06 11:00', 'P3', 'P6']],
        ];
        foreach ($cases as $zone => $moments) {
            foreach ($moments as [$moment, $three, $six]) {
                $local = CarbonImmutable::parse("2026-{$moment}", TariffSchedule::timezone($zone));
                $this->assertSame([$three, $six], [TariffSchedule::period($local, '2.0TD', $zone), TariffSchedule::period($local, '3.0TD', $zone)], "{$zone} {$moment}");
            }
        }
        $places = ['canaries' => [28.12, -15.43], 'balearics' => [39.57, 2.65], 'ceuta' => [35.89, -5.31], 'melilla' => [35.29, -2.94], 'peninsula' => [36.01, -5.61]];
        foreach ($places as $zone => [$latitude, $longitude]) {
            $this->assertSame($zone, TariffSchedule::zone($latitude, $longitude));
        }
        // Tánger, París y Argel no son España.
        foreach ([[35.76, -5.83], [48.86, 2.35], [36.75, 3.06]] as [$latitude, $longitude]) {
            $this->assertNull(TariffSchedule::zone($latitude, $longitude));
        }

        $this->curve();
        $this->sun();
        $this->results(['latitude' => 28.12, 'longitude' => -15.43]);
        $this->assertSame('canaries', EnergyStudy::sole()->inputs['zone']);
        $this->study(['latitude' => 48.86, 'longitude' => 2.35])->assertSessionHasErrors('latitude');
        $this->study(['surfaces' => [['kwp' => 60, 'tilt' => 30, 'azimuth' => 0], ['kwp' => 50, 'tilt' => 30, 'azimuth' => 0]]])->assertSessionHasErrors('surplus_price');
    }

    public function test_surfaces_with_other_orientation_add_their_own_sun(): void
    {
        $this->curve();
        // El oeste produce de 14 a 18 h UTC y el sur, de 10 a 14.
        Http::fake(fn ($request) => Http::response(['outputs' => ['hourly' => array_map(function (int $index) use ($request): array {
            $instant = gmmktime(0, 0, 0, 1, 1, 2023) + $index * 3600;
            $from = $request['aspect'] == 90 ? 14 : 10;
            $hour = (int) gmdate('G', $instant);

            return ['time' => gmdate('Ymd:H', $instant).'10', 'P' => $hour >= $from && $hour < $from + 4 ? 1000.0 : 0.0];
        }, range(0, 8759))]]));
        $result = $this->results(['surfaces' => [['kwp' => 1, 'tilt' => 30, 'azimuth' => 0], ['kwp' => 1, 'tilt' => 10, 'azimuth' => 90]]]);
        // Lo mismo que 2 kWp al sur, repartido en ocho horas: se usa el doble.
        $this->assertEquals([2920, 1460, 1460], [$result['production']['kwh'], $result['scenarios']['solar']['used_kwh'], $result['scenarios']['solar']['surplus_kwh']]);
        $this->assertEquals(2, EnergyStudy::sole()->inputs['kwp']);
        Http::assertSentCount(2);
        $this->study(['surfaces' => array_fill(0, 5, ['kwp' => 1, 'tilt' => 30, 'azimuth' => 0])])->assertSessionHasErrors('surfaces');
        $this->study(['surfaces' => [['kwp' => 1, 'tilt' => 30]]])->assertSessionHasErrors('surfaces.0.azimuth');
    }

    public function test_an_extension_starts_from_the_metered_surplus(): void
    {
        $this->sun();
        $this->point->update(['has_self_consumption' => true]);
        $import = $this->curve();
        // Sin excedentes medidos no se sabe qué vierte hoy.
        $this->study(['existing_kwp' => 3])->assertSessionHasErrors('study');
        $this->point->imports()->findOrFail($import)->delete();
        DB::table('supply_point_days')->delete();

        $this->curve(export: 2190, hourlyExport: 0.25);
        $this->study()->assertSessionHasErrors('existing_kwp');
        $result = $this->results(['existing_kwp' => 3]);
        $this->assertTrue($result['extension']);
        // Hoy paga 4380 × 0,20 − 2190 × 0,05; después, 3650 × 0,20 − 4380 × 0,05.
        $this->assertEquals([4380, 2190, 766.5], [$result['demand_kwh'], $result['current_surplus_kwh'], $result['current_cost']]);
        $solar = $result['scenarios']['solar'];
        $this->assertEquals([730, 4380, 511, 255.5], [$solar['used_kwh'], $solar['surplus_kwh'], $solar['energy_cost'], $solar['savings']]);
        $this->assertEquals(14.3, $solar['self_consumption_percent']);
        // El límite de 100 kW cuenta también las placas que ya hay.
        $this->study(['existing_kwp' => 99])->assertSessionHasErrors('surplus_price');
        $this->assertStringContainsString('Placas existentes: 3,00 kWp. Excedentes actuales: 2.190 kWh.', StudyReport::calculations(EnergyStudy::sole()));

        // Si la ficha no lo dice pero el fichero trae excedentes, también es una ampliación.
        $this->point->update(['has_self_consumption' => null]);
        $this->study()->assertSessionHasErrors('existing_kwp');
    }

    public function test_studies_of_the_first_method_are_still_readable(): void
    {
        $this->curve();
        $this->sun();
        $this->results();
        $study = EnergyStudy::sole();
        $inputs = [...collect($study->inputs)->except(['surfaces', 'zone', 'existing_kwp'])->all(), 'tilt' => 25, 'azimuth' => -10];
        DB::table('energy_studies')->update(['method_version' => 1, 'inputs' => json_encode($inputs), 'results' => json_encode(collect($study->results)->except(['extension', 'current_surplus_kwh'])->all())]);

        $study->refresh();
        $this->assertEquals([['kwp' => 2, 'tilt' => 25, 'azimuth' => -10]], $study->inputs['surfaces']);
        $this->assertFalse($study->results['extension']);
        $this->assertStringContainsString('inclinación 25°, orientación -10°', StudyReport::calculations($study));
        $opportunity = Opportunity::create(['person_id' => $this->person->id, 'code' => 'OP-1', 'title' => 'Placas', 'stage' => 'new']);
        $this->post(route('people.supply-points.studies.review', [$this->person, $this->point, $study]), ['opportunity_id' => $opportunity->id])->assertSessionHasNoErrors();
        // Pedir la revisión no reescribe las hipótesis guardadas.
        $this->assertEquals($inputs, json_decode(DB::table('energy_studies')->value('inputs'), true));
    }

    public function test_pvgis_failures_save_nothing(): void
    {
        $this->curve();
        $answers = [Http::response('', 302, ['Location' => 'https://example.test/maintenance']), Http::response('<html>', 200), Http::response(['outputs' => ['hourly' => [['time' => '20230101:0010', 'P' => 1]]]]), Http::response('', 503)];
        $sequence = Http::sequence($answers);
        Http::fake(['pvgis.test/*' => $sequence]);
        foreach ($answers as $_) {
            $this->study()->assertSessionHasErrors('study');
        }
        $this->assertDatabaseCount('solar_profiles', 0);
        $this->assertDatabaseCount('energy_studies', 0);
    }

    public function test_engineering_approves_before_the_study_reaches_a_quote(): void
    {
        $this->curve();
        $this->sun();
        $this->results();
        $study = EnergyStudy::sole();
        $opportunity = Opportunity::create(['person_id' => $this->person->id, 'code' => 'OP-1', 'title' => 'Placas', 'stage' => 'new', 'owner_user_id' => auth()->id()]);
        $quote = Quote::create(['person_id' => $this->person->id, 'created_by' => auth()->id(), 'number' => 'P-1', 'version' => 1, 'status' => 'draft', 'amount' => 0]);
        $route = fn (string $name) => route("people.supply-points.studies.{$name}", [$this->person, $this->point, $study]);

        $this->patch($route('quote'), ['quote_id' => $quote->id])->assertSessionHasErrors('study');
        $this->post($route('review'))->assertSessionHasErrors('opportunity_id');
        $this->post($route('review'), ['opportunity_id' => $opportunity->id])->assertSessionHasNoErrors();
        $this->post($route('review'), ['opportunity_id' => $opportunity->id])->assertSessionHasErrors('study');
        $dossier = $study->refresh()->dossier;
        $this->assertSame(['in_review', 'calculation', $opportunity->id], [$dossier->status, $dossier->kind, $dossier->opportunity_id]);
        $this->assertStringContainsString('ahorro 255,50 €', $dossier->calculations);
        $this->patch($route('quote'), ['quote_id' => $quote->id])->assertSessionHasErrors('study');
        $this->delete($route('destroy'))->assertSessionHasErrors('study');

        $this->patch(route('engineering.transition', $dossier), ['action' => 'approve', 'expected_version' => 1, 'expected_fingerprint' => $dossier->versions()->first()->fingerprint, 'note' => 'Hipótesis comprobadas.'])->assertSessionHasNoErrors();
        $this->patch($route('quote'), ['quote_id' => $quote->id])->assertSessionHasNoErrors();
        $this->get(route('quotes.show', $quote))->assertInertia(fn ($page) => $page->where('energyStudies.0.id', $study->id)->where('energyStudies.0.approved', true));

        // Si alguien cambia las cifras del expediente, deja de ser este estudio.
        $dossier->update(['calculations' => str_replace('255,50', '999,00', $dossier->calculations)]);
        $this->assertFalse($study->fresh()->isApproved());
        $this->patch($route('quote'), ['quote_id' => null])->assertSessionHasNoErrors();
        $this->assertNull($study->fresh()->quote_id);
    }

    public function test_a_change_in_the_supply_marks_the_study_as_outdated(): void
    {
        $this->curve();
        $this->sun();
        $this->results();
        $present = fn () => app(SupplyPointSummary::class)->forCustomer($this->person, auth()->user())['points'][0]['studies'][0];
        $this->assertFalse($present()['stale']);
        $this->curve('2026-12-01', '2026-12-05');
        $this->assertTrue($present()['stale']);
        $opportunity = Opportunity::create(['person_id' => $this->person->id, 'code' => 'OP-1', 'title' => 'Placas', 'stage' => 'new']);
        $this->post(route('people.supply-points.studies.review', [$this->person, $this->point, EnergyStudy::sole()]), ['opportunity_id' => $opportunity->id])->assertSessionHasErrors('study');
        $this->assertDatabaseCount('engineering_dossiers', 0);
        $this->delete(route('people.supply-points.studies.destroy', [$this->person, $this->point, EnergyStudy::sole()]))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('energy_studies', 0);
    }

    public function test_only_the_town_is_sent_to_find_the_location(): void
    {
        config(['services.nominatim.url' => 'https://nominatim.test']);
        Http::fake(['nominatim.test/*' => Http::response([['lat' => '37.8845813', 'lon' => '-4.7760138', 'display_name' => 'Córdoba, España']])]);
        $url = route('people.supply-points.studies.locate', [$this->person, $this->point]);
        $this->postJson($url)->assertUnprocessable();
        $this->point->update(['address' => 'Calle Secreta 7', 'postal_code' => '14002', 'city' => 'Córdoba']);
        $this->postJson($url)->assertOk()->assertJson(['latitude' => 37.88, 'longitude' => -4.78]);
        Http::assertSent(fn ($request) => ! str_contains(urldecode($request->url()), 'Secreta'));
    }

    public function test_a_commercial_cannot_reach_the_studies_of_another(): void
    {
        $this->curve();
        $this->sun();
        $this->results();
        $study = EnergyStudy::sole();
        $this->actingAs(User::factory()->create(['role' => 'commercial']));
        $this->study()->assertForbidden();
        $this->post(route('people.supply-points.studies.review', [$this->person, $this->point, $study]))->assertForbidden();
        $this->delete(route('people.supply-points.studies.destroy', [$this->person, $this->point, $study]))->assertForbidden();
        $this->assertDatabaseCount('energy_studies', 1);
    }
}
