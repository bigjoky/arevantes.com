<?php

namespace App\Services\Holidays;

use App\Models\FiscalYear;
use App\Models\HrCalendarHoliday;
use App\Models\HrEmploymentProfile;
use App\Models\Installation;
use App\Models\OfficialHolidayList;
use App\Models\Warehouse;
use App\Support\NationalHolidays;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Throwable;

/** What the published lists say for the towns where people work or are hired and is not among its holidays yet. */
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

    public function __construct(private BoeHolidays $boe, private LocalHolidays $local, private TownLookup $lookup) {}

    /** Open fiscal years, the current one and the next. @return list<int> */
    public function years(): array
    {
        $now = CarbonImmutable::today()->year;

        return FiscalYear::where('status', 'open')->where('year', '<=', $now + 1)->pluck('year')
            ->map(fn ($year) => (int) $year)->push($now, $now + 1)->unique()->sortDesc()->values()->all();
    }

    /**
     * The towns of the work centers and those where someone is hired, each one once.
     *
     * @return Collection<string, array{code:string,name:string,region:string,centers:list<string>,people:int}>
     */
    public function towns(): Collection
    {
        $centers = HolidayCalendar::centers()->filter(fn (Warehouse $center) => $center->municipality_code && self::region($center->municipality_code));
        $hired = HrEmploymentProfile::whereNotNull('contract_municipality_code')->where('status', '!=', 'ended')->pluck('contract_municipality_code')
            ->filter(fn (string $code) => self::region($code))->countBy();
        $codes = $centers->pluck('municipality_code')->merge($hired->keys())->map(fn ($code) => str_pad((string) $code, 5, '0', STR_PAD_LEFT))->unique();
        $names = HolidayCalendar::places($codes->all());

        return $codes->mapWithKeys(fn (string $code) => [$code => [
            'code' => $code, 'name' => $names[$code] ?? $code, 'region' => self::region($code),
            'centers' => $centers->where('municipality_code', $code)->pluck('name')->values()->all(), 'people' => (int) ($hired[$code] ?? 0),
        ]])->toBase();
    }

    public static function region(string $municipality): ?string
    {
        return array_key_first(array_filter(self::PROVINCES, fn (array $provinces) => in_array(substr($municipality, 0, 2), $provinces, true)));
    }

    /**
     * Reads the published lists again. One source failing does not stop the other.
     *
     * @param  bool  $sites  Also the towns where there is work ahead, only to say so when planning.
     * @return array{new:Collection<int, OfficialHolidayList>,failed:list<string>}
     */
    public function refresh(bool $sites = false): array
    {
        $this->locateCenters();
        $new = collect();
        $failed = [];
        $read = function (string $source, callable $list) use (&$failed): ?OfficialHolidayList {
            if (in_array($source, $failed, true)) {
                return null;
            }
            try {
                return $list();
            } catch (Throwable $e) {
                report($e);
                $failed[] = $source;

                return null;
            }
        };
        $towns = $this->towns()->pluck('code');
        foreach ($this->years() as $year) {
            $new->push($read('BOE', fn () => $this->boe->refresh($year)));
            foreach ($towns as $town) {
                $new->push($read('festivos.io', fn () => $this->local->refresh($year, $town)));
            }
        }
        if ($sites) {
            $year = CarbonImmutable::today()->year;
            foreach ($this->siteTowns()->diff($towns)->take(40) as $town) {
                foreach (array_diff([$year, $year + 1], OfficialHolidayList::where('municipality', $town)->pluck('year')->all()) as $missing) {
                    $read('festivos.io', fn () => $this->local->refresh($missing, $town));
                }
            }
        }

        return ['new' => $new->filter(fn (?OfficialHolidayList $list) => (bool) $list?->wasRecentlyCreated)->values(), 'failed' => $failed];
    }

    /** Warehouses saved before the list of towns was loaded. */
    private function locateCenters(): void
    {
        Warehouse::whereNull('municipality_code')->whereNotNull('city')->get()
            ->each(fn (Warehouse $warehouse) => $warehouse->forceFill(['municipality_code' => $this->lookup->code($warehouse->city, $warehouse->postal_code)])->save());
    }

    /** @return Collection<int, string> */
    private function siteTowns(): Collection
    {
        return Installation::whereNotNull('site_city')->whereHas('workOrders', fn ($order) => $order->whereNotIn('status', ['completed', 'cancelled'])->whereInstant('scheduled_end', '>=', now()))
            ->distinct()->get(['site_city', 'site_postal_code'])
            ->map(fn (Installation $site) => $this->lookup->code($site->site_city, $site->site_postal_code))->filter()->unique()->values()->toBase();
    }

    /**
     * What is common to every center goes once, for everyone; the rest, to each town. Without the
     * list of the BOE or any center, only the holidays common to all of Spain.
     *
     * @param  list<string>  $saved  As "date|town".
     * @return array{boe:array{url:string|null,readable:bool}|null,missing:list<string>,proposed:list<array<string, mixed>>}
     */
    public function for(int $year, array $saved): array
    {
        $towns = $this->towns();
        $lists = OfficialHolidayList::where('year', $year)->whereIn('municipality', [OfficialHolidayList::NATIONAL, ...$towns->pluck('code')])->get()->keyBy('municipality');
        $boe = $lists->get(OfficialHolidayList::NATIONAL);
        $regions = $towns->pluck('region')->unique();
        $days = collect();
        $add = fn (array $day, ?array $town, string $origin, ?string $source, ?string $url, array $places = []) => $days->push(['key' => $day['date'].'|'.($town['code'] ?? ''), 'date' => $day['date'], 'name' => $day['name'],
            'town' => $town ? ['code' => $town['code'], 'name' => $town['name']] : null, 'origin' => $origin, 'source' => $source, 'url' => $url] + ($town === null && $places !== [] ? ['regions' => $places] : []));
        if ($boe?->days && $regions->isNotEmpty()) {
            foreach ($boe->days as $day) {
                $here = $regions->intersect($day['regions']);
                foreach ($here->count() === $regions->count() ? [null] : $towns->whereIn('region', $here) as $town) {
                    $add($day, $town, 'boe', $boe->reference, $boe->url(), count($day['regions']) < count(OfficialHolidayTable::REGIONS) ? $day['regions'] : []);
                }
            }
        } else {
            foreach (NationalHolidays::for($year) as $date => $name) {
                $add(['date' => $date, 'name' => $name], null, 'national', null, null);
            }
        }
        foreach ($towns as $code => $town) {
            foreach ($lists->get($code)?->days ?? [] as $day) {
                $add($day, $town, 'local', $day['source'], $day['url']);
            }
        }
        $known = [...$saved, ...$days->whereNull('town')->pluck('key')];

        return [
            'boe' => $boe ? ['url' => $boe->url(), 'readable' => (bool) $boe->days] : null,
            'missing' => $towns->reject(fn (array $town) => $lists->has($town['code']))->pluck('name')->values()->all(),
            'proposed' => $days->unique('key')->reject(fn (array $day) => in_array($day['key'], $saved, true) || ($day['town'] && in_array($day['date'].'|', $known, true)))->sortBy('key')->values()->all(),
        ];
    }

    /** @return list<string> */
    public static function saved(int $year): array
    {
        return app(self::class)->keys(HrCalendarHoliday::between("$year-01-01", "$year-12-31")->get());
    }

    /**
     * As "date|town". A day of some regions is common while every town is in them; otherwise it goes town by town.
     *
     * @param  Collection<int, HrCalendarHoliday>  $holidays
     * @return list<string>
     */
    public function keys(Collection $holidays): array
    {
        $towns = $this->towns();

        return $holidays->flatMap(function (HrCalendarHoliday $holiday) use ($towns) {
            $covered = $holiday->regions === null ? $towns : $towns->filter(fn (array $town) => in_array($town['region'], $holiday->regions, true));

            return $covered->count() === $towns->count() ? [$holiday->key()] : $covered->map(fn (array $town) => $holiday->holiday_date->toDateString().'|'.$town['code'])->values()->all();
        })->unique()->values()->all();
    }
}
