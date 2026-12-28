<?php

namespace App\Services\HumanResources;

use App\Models\HrCalendarHoliday;
use App\Models\HrLeavePolicy;
use App\Models\HrLeaveRequest;
use App\Models\Municipality;
use App\Models\OfficialHolidayList;
use App\Models\Person;
use App\Services\Holidays\HolidayCalendar;
use App\Services\Holidays\HolidayProposals;
use App\Services\Holidays\OfficialHolidayTable;
use App\Support\NationalHolidays;
use Illuminate\Support\Collection;

/**
 * The year of a person: the holidays of the town where they are hired, their leave and their holiday balance.
 * The web and the app paint it and count on it; the request is always counted again by LeaveDayCalculator.
 */
class LeaveCalendar
{
    public function __construct(private HolidayCalendar $calendar, private LeaveBalanceCalculator $balances) {}

    /**
     * @param  bool  $reasons  The type of each absence: only for the person themselves.
     * @return array<string, mixed>
     */
    public function for(Person $person, ?int $year, bool $reasons): array
    {
        $now = today()->year;
        $years = [$now - 1, $now, $now + 1];
        $year = in_array($year, $years, true) ? $year : $now;
        [$first, $last] = ["$year-01-01", "$year-12-31"];
        ['code' => $town, 'source' => $source] = $this->calendar->placeOf($person->id);
        $region = HolidayProposals::region($town);
        $lists = OfficialHolidayList::where('year', $year)->whereIn('municipality', array_unique([OfficialHolidayList::NATIONAL, $town]))->get()->keyBy('municipality');
        $official = collect($lists->get(OfficialHolidayList::NATIONAL)?->days ?? [])->filter(fn (array $day) => $region && in_array($region, $day['regions'], true))
            ->map(fn (array $day) => ['date' => $day['date'], 'name' => $day['name'], 'scope' => count($day['regions']) === count(OfficialHolidayTable::REGIONS) ? 'national' : 'regional'])->keyBy('date');
        $common = NationalHolidays::for($year);

        $holidays = HrCalendarHoliday::between($first, $last)->in($town)->orderBy('holiday_date')->orderBy('municipality')->get()
            ->groupBy(fn (HrCalendarHoliday $holiday) => $holiday->holiday_date->toDateString())
            ->map(fn (Collection $day, string $date) => [
                'date' => $date,
                'name' => $day->pluck('name')->unique()->join(' · '),
                'scope' => $official[$date]['scope'] ?? match (true) {
                    $day->contains(fn (HrCalendarHoliday $holiday) => $holiday->municipality !== '') => 'local',
                    isset($common[$date]) => 'national',
                    $day->contains(fn (HrCalendarHoliday $holiday) => $holiday->regions !== null) => 'regional',
                    default => 'company',
                },
            ]);
        $local = $town === '' ? collect() : collect($lists->get($town)?->days ?? [])->map(fn (array $day) => ['date' => $day['date'], 'name' => $day['name'], 'scope' => 'local']);
        $place = $town === '' ? null : Municipality::with('province:id,name')->where('code', $town)->first(['id', 'province_id', 'code', 'name']);

        return [
            'year' => $year,
            'years' => $years,
            'town' => $town === '' ? null : ['code' => $town, 'name' => $place?->name ?? $town, 'province' => $place?->province?->name,
                'region' => $region ? OfficialHolidayTable::REGIONS[$region] : null, 'source' => $source],
            'holidays' => $holidays->values()->all(),
            // Published but not accepted by the company yet: shown, never counted.
            'unconfirmed' => $official->values()->concat($local)->unique('date')->reject(fn (array $day) => $holidays->has($day['date']))->sortBy('date')->values()->all(),
            'local_known' => $holidays->contains('scope', 'local') || $local->isNotEmpty(),
            'leave' => $person->leaveRequests()->whereIn('status', ['pending', 'approved'])->whereDate('start_date', '<=', $last)->whereDate('end_date', '>=', $first)->orderBy('start_date')->get()
                ->map(fn (HrLeaveRequest $leave) => ['start_date' => $leave->start_date->toDateString(), 'end_date' => $leave->end_date->toDateString(), 'status' => $leave->status,
                    ...$reasons ? ['type' => $leave->type] : []])->all(),
            'vacation' => $this->vacation($person, $year),
        ];
    }

    /** Null while the company has no active holiday policy: nothing can be requested. @return array<string, mixed>|null */
    private function vacation(Person $person, int $year): ?array
    {
        $policy = HrLeavePolicy::where('type', 'vacation')->where('is_active', true)->first();
        if (! $policy) {
            return null;
        }
        $balance = $this->balances->calculate($person, $policy, $year);

        return ['day_count_method' => $policy->day_count_method, 'limited' => $policy->accrual_method !== 'none',
            ...array_map(floatval(...), collect($balance)->only(['entitlement', 'accrued', 'carryover', 'adjustment', 'used', 'pending', 'requestable'])->all())];
    }
}
