<?php

namespace Tests\Feature;

use App\Models\CompanyProfile;
use App\Models\Country;
use App\Models\HrCalendarHoliday;
use App\Models\Municipality;
use App\Models\OfficialHolidayList;
use App\Models\Province;
use App\Models\User;
use App\Services\Holidays\BoeHolidays;
use App\Services\Holidays\HolidayProposals;
use App\Services\Holidays\OfficialHolidayTable;
use App\Support\NationalHolidays;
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

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-23 10:00');
        $country = Country::firstOrCreate(['code' => 'ES'], ['name' => 'España']);
        $province = Province::create(['country_id' => $country->id, 'code' => 'CO', 'name' => 'Córdoba']);
        Municipality::create(['province_id' => $province->id, 'code' => '14007', 'name' => 'Baena']);
        CompanyProfile::query()->delete();
        CompanyProfile::create(['legal_name' => 'Empresa de prueba', 'city' => 'Baena', 'province' => 'Córdoba', 'country' => 'ES']);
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
        $this->get('/operations/holidays')->assertInertia(fn (Assert $page) => $page->where('municipality', null)->where('suggested.code', '14007')->has('years.0.proposed', 9));
        Http::assertNothingSent();

        $this->put('/operations/holidays/municipality', ['municipality' => '14007'])->assertSessionHasNoErrors();
        $this->assertSame(0, HrCalendarHoliday::count());
        $this->get('/operations/holidays')->assertInertia(fn (Assert $page) => $page
            ->where('municipality.region', 'Andalucía')->has('years.0.proposed', 14)->where('years.0.boe.readable', true)->where('years.0.local', true)
            ->where('years.0.proposed.3', ['date' => '2027-03-19', 'name' => 'Día de Jesús', 'source' => 'Junta', 'url' => 'https://example.test/a', 'origin' => 'local'])
            ->where('years.0.proposed', fn ($days) => collect($days)->firstWhere('date', '2027-09-14')['url'] === null)
            ->where('years.1.boe.readable', false)->where('years.1.local', false));

        $this->post('/operations/holidays/proposed', ['year' => 2027, 'dates' => ['2027-07-07']])->assertSessionHasErrors('dates.0');
        $this->post('/operations/holidays/proposed', ['year' => 2027, 'dates' => ['2027-03-01', '2027-08-16']])->assertSessionHasNoErrors();
        $this->post('/operations/holidays/proposed', ['year' => 2027, 'dates' => ['2027-03-01']])->assertSessionHasNoErrors();
        $this->assertSame(['Día de Andalucía', 'Lunes siguiente a asunción de la Virgen'], HrCalendarHoliday::orderBy('holiday_date')->pluck('name')->all());
        $this->get('/operations/holidays')->assertInertia(fn (Assert $page) => $page->has('years.0.proposed', 12)->has('years.0.holidays', 2));
    }

    public function test_one_source_failing_does_not_stop_the_other_nor_lose_what_was_read(): void
    {
        CompanyProfile::first()->update(['holiday_municipality' => '14007']);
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
        CompanyProfile::first()->update(['holiday_municipality' => '14007']);
        $this->fakeSources();
        $this->artisan('holidays:check')->assertSuccessful();
        $this->artisan('holidays:check')->assertSuccessful();
        $this->assertSame(2, $this->admin->notifications()->count());
        $this->assertSame(0, HrCalendarHoliday::count());
    }

    public function test_only_administrators_choose_the_town_or_accept(): void
    {
        Http::fake();
        $this->actingAs(User::factory()->create(['role' => 'commercial']));
        $this->put('/operations/holidays/municipality', ['municipality' => '14007'])->assertForbidden();
        $this->post('/operations/holidays/refresh')->assertForbidden();
        $this->post('/operations/holidays/proposed', ['year' => 2027, 'dates' => ['2027-01-01']])->assertForbidden();
        Http::assertNothingSent();
        $this->actingAs($this->admin)->put('/operations/holidays/municipality', ['municipality' => '99999'])->assertSessionHasErrors('municipality');
    }
}
