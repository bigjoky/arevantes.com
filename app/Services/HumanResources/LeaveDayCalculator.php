<?php

namespace App\Services\HumanResources;

use App\Models\HrCalendarHoliday;
use App\Models\Person;
use App\Services\Holidays\HolidayCalendar;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class LeaveDayCalculator
{
    /** @var array<string, array<string, true>> */
    private array $holidaysByYear = [];

    /** @var array<int, string> */
    private array $towns = [];

    public function __construct(private HolidayCalendar $calendar) {}

    /** Working days are those of the person's work center. */
    public function count(Person $person, CarbonInterface|string $start, CarbonInterface|string $end, string $method): int
    {
        $current = CarbonImmutable::parse($start)->startOfDay();
        $last = CarbonImmutable::parse($end)->startOfDay();
        if ($current->greaterThan($last)) {
            return 0;
        }
        if ($method === 'calendar_days') {
            return $current->diffInDays($last) + 1;
        }

        $town = $this->towns[$person->id] ??= $this->calendar->townOf($person->id);
        $days = 0;
        while ($current->lessThanOrEqualTo($last)) {
            if ($current->isWeekday() && ! isset($this->holidays($current->year, $town)[$current->toDateString()])) {
                $days++;
            }
            $current = $current->addDay();
        }

        return $days;
    }

    /** @return array<string, true> */
    private function holidays(int $year, string $town): array
    {
        return $this->holidaysByYear["$year|$town"] ??= HrCalendarHoliday::between("{$year}-01-01", "{$year}-12-31")->in($town)
            ->pluck('holiday_date')
            ->mapWithKeys(fn ($date) => [CarbonImmutable::parse($date)->toDateString() => true])
            ->all();
    }
}
