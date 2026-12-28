<?php

namespace App\Services\Energy;

use Carbon\CarbonInterface;

/**
 * Periodos horarios de los peajes en la Península: Circular 3/2020 de la CNMC,
 * artículo 7 (BOE-A-2020-1066). Baleares, Canarias, Ceuta y Melilla tienen otros.
 */
class TariffSchedule
{
    /** Festivos nacionales de fecha fija y no sustituibles, y el 6 de enero, que la Circular nombra aparte. */
    private const HOLIDAYS = ['01-01', '01-06', '05-01', '08-15', '10-12', '11-01', '12-06', '12-08', '12-25'];

    /** Periodo de las horas punta de cada mes; las llanas llevan el siguiente. */
    private const PEAK_BY_MONTH = [1 => 1, 2 => 1, 3 => 2, 4 => 4, 5 => 4, 6 => 3, 7 => 1, 8 => 3, 9 => 3, 10 => 4, 11 => 2, 12 => 1];

    /** @return list<string> */
    public static function periods(string $tariff): array
    {
        return $tariff === '2.0TD' ? ['P1', 'P2', 'P3'] : ['P1', 'P2', 'P3', 'P4', 'P5', 'P6'];
    }

    /** Periodo de la hora local que empieza en ese momento. */
    public static function period(CarbonInterface $local, string $tariff): string
    {
        $hour = $local->hour;
        $offPeak = $hour < 8 || $local->isWeekend() || in_array($local->format('m-d'), self::HOLIDAYS, true);
        if ($tariff === '2.0TD') {
            return match (true) {
                $offPeak => 'P3',
                ($hour >= 10 && $hour < 14) || ($hour >= 18 && $hour < 22) => 'P1',
                default => 'P2',
            };
        }
        if ($offPeak) {
            return 'P6';
        }
        $peak = ($hour >= 9 && $hour < 14) || ($hour >= 18 && $hour < 22);

        return 'P'.(self::PEAK_BY_MONTH[$local->month] + ($peak ? 0 : 1));
    }
}
