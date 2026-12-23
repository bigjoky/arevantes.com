<?php

namespace App\Services\Holidays;

use App\Models\CompanyProfile;
use App\Models\FiscalYear;
use App\Models\HrCalendarHoliday;
use App\Models\Municipality;
use App\Models\OfficialHolidayList;
use App\Support\NationalHolidays;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Throwable;

/** What the published lists say for the company's town and is not among its holidays yet. */
class HolidayProposals
{
    /** Region of each province, by the first two figures of the INE code of its towns. */
    private const PROVINCES = [
        'Andalucia' => ['04', '11', '14', '18', '21', '23', '29', '41'], 'Aragon' => ['22', '44', '50'], 'Asturias' => ['33'], 'Baleares' => ['07'],
        'Canarias' => ['35', '38'], 'Cantabria' => ['39'], 'CastillaLM' => ['02', '13', '16', '19', '45'],
        'CastillaYL' => ['05', '09', '24', '34', '37', '40', '42', '47', '49'], 'Cataluna' => ['08', '17', '25', '43'], 'Extremadura' => ['06', '10'],
        'Galicia' => ['15', '27', '32', '36'], 'Madrid' => ['28'], 'Murcia' => ['30'], 'Navarra' => ['31'], 'PaisVasco' => ['01', '20', '48'],
        'Rioja' => ['26'], 'Valencia' => ['03', '12', '46'], 'Ceuta' => ['51'], 'Melilla' => ['52'],
    ];

    public function __construct(private BoeHolidays $boe, private LocalHolidays $local) {}

    /** Open fiscal years, the current one and the next. @return list<int> */
    public function years(): array
    {
        $now = CarbonImmutable::today()->year;

        return FiscalYear::where('status', 'open')->where('year', '<=', $now + 1)->pluck('year')
            ->map(fn ($year) => (int) $year)->push($now, $now + 1)->unique()->sortDesc()->values()->all();
    }

    public function municipality(): ?string
    {
        return CompanyProfile::first()?->holiday_municipality;
    }

    public static function region(string $municipality): ?string
    {
        return array_key_first(array_filter(self::PROVINCES, fn (array $provinces) => in_array(substr($municipality, 0, 2), $provinces, true)));
    }

    /** The town in the company's address, to be confirmed. */
    public function suggested(): ?Municipality
    {
        $company = CompanyProfile::first(['city', 'province']);

        return blank($company?->city) || blank($company->province) ? null
            : Municipality::where('name', $company->city)->whereHas('province', fn ($query) => $query->where('name', $company->province))->first();
    }

    /**
     * Reads the published lists again. One source failing does not stop the other.
     *
     * @return array{new:Collection<int, OfficialHolidayList>,failed:list<string>}
     */
    public function refresh(): array
    {
        $municipality = $this->municipality();
        $new = collect();
        $failed = [];
        $read = function (string $source, callable $list) use (&$failed, $new) {
            if (in_array($source, $failed, true)) {
                return;
            }
            try {
                $found = $list();
                if ($found?->wasRecentlyCreated) {
                    $new->push($found);
                }
            } catch (Throwable $e) {
                report($e);
                $failed[] = $source;
            }
        };
        foreach ($this->years() as $year) {
            $read('BOE', fn () => $this->boe->refresh($year));
            if ($municipality) {
                $read('festivos.io', fn () => $this->local->refresh($year, $municipality));
            }
        }

        return ['new' => $new, 'failed' => $failed];
    }

    /**
     * Without the list of the BOE or the town, only the holidays common to all of Spain.
     *
     * @param  list<string>  $saved
     * @return array{boe:array{url:string|null,readable:bool}|null,local:bool,proposed:list<array{date:string,name:string,origin:string,source:string|null,url:string|null}>}
     */
    public function for(int $year, array $saved): array
    {
        $municipality = $this->municipality();
        $region = $municipality ? self::region($municipality) : null;
        $lists = OfficialHolidayList::where('year', $year)->whereIn('municipality', [OfficialHolidayList::NATIONAL, (string) $municipality])->get()->keyBy('municipality');
        $boe = $lists->get(OfficialHolidayList::NATIONAL);
        $local = $municipality ? $lists->get($municipality) : null;
        $days = collect($region && $boe?->days
            ? collect($boe->days)->filter(fn (array $day) => in_array($region, $day['regions'], true))->map(fn (array $day) => ['date' => $day['date'], 'name' => $day['name'], 'origin' => 'boe', 'source' => $boe->reference, 'url' => $boe->url()])
            : collect(NationalHolidays::for($year))->map(fn (string $name, string $date) => ['date' => $date, 'name' => $name, 'origin' => 'national', 'source' => null, 'url' => null]))
            ->values()->concat(collect($local?->days)->map(fn (array $day) => [...$day, 'origin' => 'local']));

        return [
            'boe' => $boe ? ['url' => $boe->url(), 'readable' => (bool) $boe->days] : null,
            'local' => (bool) $local,
            'proposed' => $days->unique('date')->reject(fn (array $day) => in_array($day['date'], $saved, true))->sortBy('date')->values()->all(),
        ];
    }

    /** @return list<string> */
    public static function saved(int $year): array
    {
        return HrCalendarHoliday::whereYear('holiday_date', $year)->get()->map(fn (HrCalendarHoliday $holiday) => $holiday->holiday_date->toDateString())->all();
    }
}
