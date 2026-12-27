<?php

namespace App\Services\Energy;

use App\Support\SupplyPointCode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Lee la curva horaria que descargan las distribuidoras y Datadis. No escribe nada.
 *
 * Las columnas se buscan por nombre:
 *   CUPS;Fecha;Hora;Consumo_kWh;Metodo_obtencion                               (i-DE, UFD, Datadis)
 *   CUPS;Fecha;Hora;AE_kWh[;AS_KWh;AE_AUTOCONS_kWh];REAL/ESTIMADO               (e-distribución)
 *   cups;date;time;consumptionKWh;obtainMethod;surplusEnergyKWh;…               (Datadis)
 *
 * La hora es la que termina: «1» o «01:00» va de 00:00 a 01:00. Solo sale completo el día
 * que tiene todas sus horas locales: 24, 23 en marzo y 25 en octubre.
 */
final class HourlyCurveReader
{
    public const MAX_KILOBYTES = 5120;

    /** Cinco años de horas. */
    private const MAX_ROWS = 45000;

    private const COLUMNS = [
        'cups' => ['cups'],
        'date' => ['fecha', 'date', 'data'],
        'hour' => ['hora', 'time', 'hour'],
        'minute' => ['minuto', 'minute'],
        'grid' => ['aekwh', 'aewh', 'consumokwh', 'consumowh', 'consumo', 'consumptionkwh', 'kwh', 'activaentrante'],
        'export' => ['askwh', 'aswh', 'surplusenergykwh', 'energiavertidakwh', 'exportacionkwh', 'activasaliente'],
        'self_consumption' => ['aeautoconskwh', 'aeautoconswh', 'selfconsumptionenergykwh', 'energiaautoconsumidakwh', 'autoconsumokwh'],
        'generation' => ['generationenergykwh', 'energiageneradakwh'],
        'method' => ['realestimado', 'lecturarealestimada', 'metodoobtencion', 'metododeobtencion', 'obtainmethod', 'estado'],
    ];

    private const ENERGIES = ['grid', 'export', 'self_consumption', 'generation'];

    /**
     * @return array{cups: ?string, unit: string, unit_declared: bool, days: array<string, array<string, mixed>>,
     *     incomplete: list<string>, conflicts: list<string>, duplicates: int, invalid_rows: int}
     */
    public function read(string $path): array
    {
        [$columns, $rows, $units] = $this->rows($path);
        $commaDecimals = $this->usesDecimalComma($rows, $columns);
        $cups = null;
        $duplicates = $invalid = 0;
        $byDay = [];
        $labels = [];
        foreach ($rows as $row) {
            $cell = fn (string $name): string => trim((string) ($row[$columns[$name] ?? -1] ?? ''));
            $rowCups = SupplyPointCode::normalize($cell('cups'));
            if ($rowCups !== null) {
                $cups ??= $rowCups;
                if (substr($cups, 0, 20) !== substr($rowCups, 0, 20)) {
                    $this->fail(__('The file contains more than one supply point. Download one file per CUPS.'));
                }
            }
            $date = $this->date($cell('date'));
            $hour = $this->hour($cell('hour'), $cell('minute'));
            $values = [];
            foreach (self::ENERGIES as $energy) {
                $values[$energy] = $cell($energy) === '' ? null : $this->energy($cell($energy), $commaDecimals, $units[$energy] ?? 1);
            }
            if ($date === null || $hour === null || in_array(false, $values, true)) {
                $invalid++;

                continue;
            }
            $byDay[$date] ??= [];
            if ($values['grid'] === null) {
                continue; // Hora sin lectura: el día queda incompleto.
            }
            $labels[$hour] = true;
            $byDay[$date][$hour][] = $values + ['estimated' => str_starts_with(strtolower($cell('method')), 'e')];
        }
        if ($byDay === []) {
            $this->fail(__('No hourly reading could be understood in the file.'));
        }

        // «00:00» a «23:00» indican la hora que empieza.
        $shift = isset($labels[0]) && ! isset($labels[24]) ? 1 : 0;
        ksort($byDay);
        $days = $incomplete = $conflicts = [];
        foreach ($byDay as $date => $hours) {
            $date = (string) $date;
            [$ordered, $repeated, $conflict] = $this->day($date, $hours, $shift);
            $duplicates += $repeated;
            if ($conflict) {
                $conflicts[] = $date;
            } elseif ($ordered === null) {
                $incomplete[] = $date;
            } else {
                $days[$date] = ['estimated_hours' => count(array_filter(array_column($ordered, 'estimated')))];
                foreach (self::ENERGIES as $energy) {
                    $series = array_column($ordered, $energy);
                    // Con alguna hora sin dato no se sabe el día: no se rellena con ceros.
                    $days[$date][$energy] = in_array(null, $series, true) ? null : $series;
                }
            }
        }

        return [
            'cups' => $cups,
            'unit' => ($units['grid'] ?? 1) === 1000 ? 'Wh' : 'kWh',
            'unit_declared' => isset($units['grid']),
            'days' => $days,
            'incomplete' => $incomplete,
            'conflicts' => $conflicts,
            'duplicates' => $duplicates,
            'invalid_rows' => $invalid,
        ];
    }

    public static function hoursIn(string $date): int
    {
        $start = CarbonImmutable::parse($date, 'Europe/Madrid');

        return intdiv($start->addDay()->getTimestamp() - $start->getTimestamp(), 3600);
    }

    /**
     * @param  array<int, list<array<string, mixed>>>  $hours
     * @return array{0: list<array<string, mixed>>|null, 1: int, 2: bool}
     */
    private function day(string $date, array $hours, int $shift): array
    {
        $expected = self::hoursIn($date);
        ksort($hours);
        $ordered = [];
        $duplicates = 0;
        foreach ($hours as $hour => $rows) {
            // En octubre hay ficheros que numeran hasta 25 y otros que repiten la hora del cambio.
            if ($expected === 25 && count($rows) === 2 && in_array($hour + $shift, [2, 3], true) && ! isset($hours[25 - $shift])) {
                array_push($ordered, ...$rows);

                continue;
            }
            foreach (array_slice($rows, 1) as $row) {
                if ($row !== $rows[0]) {
                    return [null, $duplicates, true];
                }
                $duplicates++;
            }
            $ordered[] = $rows[0];
        }
        $labels = array_map(fn (int $hour) => $hour + $shift, array_keys($hours));
        $valid = array_diff($labels, range(1, max(24, $expected))) === [] && count($ordered) === $expected;
        if ($valid && $expected === 23 && in_array(24, $labels, true)) {
            // En marzo, si numeran hasta 24, la que falta es la hora del cambio y no otra.
            $valid = array_diff(range(1, 24), $labels, [2, 3]) === [];
        }
        if ($valid && $expected === 25 && ! in_array(25, $labels, true)) {
            $valid = count($labels) === 24;
        }

        return [$valid ? $ordered : null, $duplicates, false];
    }

    /** @return array{0: array<string, int>, 1: list<list<string|null>>, 2: array<string, int>} */
    private function rows(string $path): array
    {
        $content = (string) file_get_contents($path);
        if (str_starts_with($content, "\xFF\xFE") || str_starts_with($content, "\xFE\xFF")) {
            $content = mb_convert_encoding($content, 'UTF-8', 'UTF-16');
        } elseif (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }
        $content = ltrim((string) preg_replace('/^\x{FEFF}/u', '', $content));
        if ($content === '' || str_contains($content, "\0")) {
            $this->fail(__('The file is empty or is not a CSV.'));
        }
        $first = strtok($content, "\r\n");
        $separator = collect([';', ',', "\t"])->sortByDesc(fn (string $candidate) => substr_count((string) $first, $candidate))->first();

        $stream = fopen('php://temp', 'r+b');
        fwrite($stream, (string) preg_replace('/\r\n?/', "\n", $content));
        rewind($stream);
        try {
            $names = array_map(fn ($name) => $this->columnName((string) $name), fgetcsv($stream, 0, $separator, '"', '') ?: []);
            $columns = $units = [];
            foreach (self::COLUMNS as $key => $aliases) {
                foreach ($names as $index => $name) {
                    if (in_array($name, $aliases, true)) {
                        $columns[$key] = $index;
                        if (str_ends_with($name, 'wh')) {
                            $units[$key] = str_ends_with($name, 'kwh') ? 1 : 1000;
                        }
                        break;
                    }
                }
            }
            if (! isset($columns['date'], $columns['hour'], $columns['grid'])) {
                $this->fail(__('This is not an hourly file: the date, hour and consumption columns are missing. In the distributor or Datadis website, download the hourly consumption as CSV.'));
            }
            $rows = [];
            while (($row = fgetcsv($stream, 0, $separator, '"', '')) !== false) {
                if (trim(implode('', array_map(strval(...), $row))) === '') {
                    continue;
                }
                if (count($rows) >= self::MAX_ROWS) {
                    $this->fail(__('The file has more than five years of hours. Split it into shorter periods.'));
                }
                $rows[] = $row;
            }
        } finally {
            fclose($stream);
        }

        return [$columns, $rows, $units];
    }

    private function columnName(string $name): string
    {
        return (string) preg_replace('/[^a-z0-9]/', '', strtolower(Str::ascii($name)));
    }

    private function date(string $value): ?string
    {
        if (preg_match('~^(\d{4})[/-](\d{1,2})[/-](\d{1,2})(?:[T ].*)?$~', $value, $parts)) {
            [, $year, $month, $day] = $parts;
        } elseif (preg_match('~^(\d{1,2})[/-](\d{1,2})[/-](\d{4})(?: .*)?$~', $value, $parts)) {
            [, $day, $month, $year] = $parts;
        } else {
            return null;
        }

        return (int) $year >= 2000 && checkdate((int) $month, (int) $day, (int) $year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null;
    }

    private function hour(string $value, string $minute): ?int
    {
        if (! preg_match('/^(\d{1,2})(?::(\d{2}))?(?::\d{2})?$/', $value, $parts)) {
            return null;
        }
        if ((int) ($parts[2] ?? 0) !== 0 || (int) $minute !== 0) {
            $this->fail(__('The file is quarter-hourly. Download the hourly consumption instead.'));
        }

        return (int) $parts[1] <= 25 ? (int) $parts[1] : null;
    }

    /**
     * El separador decimal es el mismo en todo el fichero, así que se decide una vez.
     *
     * @param  list<list<string|null>>  $rows
     * @param  array<string, int>  $columns
     */
    private function usesDecimalComma(array $rows, array $columns): bool
    {
        foreach ($rows as $row) {
            foreach (self::ENERGIES as $energy) {
                if (isset($columns[$energy]) && str_contains((string) ($row[$columns[$energy]] ?? ''), ',')) {
                    return true;
                }
            }
        }

        return false;
    }

    /** Falso si no es un número igual o mayor que cero. */
    private function energy(string $value, bool $comma, int $divisor): float|false
    {
        $pattern = $comma ? '/^(\d+|\d{1,3}(\.\d{3})+)(,\d+)?$/' : '/^\d+(\.\d+)?$/';
        if (! preg_match($pattern, $value)) {
            return false;
        }
        $number = (float) ($comma ? strtr($value, ['.' => '', ',' => '.']) : $value) / $divisor;

        return $number < 1_000_000 ? round($number, 6) : false;
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
