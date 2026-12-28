<?php

namespace App\Services\Holidays;

use App\Models\HrCalendarHoliday;
use App\Models\HrEmploymentProfile;
use App\Models\Municipality;
use App\Models\Warehouse;
use Illuminate\Support\Collection;

/** Which holidays each person has: those of the town where they are hired or, without one, of their work center. */
class HolidayCalendar
{
    /** Warehouses where people can work; vans and stock that cannot be used are not centers. */
    public static function centers(): Collection
    {
        return Warehouse::where('is_active', true)->where('is_usable', true)->where('kind', 'warehouse')
            ->orderByDesc('is_default')->orderBy('name')->get(['id', 'name', 'city', 'postal_code', 'municipality_code', 'is_default']);
    }

    /** Town of whoever has no work center: the main warehouse's. Empty when it is not known. */
    public function mainTown(): string
    {
        return (string) self::centers()->first()?->municipality_code;
    }

    /**
     * @param  iterable<int, int|null>  $personIds
     * @return array<int, string> The town of each person; under 0, that of whoever has no staff record.
     */
    public function towns(iterable $personIds): array
    {
        $ids = collect($personIds)->filter()->unique()->values();
        $main = $this->mainTown();
        $profiles = $ids->isEmpty() ? collect() : HrEmploymentProfile::whereIn('person_id', $ids)->with('workCenter:id,municipality_code')
            ->get(['id', 'person_id', 'work_center_id', 'contract_municipality_code'])->keyBy('person_id');

        return [0 => $main] + $ids->mapWithKeys(fn (int $id) => [$id => $profiles->has($id) ? self::place($profiles[$id], $main)['code'] : $main])->all();
    }

    public function townOf(?int $personId): string
    {
        return $this->towns([$personId])[$personId ?? 0];
    }

    /** The town of a person and where it comes from. @return array{code: string, source: string|null} */
    public function placeOf(int $personId): array
    {
        $profile = HrEmploymentProfile::where('person_id', $personId)->with('workCenter:id,municipality_code')->first();
        $main = $this->mainTown();

        return $profile ? self::place($profile, $main) : ['code' => $main, 'source' => $main === '' ? null : 'main'];
    }

    /** @return array{code: string, source: string|null} */
    private static function place(HrEmploymentProfile $profile, string $main): array
    {
        return match (true) {
            filled($profile->contract_municipality_code) => ['code' => (string) $profile->contract_municipality_code, 'source' => 'contract'],
            $profile->workCenter !== null => ['code' => (string) $profile->workCenter->municipality_code, 'source' => filled($profile->workCenter->municipality_code) ? 'center' : null],
            default => ['code' => $main, 'source' => $main === '' ? null : 'main'],
        };
    }

    /**
     * Holidays by date. Without a town, all of them, saying where the local ones are.
     *
     * @return Collection<string, string>
     */
    public function named(string $from, string $to, ?string $town = null): Collection
    {
        $holidays = HrCalendarHoliday::between($from, $to)->when($town !== null, fn ($query) => $query->in($town))->orderBy('holiday_date')->orderBy('municipality')->get();
        $places = $town === null ? self::places($holidays->pluck('municipality')->all()) : collect();

        return $holidays->groupBy(fn (HrCalendarHoliday $holiday) => $holiday->holiday_date->toDateString())->map(fn (Collection $day) => $day
            ->map(fn (HrCalendarHoliday $holiday) => $holiday->name.($holiday->municipality !== '' && $town === null ? ' ('.($places[$holiday->municipality] ?? $holiday->municipality).')' : ''))
            ->unique()->join(' · '))->toBase();
    }

    /** @param array<int, string> $codes @return Collection<string, string> */
    public static function places(array $codes): Collection
    {
        $codes = array_values(array_unique(array_filter($codes)));

        return $codes === [] ? collect() : Municipality::whereIn('code', $codes)->pluck('name', 'code');
    }
}
