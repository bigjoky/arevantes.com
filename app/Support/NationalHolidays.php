<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Public holidays kept in the whole of Spain, as in the yearly list of the BOE. One that falls on
 * a Sunday is left out: each region decides whether it moves to another day.
 */
class NationalHolidays
{
    private const FIXED = [
        '01-01' => 'Año Nuevo',
        '01-06' => 'Epifanía del Señor',
        '05-01' => 'Fiesta del Trabajo',
        '08-15' => 'Asunción de la Virgen',
        '10-12' => 'Fiesta Nacional de España',
        '11-01' => 'Todos los Santos',
        '12-06' => 'Día de la Constitución Española',
        '12-08' => 'Inmaculada Concepción',
        '12-25' => 'Natividad del Señor',
    ];

    /** @return array<string, string> Name by date (Y-m-d), in order. */
    public static function for(int $year): array
    {
        $days = [self::easter($year)->subDays(2)->toDateString() => 'Viernes Santo'];
        foreach (self::FIXED as $day => $name) {
            if (! CarbonImmutable::parse("$year-$day")->isSunday()) {
                $days["$year-$day"] = $name;
            }
        }
        ksort($days);

        return $days;
    }

    /** Anonymous Gregorian algorithm; easter_date() needs an extension that may be missing. */
    private static function easter(int $year): CarbonImmutable
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $h = (19 * $a + $b - intdiv($b, 4) - intdiv($b - intdiv($b + 8, 25) + 1, 3) + 15) % 30;
        $l = (32 + 2 * ($b % 4) + 2 * intdiv($c, 4) - $h - $c % 4) % 7;
        $n = $h + $l - 7 * intdiv($a + 11 * $h + 22 * $l, 451) + 114;

        return CarbonImmutable::create($year, intdiv($n, 31), $n % 31 + 1);
    }
}
