<?php

namespace App\Services\Holidays;

use App\Models\OfficialHolidayList;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

/**
 * Local holidays of a town, from festivos.io (CC BY 4.0). It is a private collection of the regional
 * bulletins, not an official source, so whoever accepts them is told to check them.
 */
class LocalHolidays
{
    /** The days of the town, or null when the collection does not have them. */
    public function refresh(int $year, string $municipality): ?OfficialHolidayList
    {
        $response = Http::timeout(15)->connectTimeout(5)->withoutRedirecting()->acceptJson()->get("https://festivos.io/v1/$year/municipio/$municipality.json");
        if ($response->status() === 404) {
            return null;
        }
        $data = (array) $response->throw()->json();
        $valid = Validator::make($data, [
            'year' => ['required', 'integer', "in:$year"],
            'municipality.ine' => ['required', "in:$municipality"],
            'holidays' => ['required', 'array', 'max:40'],
            'holidays.*.date' => ['required', 'date_format:Y-m-d', "after_or_equal:$year-01-01", "before_or_equal:$year-12-31"],
            'holidays.*.name.es' => ['required', 'string', 'max:200'],
            'holidays.*.level' => ['required', 'in:national,regional,local'],
            'holidays.*.source.ref' => ['nullable', 'string', 'max:500'],
        ])->passes();
        // The islands and Arán have a holiday of their own that the table of the BOE only mentions in a note.
        $days = $valid ? collect($data['holidays'])->filter(fn (array $day) => $day['level'] === 'local' || filled($day['territory'] ?? null))
            ->map(fn (array $day) => ['date' => $day['date'], 'name' => $this->name($day), 'source' => $day['source']['ref'] ?? null, 'url' => $this->url($day['source']['url'] ?? null)])
            ->unique('date')->sortBy('date')->values()->all() : [];
        if (! $valid || count($days) > 6) {
            throw new RuntimeException("Unexpected festivos.io answer for $municipality in $year.");
        }

        return $days === [] ? null : OfficialHolidayList::updateOrCreate(['year' => $year, 'municipality' => $municipality], ['days' => $days]);
    }

    /** @param array<string, mixed> $day */
    private function name(array $day): string
    {
        $places = array_filter((array) ($day['localities'] ?? []), 'is_string');

        return str($day['name']['es'])->squish().($places === [] ? '' : ' (solo '.str(implode(', ', $places))->limit(40).')');
    }

    private function url(mixed $url): ?string
    {
        return is_string($url) && strlen($url) <= 1000 && str_starts_with($url, 'https://') ? $url : null;
    }
}
