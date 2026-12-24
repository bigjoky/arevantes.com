<?php

namespace Tests\Feature;

use App\Models\FiscalYear;
use App\Models\HrCalendarHoliday;
use App\Models\User;
use App\Support\NationalHolidays;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HolidayCalendarTest extends TestCase
{
    use RefreshDatabase;

    /** Days every region keeps, from BOE-A-2023-22014, BOE-A-2024-21316 and BOE-A-2025-21667. */
    public function test_the_national_holidays_match_the_official_lists(): void
    {
        $days = fn (int $year) => array_map(fn (string $date) => substr($date, 5), array_keys(NationalHolidays::for($year)));
        $this->assertSame(['01-01', '01-06', '03-29', '05-01', '08-15', '10-12', '11-01', '12-06', '12-25'], $days(2024));
        $this->assertSame(['01-01', '01-06', '04-18', '05-01', '08-15', '11-01', '12-06', '12-08', '12-25'], $days(2025));
        $this->assertSame(['01-01', '01-06', '04-03', '05-01', '08-15', '10-12', '12-08', '12-25'], $days(2026));
        $this->assertSame(['01-01', '01-06', '03-26', '05-01', '10-12', '11-01', '12-06', '12-08', '12-25'], $days(2027));
    }

    public function test_every_open_year_can_be_filled_without_repeating_days(): void
    {
        $this->travelTo('2026-12-23 10:00');
        foreach ([2024 => 'open', 2025 => 'open', 2023 => 'closed', 2035 => 'open'] as $year => $status) {
            FiscalYear::updateOrCreate(['year' => $year], ['starts_on' => "$year-01-01", 'ends_on' => "$year-12-31", 'status' => $status]);
        }
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->get('/operations/holidays')->assertInertia(fn (Assert $page) => $page->component('operations/holidays')
            ->where('canManage', true)->where('years', fn ($years) => collect($years)->pluck('year')->all() === [2027, 2026, 2025, 2024]));

        $this->post('/operations/holidays', ['date' => '2025-12-25', 'name' => 'Navidad'])->assertSessionHasNoErrors();
        $this->post('/operations/holidays', ['date' => '2025-12-25', 'name' => 'Otra'])->assertSessionHasErrors('date');
        $days = array_map(fn (string $date) => "$date|", array_keys(NationalHolidays::for(2025)));
        $this->post('/operations/holidays/proposed', ['year' => 2025, 'days' => $days])->assertSessionHasNoErrors();
        $this->post('/operations/holidays/proposed', ['year' => 2025, 'days' => $days])->assertSessionHasNoErrors();
        $this->assertSame(9, HrCalendarHoliday::count());
        $this->assertSame('Navidad', HrCalendarHoliday::whereDate('holiday_date', '2025-12-25')->sole()->name);
        $this->post('/operations/holidays/proposed', ['year' => 2023, 'days' => ['2023-12-25|']])->assertSessionHasErrors('year');

        $this->delete('/operations/holidays/'.HrCalendarHoliday::whereDate('holiday_date', '2025-01-06')->sole()->id)->assertSessionHasNoErrors();
        $this->get('/operations/holidays')->assertInertia(fn (Assert $page) => $page
            ->has('years.2.proposed', 1)->where('years.2.proposed.0.date', '2025-01-06')->has('years.2.holidays', 8));
    }

    public function test_only_administrators_change_the_holidays(): void
    {
        $holiday = HrCalendarHoliday::create(['holiday_date' => '2026-12-25', 'name' => 'Navidad']);
        $this->actingAs(User::factory()->create(['role' => 'commercial']));
        $this->get('/operations/holidays')->assertInertia(fn (Assert $page) => $page->where('canManage', false));
        $this->post('/operations/holidays', ['date' => '2026-12-26', 'name' => 'Otro'])->assertForbidden();
        $this->post('/operations/holidays/proposed', ['year' => now()->year, 'days' => ['x']])->assertForbidden();
        $this->delete("/operations/holidays/{$holiday->id}")->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'technician']))->get('/operations/holidays')->assertForbidden();
        $this->assertSame(1, HrCalendarHoliday::count());
    }
}
