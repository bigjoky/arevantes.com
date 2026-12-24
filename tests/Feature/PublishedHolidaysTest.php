<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Models\FieldServiceProfile;
use App\Models\HrCalendarHoliday;
use App\Models\Installation;
use App\Models\Locality;
use App\Models\Municipality;
use App\Models\OfficialHolidayList;
use App\Models\Person;
use App\Models\Province;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WorkOrder;
use App\Services\Holidays\BoeHolidays;
use App\Services\Holidays\HolidayProposals;
use App\Services\Holidays\OfficialHolidayTable;
use App\Services\Holidays\SiteHolidays;
use App\Services\Holidays\TownLookup;
use App\Services\HumanResources\LeaveDayCalculator;
use App\Services\MunicipalProcedures\AdministrativeDeadline;
use App\Services\Operations\IndividualCalendar;
use App\Services\Work\OutsiderSchedule;
use App\Services\Work\TechnicianSchedule;
use App\Support\MunicipalProcedures\MunicipalityCatalog;
use App\Support\NationalHolidays;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\TestCase;

class PublishedHolidaysTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Warehouse $baena;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-23 10:00');
        $country = Country::firstOrCreate(['code' => 'ES'], ['name' => 'España']);
        $province = Province::create(['country_id' => $country->id, 'code' => 'CO', 'name' => 'Córdoba']);
        Municipality::create(['province_id' => $province->id, 'code' => '14007', 'name' => 'Baena']);
        $malaga = Province::create(['country_id' => $country->id, 'code' => 'MA', 'name' => 'Málaga']);
        Municipality::create(['province_id' => $malaga->id, 'code' => '29067', 'name' => 'Málaga']);
        Warehouse::query()->delete();
        $this->baena = Warehouse::create(['code' => 'B', 'name' => 'Baena', 'city' => 'Baena', 'postal_code' => '14850', 'is_default' => true, 'is_active' => true, 'is_usable' => true]);
        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    private function xml(): string
    {
        return file_get_contents(base_path('tests/fixtures/holidays/boe-2027.xml'));
    }

    private function town(int $year, array $local): array
    {
        return ['year' => $year, 'municipality' => ['ine' => '14007'], 'holidays' => [
            ['date' => "$year-01-01", 'name' => ['es' => 'Año Nuevo'], 'level' => 'national', 'source' => ['ref' => 'BOE']],
            ...array_map(fn ($day) => ['level' => 'local', 'source' => ['ref' => 'Junta', 'url' => 'https://example.test/a'], ...$day], $local),
        ]];
    }

    private function fakeSources(): void
    {
        Http::fake([
            'www.boe.es/diario_boe/xml.php?id=BOE-A-2026-21254' => Http::response($this->xml()),
            'www.boe.es/*' => Http::response('<documento/>'),
            'festivos.io/v1/2027/municipio/29067.json' => Http::response(['municipality' => ['ine' => '29067']] + $this->town(2027, [['date' => '2027-08-19', 'name' => ['es' => 'Incorporación']]])),
            'festivos.io/v1/2027/*' => Http::response($this->town(2027, [['date' => '2027-03-19', 'name' => ['es' => 'Día de Jesús']], ['date' => '2027-09-14', 'name' => ['es' => 'Jesús Nazareno'], 'source' => ['ref' => 'x', 'url' => 'javascript:alert(1)']]])),
            'festivos.io/*' => Http::response('', 404),
        ]);
    }

    public function test_the_official_table_is_read_by_region(): void
    {
        $days = (new OfficialHolidayTable)->read($this->xml(), 2027);
        $in = fn (string $region) => array_column(array_filter($days, fn ($day) => in_array($region, $day['regions'], true)), 'date');
        $this->assertSame(['2027-01-01', '2027-01-06', '2027-03-01', '2027-03-25', '2027-03-26', '2027-05-01', '2027-08-16', '2027-10-12', '2027-11-01', '2027-12-06', '2027-12-08', '2027-12-25'], $in('Andalucia'));
        $this->assertNotContains('2027-03-25', $in('Cataluna'));
        $everywhere = array_column(array_filter($days, fn ($day) => count($day['regions']) === 19), 'date');
        $this->assertSame(array_keys(NationalHolidays::for(2027)), $everywhere);
    }

    public function test_a_table_out_of_the_usual_shape_is_rejected(): void
    {
        $xml = $this->xml();
        $broken = [
            'another year' => [$xml, 2028],
            'not xml' => ['<html><p>', 2027],
            'region missing' => [str_replace('id="headerMelilla"', 'id="headerOtra"', $xml), 2027],
            'impossible date' => [str_replace('>31 Día de Castilla-La Mancha', '>32 Día de Castilla-La Mancha', $xml), 2027],
            'unknown mark' => [preg_replace('/>\*\*\*</', '>?<', $xml, 1), 2027],
            'cell missing' => [preg_replace('/<td>\s*<abbr>\*<\/abbr>\s*<\/td>/', '', $xml, 1), 2027],
        ];
        foreach ($broken as $case => [$text, $year]) {
            try {
                (new OfficialHolidayTable)->read($text, $year);
                $this->fail($case);
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('Unexpected BOE holiday list', $e->getMessage(), $case);
            }
        }
    }

    public function test_the_town_brings_regional_and_local_days_that_wait_to_be_accepted(): void
    {
        $this->fakeSources();
        $this->actingAs($this->admin);
        $this->get('/operations/holidays')->assertInertia(fn (Assert $page) => $page->where('towns.0.name', 'Baena')->where('towns.0.region', 'Andalucía')->has('years.0.proposed', 9));
        Http::assertNothingSent();

        $this->post('/operations/holidays/refresh')->assertSessionHasNoErrors();
        $this->assertSame(0, HrCalendarHoliday::count());
        $this->get('/operations/holidays')->assertInertia(fn (Assert $page) => $page
            ->has('years.0.proposed', 14)->where('years.0.boe.readable', true)->where('years.0.missing', [])
            ->where('years.0.proposed.3', ['key' => '2027-03-19|14007', 'date' => '2027-03-19', 'name' => 'Día de Jesús', 'town' => ['code' => '14007', 'name' => 'Baena'], 'origin' => 'local', 'source' => 'Junta', 'url' => 'https://example.test/a'])
            ->where('years.0.proposed', fn ($days) => collect($days)->firstWhere('date', '2027-09-14')['url'] === null)
            ->where('years.1.boe.readable', false)->where('years.1.missing', ['Baena']));

        $accept = fn (string ...$days) => $this->post('/operations/holidays/proposed', ['year' => 2027, 'days' => $days]);
        $accept('2027-07-07|')->assertSessionHasErrors('days.0');
        $accept('2027-03-19|')->assertSessionHasErrors('days.0');
        $accept('2027-03-01|', '2027-08-16|', '2027-03-19|14007')->assertSessionHasNoErrors();
        $accept('2027-03-01|')->assertSessionHasNoErrors();
        $this->assertSame(['2027-03-01|', '2027-03-19|14007', '2027-08-16|'], HrCalendarHoliday::orderBy('holiday_date')->get()->map->key()->all());
        $this->get('/operations/holidays')->assertInertia(fn (Assert $page) => $page->has('years.0.proposed', 11)->where('years.0.holidays.1.town', 'Baena'));
    }

    public function test_each_center_brings_its_town_and_a_shared_region_is_proposed_once(): void
    {
        $this->fakeSources();
        Warehouse::create(['code' => 'M', 'name' => 'Málaga', 'city' => 'MALAGA', 'postal_code' => '29004', 'is_active' => true, 'is_usable' => true]);
        Warehouse::create(['code' => 'V', 'name' => 'Furgoneta', 'city' => 'Málaga', 'postal_code' => '29004', 'kind' => 'van', 'is_active' => true, 'is_usable' => true]);
        $lost = Warehouse::create(['code' => 'X', 'name' => 'Perdido', 'city' => 'Ningún sitio', 'postal_code' => '29004', 'is_active' => true, 'is_usable' => true]);
        $this->actingAs($this->admin)->post('/operations/holidays/refresh');
        $keys = fn () => array_column(app(HolidayProposals::class)->for(2027, [])['proposed'], 'key');
        $this->assertContains('2027-08-19|29067', $keys());
        $this->assertContains('2027-03-19|14007', $keys());
        $this->assertContains('2027-03-25|', $keys());
        $this->assertCount(15, $keys());
        $this->get('/operations/holidays')->assertInertia(fn (Assert $page) => $page->has('towns', 2)->where('unlocated', ['Perdido']));

        // With a center in another region, the regional days are no longer common to everyone.
        $barcelona = Province::create(['country_id' => Country::where('code', 'ES')->value('id'), 'code' => 'B', 'name' => 'Barcelona']);
        Municipality::create(['province_id' => $barcelona->id, 'code' => '08019', 'name' => 'Barcelona']);
        $lost->update(['city' => 'Barcelona', 'postal_code' => '08001']);
        $this->assertNotContains('2027-03-25|', $keys());
        $this->assertContains('2027-03-25|14007', $keys());
        $this->assertContains('2027-03-25|29067', $keys());
        $this->assertNotContains('2027-03-25|08019', $keys());
        $this->assertContains('2027-12-25|', $keys());
    }

    public function test_the_town_of_an_address_is_only_given_when_it_is_sure(): void
    {
        Locality::create(['municipality_id' => Municipality::where('code', '14007')->value('id'), 'name' => 'Albendin']);
        $seville = Province::create(['country_id' => Country::where('code', 'ES')->value('id'), 'code' => 'X', 'name' => 'Otra']);
        Municipality::create(['province_id' => $seville->id, 'code' => '04902', 'name' => 'Ejido, El']);
        Municipality::create(['province_id' => $seville->id, 'code' => '41999', 'name' => 'Baena']);
        $towns = new TownLookup;
        $this->assertSame(['14007', '14007', '04902', '29067', null, null, null], [$towns->code('baena ', '14850'), $towns->code('Albendín', '14859'), $towns->code('El Ejido', '04700'),
            $towns->code('Málaga', null), $towns->code('Baena', null), $towns->code('Málaga', '14850'), $towns->code('', '14850')]);
    }

    public function test_the_daily_check_reads_the_towns_with_work_ahead_and_planning_says_so_without_preventing_it(): void
    {
        $this->fakeSources();
        $site = Installation::create(['service_type' => 'solar', 'status' => 'scheduled', 'site_address_line_1' => 'Calle', 'site_city' => 'Málaga', 'site_postal_code' => '29004']);
        $order = WorkOrder::create(['installation_id' => $site->id, 'number' => 'OT-1', 'title' => 'Obra', 'kind' => 'installation', 'status' => 'planned', 'scheduled_start' => '2027-08-18 09:00', 'scheduled_end' => '2027-08-19 12:00']);
        $this->artisan('holidays:check')->assertSuccessful();
        $this->assertSame(1, OfficialHolidayList::where('municipality', '29067')->count());
        $this->assertSame(2, $this->admin->notifications()->count());
        $notices = fn () => app(SiteHolidays::class)->notices(collect([$order->load('installation')]))[$order->id] ?? [];
        $this->assertSame(['Posible festivo local en Málaga el 19/08/2027: Incorporación. Confírmalo.'], $notices());
        $this->actingAs($this->admin)->get('/operations/calendar?week=2027-08-16')->assertInertia(fn (Assert $page) => $page
            ->where('orders.0.planning_issues', fn ($issues) => collect($issues)->contains('type', 'site_holiday')));
        $this->get('/work-orders/'.$order->id)->assertInertia(fn (Assert $page) => $page->where('planningIssues', fn ($issues) => collect($issues)->contains(fn ($issue) => str_contains($issue, 'Málaga'))));
        $order->update(['scheduled_end' => '2027-08-19 00:00']);
        $this->assertSame([], $notices());
    }

    public function test_each_person_and_each_town_hall_have_their_own_local_holidays(): void
    {
        $malaga = Warehouse::create(['code' => 'M', 'name' => 'Málaga', 'city' => 'Málaga', 'postal_code' => '29004', 'is_active' => true, 'is_usable' => true]);
        $staff = fn (string $name) => Person::create(['first_name' => $name, 'last_name' => 'Prueba', 'category' => 'staff']);
        [$there, $here] = [$staff('Ana'), $staff('Luis')];
        $users = [];
        foreach ([$there, $here] as $person) {
            $users[] = $user = User::factory()->create(['role' => 'technician', 'person_id' => $person->id]);
            FieldServiceProfile::create(['user_id' => $user->id, 'weekly_schedule' => array_fill(1, 7, [['start' => '08:00', 'end' => '18:00']]), 'daily_capacity_minutes' => 480, 'is_available' => true]);
        }
        $this->actingAs($this->admin);
        $data = ['employment_type' => 'permanent', 'status' => 'active'];
        $this->put("/human-resources/employees/$there->id", [...$data, 'work_center_id' => 999])->assertSessionHasErrors('work_center_id');
        $this->put("/human-resources/employees/$there->id", [...$data, 'work_center_id' => $malaga->id])->assertSessionHasNoErrors();
        $this->assertSame('Málaga', $there->employmentProfile()->sole()->work_location);

        foreach (['29067' => '2027-08-19', '14007' => '2027-09-14'] as $town => $date) {
            $this->post('/operations/holidays', ['date' => $date, 'name' => "Local $town", 'town' => (string) $town])->assertSessionHasNoErrors();
        }
        $this->post('/operations/holidays', ['date' => '2027-08-19', 'name' => 'Otra', 'town' => '29067'])->assertSessionHasErrors('date');
        $this->post('/operations/holidays', ['date' => '2027-08-19', 'name' => 'Otra', 'town' => '08019'])->assertSessionHasErrors('town');

        $status = fn (User $user, string $date) => app(TechnicianSchedule::class)->availability($user->id, "$date 09:00", "$date 11:00")['status'];
        $this->assertSame(['unavailable', 'available', 'available', 'unavailable'], [$status($users[0], '2027-08-19'), $status($users[0], '2027-09-14'), $status($users[1], '2027-08-19'), $status($users[1], '2027-09-14')]);
        $blocks = fn (Person $person) => count(app(OutsiderSchedule::class)->blocks(["person:$person->id"], '2027-08-19 09:00', '2027-08-19 11:00')["person:$person->id"]);
        $this->assertSame([1, 0], [$blocks($there), $blocks($here)]);
        $leave = fn (Person $person) => app(LeaveDayCalculator::class)->count($person, '2027-08-16', '2027-08-20', 'working_days');
        $this->assertSame([4, 5], [$leave($there), $leave($here)]);
        $day = fn (User $user) => app(IndividualCalendar::class)->days($this->admin, $user, CarbonImmutable::parse('2027-08-19'), CarbonImmutable::parse('2027-08-19')->endOfDay())[0]['holiday'];
        $this->assertSame(['Local 29067', null], [$day($users[0]), $day($users[1])]);
        $this->get('/operations/calendar?week=2027-08-16')->assertInertia(fn (Assert $page) => $page->where('holidays', ['2027-08-19' => 'Local 29067 (Málaga)']));
        $this->get('/operations/calendar?week=2027-08-16&owner='.$users[1]->id)->assertInertia(fn (Assert $page) => $page->where('holidays', []));

        $due = fn (string $town) => app(AdministrativeDeadline::class)->addBusinessDays(CarbonImmutable::parse('2027-08-17'), 3, $town)['due_on'];
        $this->assertSame('29067', app(MunicipalityCatalog::class)->ine('malaga'));
        $this->assertSame(['2027-08-23', '2027-08-20'], [$due('29067'), $due('14007')]);
    }

    public function test_one_source_failing_does_not_stop_the_other_nor_lose_what_was_read(): void
    {
        OfficialHolidayList::create(['year' => 2027, 'municipality' => '14007', 'days' => [['date' => '2027-03-19', 'name' => 'Día de Jesús', 'source' => null, 'url' => null]]]);
        Http::fake(['www.boe.es/diario_boe/xml.php?id=BOE-A-2026-21254' => Http::response($this->xml()), 'www.boe.es/*' => Http::response('<documento/>'), 'festivos.io/*' => Http::response('', 500)]);
        $this->actingAs($this->admin)->post('/operations/holidays/refresh')->assertSessionHas('toast', fn ($toast) => $toast['type'] === 'error' && str_contains($toast['message'], 'festivos.io') && ! str_contains($toast['message'], 'BOE'));
        $this->assertCount(13, app(HolidayProposals::class)->for(2027, [])['proposed']);
    }

    public function test_a_later_year_is_found_in_the_daily_summaries_once(): void
    {
        $this->travelTo('2027-10-14 09:00');
        $title = 'Resolución de 8 de octubre de 2027, de la Dirección General de Trabajo, por la que se publica la relación de fiestas laborales para el año 2028.';
        $published = false;
        Http::fake(function ($request) use (&$published, $title) {
            return match (true) {
                str_contains($request->url(), 'sumario/20271014') && $published => Http::response(['data' => ['item' => [['identificador' => 'BOE-A-2027-1', 'titulo' => 'Otra'], ['identificador' => 'BOE-A-2027-20000', 'titulo' => $title]]]]),
                str_contains($request->url(), 'sumario/20271014') => Http::response('', 404),
                str_contains($request->url(), 'sumario/') => Http::response(['data' => []]),
                default => Http::response(str_replace('<table', '<p>nuevo</p><table', '<documento/>')),
            };
        });
        $this->assertNull(app(BoeHolidays::class)->refresh(2028));
        Http::assertSentCount(30);

        $published = true;
        Notification::fake();
        $list = app(BoeHolidays::class)->refresh(2028);
        Http::assertSentCount(32);
        $this->assertSame(['BOE-A-2027-20000', null], [$list->reference, $list->days]);
    }

    public function test_the_daily_check_tells_administrators_once_and_adds_nothing(): void
    {
        $this->fakeSources();
        $this->artisan('holidays:check')->assertSuccessful();
        $this->artisan('holidays:check')->assertSuccessful();
        $this->assertSame(2, $this->admin->notifications()->count());
        $this->assertSame(0, HrCalendarHoliday::count());
    }

    public function test_the_migration_keeps_the_centers_written_by_hand(): void
    {
        $malaga = Warehouse::create(['code' => 'M', 'name' => 'Almacén sur', 'city' => 'Málaga', 'postal_code' => '29006', 'is_active' => true, 'is_usable' => true]);
        $profiles = collect(['malaga', 'Baena', 'Casa del cliente', null])->map(fn (?string $place) => Person::create(['first_name' => 'Ana', 'category' => 'staff'])
            ->employmentProfile()->create(['employment_type' => 'permanent', 'status' => 'active', 'work_location' => $place]));
        $migration = require database_path('migrations/2026_12_24_120000_scope_local_holidays_to_towns.php');
        $migration->down();
        $migration->up();
        $this->assertSame([$malaga->id, $this->baena->id, null, null], $profiles->map(fn ($profile) => $profile->fresh()->work_center_id)->all());
        $this->assertSame(['malaga', '29067'], [$profiles[0]->fresh()->work_location, $malaga->fresh()->municipality_code]);
    }

    public function test_only_administrators_search_or_accept(): void
    {
        Http::fake();
        $this->actingAs(User::factory()->create(['role' => 'commercial']));
        $this->post('/operations/holidays/refresh')->assertForbidden();
        $this->post('/operations/holidays/proposed', ['year' => 2027, 'days' => ['2027-01-01|']])->assertForbidden();
        Http::assertNothingSent();
    }
}
