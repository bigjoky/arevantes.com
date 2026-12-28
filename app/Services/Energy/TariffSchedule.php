<?php

namespace App\Services\Energy;

use Carbon\CarbonInterface;

/**
 * Periodos horarios de los peajes en cada territorio: Circular 3/2020 de la CNMC,
 * artículo 7 (BOE-A-2020-1066).
 */
class TariffSchedule
{
    /** Festivos nacionales de fecha fija y no sustituibles, y el 6 de enero, que la Circular nombra aparte. */
    private const HOLIDAYS = ['01-01', '01-06', '05-01', '08-15', '10-12', '11-01', '12-06', '12-08', '12-25'];

    /** Temporada de cada mes, de enero a diciembre: A alta, B media alta, M media (días B1), C baja. */
    private const SEASONS = [
        'peninsula' => 'AABCCMAMMCBA',
        'balearics' => 'MMCCBAAAABCM',
        'canaries' => 'MMMCCCAAAABB',
        'ceuta' => 'AAMCCCBAABMM',
        'melilla' => 'ABCCCMAAAMMB',
    ];

    /** Periodo de las horas punta y de las llanas en cada temporada. */
    private const PERIODS = [
        'peninsula' => ['A' => [1, 2], 'B' => [2, 3], 'M' => [3, 4], 'C' => [4, 5]],
        'balearics' => ['A' => [1, 2], 'B' => [2, 3], 'M' => [3, 4], 'C' => [4, 5]],
        'canaries' => ['A' => [1, 3], 'B' => [2, 3], 'M' => [2, 4], 'C' => [4, 5]],
        'ceuta' => ['A' => [1, 4], 'B' => [2, 3], 'M' => [2, 4], 'C' => [3, 5]],
        'melilla' => ['A' => [1, 2], 'B' => [2, 3], 'M' => [3, 4], 'C' => [4, 5]],
    ];

    /** @return list<string> */
    public static function periods(string $tariff): array
    {
        return $tariff === '2.0TD' ? ['P1', 'P2', 'P3'] : ['P1', 'P2', 'P3', 'P4', 'P5', 'P6'];
    }

    /** Territorio de unas coordenadas españolas, o null si quedan claramente fuera. Es un recuadro: no distingue Portugal ni el sur de Francia. */
    public static function zone(float $latitude, float $longitude): ?string
    {
        $within = fn (float $south, float $north, float $west, float $east) => $latitude >= $south && $latitude <= $north && $longitude >= $west && $longitude <= $east;

        return match (true) {
            $within(27.5, 29.5, -18.3, -13.3) => 'canaries',
            $within(35.85, 35.93, -5.42, -5.25) => 'ceuta',
            $within(35.24, 35.34, -3.02, -2.9) => 'melilla',
            $within(38.6, 40.15, 1.1, 4.4) => 'balearics',
            // Al sur de Murcia, la costa acaba en el cabo de Gata; más al este ya es Argelia.
            $within(37.3, 43.85, -9.35, 3.35), $within(35.98, 37.3, -9.35, -1.6) => 'peninsula',
            default => null,
        };
    }

    public static function timezone(string $zone): string
    {
        return $zone === 'canaries' ? 'Atlantic/Canary' : 'Europe/Madrid';
    }

    /** Periodo de la hora local que empieza en ese momento. */
    public static function period(CarbonInterface $local, string $tariff, string $zone): string
    {
        $hour = $local->hour;
        $offPeak = $hour < 8 || $local->isWeekend() || in_array($local->format('m-d'), self::HOLIDAYS, true);
        // En Ceuta y Melilla la punta de la tarde va una hora más tarde.
        $shift = in_array($zone, ['ceuta', 'melilla'], true) ? 1 : 0;
        $evening = $hour >= 18 + $shift && $hour < 22 + $shift;
        if ($tariff === '2.0TD') {
            return match (true) {
                $offPeak => 'P3',
                ($hour >= 10 + $shift && $hour < 14 + $shift) || $evening => 'P1',
                default => 'P2',
            };
        }
        if ($offPeak) {
            return 'P6';
        }
        $morning = $zone === 'peninsula' ? $hour >= 9 && $hour < 14 : $hour >= 10 && $hour < 15;
        [$peak, $flat] = self::PERIODS[$zone][self::SEASONS[$zone][$local->month - 1]];

        return 'P'.($morning || $evening ? $peak : $flat);
    }
}
