<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Models\HrCalendarHoliday;
use App\Models\HrEmploymentProfile;
use App\Models\Municipality;
use App\Models\OfficialHolidayList;
use App\Models\Person;
use App\Models\Province;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Holidays\HolidayProposals;
use App\Services\HumanResources\LeaveCalendar;
use App\Services\HumanResources\LeaveDayCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** The work calendar follows the town where each person is hired. Synthetic people. */
class LeaveCalendarTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Person $person;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-23 10:00');
        $spain = Country::firstOrCreate(['code' => 'ES'], ['name' => 'España']);
        foreach ([['CO', 'Córdoba', '14007', 'Baena'], ['MD', 'Madrid', '28079', 'Madrid']] as [$code, $name, $ine, $town]) {
            $province = Province::create(['country_id' => $spain->id, 'code' => $code, 'name' => $name]);
            Municipality::create(['province_id' => $province->id, 'code' => $ine, 'name' => $town]);
        }
        Warehouse::query()->delete();
        Warehouse::create(['code' => 'B', 'name' => 'Baena', 'city' => 'Baena', 'postal_code' => '14850', 'is_default' => true, 'is_active' => true, 'is_usable' => true]);
        $this->person = Person::create(['category' => 'staff', 'first_name' => 'Persona', 'last_name' => 'Sintética']);
        $this->user = User::factory()->create(['role' => 'admin', 'person_id' => $this->person->id]);
        HrEmploymentProfile::updateOrCreate(['person_id' => $this->person->id], ['employee_number' => 'SINT-1', 'employment_type' => 'permanent', 'status' => 'active', 'start_date' => '2024-01-01']);
        HrCalendarHoliday::query()->delete();
        foreach ([['2027-10-12', 'Fiesta Nacional', '', null], ['2027-03-01', 'Día de Andalucía', '', ['AN']], ['2027-05-03', 'Fiesta de Madrid', '', ['MD']], ['2027-03-19', 'Día de Jesús', '14007', null], ['2027-11-09', 'La Almudena', '28079', null]] as [$date, $name, $town, $regions]) {
            HrCalendarHoliday::create(['holiday_date' => $date, 'name' => $name, 'municipality' => $town, 'regions' => $this->regions($regions)]);
        }
    }

    /** The codes of the official table, whatever they are. */
    private function regions(?array $regions): ?array
    {
        return $regions === null ? null : array_map(fn (string $region) => HolidayProposals::region($region === 'AN' ? '14007' : '28079'), $regions);
    }

    private function hire(?string $town): Person
    {
        HrEmploymentProfile::where('person_id', $this->person->id)->update(['contract_municipality_code' => $town]);

        return $this->person->fresh();
    }

    private function names(Person $person): array
    {
        return array_column(app(LeaveCalendar::class)->for($person, 2027, true)['holidays'], 'name');
    }

    public function test_the_calendar_and_the_days_counted_follow_the_town_of_the_contract(): void
    {
        $this->assertSame(['Día de Andalucía', 'Día de Jesús', 'Fiesta Nacional'], $this->names($this->hire(null)));
        $this->assertSame(5, app(LeaveDayCalculator::class)->count($this->hire(null), '2027-05-03', '2027-05-07', 'working_days'));

        $madrid = $this->hire('28079');
        $this->assertSame(['Fiesta de Madrid', 'Fiesta Nacional', 'La Almudena'], $this->names($madrid));
        $this->app->forgetInstance(LeaveDayCalculator::class);
        $this->assertSame(4, app(LeaveDayCalculator::class)->count($madrid, '2027-05-03', '2027-05-07', 'working_days'));
        $this->assertSame(5, app(LeaveDayCalculator::class)->count($madrid, '2027-03-01', '2027-03-05', 'working_days'));

        $calendar = app(LeaveCalendar::class)->for($madrid, 2027, true);
        $this->assertSame(['28079', 'Madrid', 'contract'], [$calendar['town']['code'], $calendar['town']['province'], $calendar['town']['source']]);
        $this->assertSame(['regional', 'national', 'local'], array_column($calendar['holidays'], 'scope'));
    }

    public function test_published_days_are_shown_but_not_counted_until_accepted(): void
    {
        OfficialHolidayList::updateOrCreate(['year' => 2027, 'municipality' => '14007'], ['source' => 'festivos.io', 'days' => [['date' => '2027-09-14', 'name' => 'Local sin aceptar'], ['date' => '2027-03-19', 'name' => 'Día de Jesús']]]);
        $calendar = app(LeaveCalendar::class)->for($this->hire(null), 2027, true);

        $this->assertSame(['Local sin aceptar'], array_column($calendar['unconfirmed'], 'name'));
        $this->assertNotContains('Local sin aceptar', array_column($calendar['holidays'], 'name'));
        $this->assertTrue($calendar['local_known']);
    }

    public function test_the_employee_sees_it_and_administration_never_sees_the_reason(): void
    {
        $this->person->leaveRequests()->create(['type' => 'sick', 'start_date' => '2027-02-01', 'end_date' => '2027-02-02', 'requested_days' => 2, 'status' => 'approved']);

        $this->actingAs($this->user)->get('/my-human-resources?calendar_year=2027')->assertInertia(fn (Assert $page) => $page
            ->where('calendar.year', 2027)->where('calendar.town.code', '14007')->where('calendar.leave.0.type', 'sick'));
        $this->get("/company/staff/{$this->person->id}?tab=calendar&calendar_year=2027")->assertInertia(fn (Assert $page) => $page
            ->where('calendar.leave.0.status', 'approved')->missing('calendar.leave.0.type'));
        $this->get("/company/staff/{$this->person->id}")->assertInertia(fn (Assert $page) => $page->where('calendar', null));
    }

    public function test_the_town_of_the_contract_is_saved_from_the_employee_record(): void
    {
        $url = "/company/staff/{$this->person->id}";
        $save = function (string $town) use ($url) {
            $fingerprint = $this->actingAs($this->user)->get($url)->inertiaProps('fingerprint');

            return $this->put($url, ['expected_fingerprint' => $fingerprint, 'employee_number' => 'SINT-1', 'employment_type' => 'permanent', 'status' => 'active', 'start_date' => '2024-01-01', 'contract_municipality_code' => $town]);
        };

        $save('28079')->assertSessionHasNoErrors();
        $this->get($url)->assertInertia(fn (Assert $page) => $page->where('employee.contract_town.name', 'Madrid'));
        $save('99999')->assertSessionHasErrors('contract_municipality_code');
        $save('')->assertSessionHasNoErrors();
        $this->assertNull($this->person->employmentProfile()->value('contract_municipality_code'));
    }
}
