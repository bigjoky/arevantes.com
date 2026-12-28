<?php

namespace App\Services\Energy;

use App\Models\SolarProfile;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Producción fotovoltaica horaria de PVGIS, el servicio público del JRC de la Comisión Europea. */
class PvgisClient
{
    public function profile(float $latitude, float $longitude, int $tilt, int $azimuth): SolarProfile
    {
        $first = (int) config('services.pvgis.first_year');
        $last = (int) config('services.pvgis.last_year');
        $place = [
            'latitude' => round($latitude, 2), 'longitude' => round($longitude, 2), 'tilt' => $tilt, 'azimuth' => $azimuth,
            'source' => "PVGIS 5.3 · {$first}-{$last}",
        ];

        return SolarProfile::query()->where($place)->first()
            ?? SolarProfile::query()->createOrFirst($place, $this->fetch($place, $first, $last));
    }

    /**
     * @param  array<string, mixed>  $place
     * @return array{radiation_database: ?string, hourly_w: array<int, list<float>>}
     */
    private function fetch(array $place, int $first, int $last): array
    {
        try {
            // Sin seguir redirecciones: cuando está en mantenimiento, PVGIS envía a una página web.
            $response = Http::baseUrl(rtrim((string) config('services.pvgis.url'), '/'))
                ->acceptJson()->withoutRedirecting()->connectTimeout(10)->timeout(45)
                ->get('/seriescalc', [
                    'lat' => $place['latitude'], 'lon' => $place['longitude'], 'startyear' => $first, 'endyear' => $last,
                    'pvcalculation' => 1, 'peakpower' => 1, 'loss' => 0, 'mountingplace' => 'building',
                    'angle' => $place['tilt'], 'aspect' => $place['azimuth'], 'outputformat' => 'json',
                ]);
        } catch (Throwable $exception) {
            report($exception);
            $this->unavailable();
        }
        if ($response->status() === 400) {
            throw ValidationException::withMessages(['latitude' => __('PVGIS has no solar data for this location. Check the coordinates.')]);
        }
        $hourly = $response->status() === 200 ? $response->json('outputs.hourly') : null;
        if (! is_array($hourly)) {
            $this->unavailable();
        }

        return [
            'radiation_database' => $response->json('inputs.meteo_data.radiation_db'),
            'hourly_w' => $this->series($hourly, $first, $last),
        ];
    }

    /**
     * Un valor por hora UTC de cada año. Una serie incompleta no se rellena: se rechaza.
     *
     * @param  array<int, mixed>  $hourly
     * @return array<int, list<float>>
     */
    private function series(array $hourly, int $first, int $last): array
    {
        $series = [];
        foreach ($hourly as $row) {
            if (! is_array($row) || ! is_numeric($row['P'] ?? null) || $row['P'] < 0
                || ! preg_match('/^(\d{4})(\d{2})(\d{2}):(\d{2})\d{2}$/D', (string) ($row['time'] ?? ''), $time)) {
                $this->unavailable();
            }
            [, $year, $month, $day, $hour] = array_map('intval', $time);
            $series[$year][intdiv(gmmktime($hour, 0, 0, $month, $day, $year) - gmmktime(0, 0, 0, 1, 1, $year), 3600)] = round((float) $row['P'], 1);
        }
        foreach (range($first, $last) as $year) {
            if (count($series[$year] ?? []) !== (gmmktime(0, 0, 0, 1, 1, $year + 1) - gmmktime(0, 0, 0, 1, 1, $year)) / 3600) {
                $this->unavailable();
            }
            ksort($series[$year]);
        }
        ksort($series);

        return $series;
    }

    private function unavailable(): never
    {
        throw ValidationException::withMessages(['study' => __('PVGIS, the European solar data service, is not responding properly. Nothing was saved; try again later.')]);
    }
}
