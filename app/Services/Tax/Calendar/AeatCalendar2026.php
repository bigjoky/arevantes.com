<?php

namespace App\Services\Tax\Calendar;

use Carbon\CarbonImmutable;

/**
 * AEAT taxpayer calendar 2026, transcribed only from the official pages cited per entry (consulted 03/12/2026).
 * Models, periods or kinds that the cited pages do not show are deliberately absent: absence means "not available".
 */
final class AeatCalendar2026
{
    public const CALENDAR_YEAR = 2026;

    public const VERSION = 'aeat-calendar-2026-v1';

    public const CONSULTED_ON = '2026-12-03';

    /** Plazos de presentación y domiciliación (AEAT, actualizado 07/10/2026). */
    public const DIRECT_DEBIT_PAGE = 'https://sede.agenciatributaria.gob.es/Sede/ayuda/calendario-contribuyente/calendario-contribuyente-2026/plazos-presentacion-autoliquidaciones-domiciliacion-bancaria.html';

    /** «Hasta el 30 de enero» (AEAT, actualizado 28/01/2026). */
    public const JANUARY_30_PAGE = 'https://sede.agenciatributaria.gob.es/Sede/ayuda/calendario-contribuyente/calendario-contribuyente-2026/calendario-anual/enero/hasta-30-enero.html';

    /** «Hasta el 1 de febrero de 2027» (AEAT, calendario 2026 simplificado, actualizado 16/12/2025). */
    public const FEBRUARY_1_2027_PAGE = 'https://sede.agenciatributaria.gob.es/Sede/ayuda/contenidos-lectura-facil/calendario-contribuyente-2026-simplificado-personas-fisicas/calendario-anual/febrero-2027/hasta-1-febrero-2027.html';

    public const CONDITION_CALENDAR_YEAR_TAX_PERIOD = 'tax_period_matches_calendar_year';

    private const SOURCES = [
        self::DIRECT_DEBIT_PAGE => '2026-10-07',
        self::JANUARY_30_PAGE => '2026-01-28',
        self::FEBRUARY_1_2027_PAGE => '2025-12-16',
    ];

    /** Monthly end days by period (12 = December 2025), as [direct debit, filing]. */
    private const MONTHLY_303 = [
        '12' => ['01-27', '01-30'], '01' => ['02-25', '03-02'], '02' => ['03-25', '03-30'], '03' => ['04-27', '04-30'],
        '04' => ['05-27', '06-01'], '05' => ['06-25', '06-30'], '06' => ['07-27', '07-30'], '07' => ['08-26', '08-31'],
        '08' => ['09-25', '09-30'], '09' => ['10-27', '10-30'], '10' => ['11-25', '11-30'], '11' => ['12-24', '12-30'],
    ];

    private const MONTHLY_WITHHOLDING = [
        '12' => ['01-15', '01-20'], '01' => ['02-17', '02-20'], '02' => ['03-16', '03-20'], '03' => ['04-15', '04-20'],
        '04' => ['05-15', '05-20'], '05' => ['06-17', '06-22'], '06' => ['07-15', '07-20'], '07' => ['08-17', '08-20'],
        '08' => ['09-16', '09-21'], '09' => ['10-15', '10-20'], '10' => ['11-17', '11-20'], '11' => ['12-16', '12-21'],
    ];

    private const QUARTERLY_303 = ['4T' => ['01-27', '01-30'], '1T' => ['04-15', '04-20'], '2T' => ['07-15', '07-20'], '3T' => ['10-15', '10-20']];

    private const QUARTERLY_WITHHOLDING = ['4T' => ['01-15', '01-20'], '1T' => ['04-15', '04-20'], '2T' => ['07-15', '07-20'], '3T' => ['10-15', '10-20']];

    /** @return list<array<string, mixed>> */
    public static function entries(): array
    {
        $entries = [];
        foreach (['303' => [self::QUARTERLY_303, self::MONTHLY_303], '111' => [self::QUARTERLY_WITHHOLDING, self::MONTHLY_WITHHOLDING],
            '115' => [self::QUARTERLY_WITHHOLDING, self::MONTHLY_WITHHOLDING]] as $model => [$quarterly, $monthly]) {
            foreach (['quarterly' => $quarterly, 'monthly' => $monthly] as $periodicity => $periods) {
                foreach ($periods as $period => [$directDebit, $filing]) {
                    $period = (string) $period; // PHP turns numeric keys such as '12' into integers.
                    $fiscalYear = in_array($period, ['4T', '12'], true) ? 2025 : 2026;
                    // Every window on the cited page opens on day 1 of the month after the period ends.
                    $lastMonth = str_ends_with($period, 'T') ? 3 * (int) $period[0] : (int) $period;
                    $opens = CarbonImmutable::create($fiscalYear, $lastMonth, 1)->addMonth()->toDateString();
                    foreach (['direct_debit' => $directDebit, 'filing' => $filing] as $kind => $end) {
                        $entries[] = self::entry((string) $model, $fiscalYear, $period, $periodicity, $kind,
                            $opens, '2026-'.$end, null, self::DIRECT_DEBIT_PAGE);
                    }
                }
            }
        }
        // The cited page gives only the closing day ("hasta el"): the opening day is not invented.
        $entries[] = self::entry('390', 2025, '0A', 'annual', 'filing', null, '2026-01-30', null, self::JANUARY_30_PAGE);
        $entries[] = self::entry('303', 2026, '4T', 'quarterly', 'filing', null, '2027-02-01', null, self::FEBRUARY_1_2027_PAGE);
        foreach (['direct_debit' => '2026-07-22', 'filing' => '2026-07-27'] as $kind => $end) {
            $entries[] = self::entry('200', 2025, '0A', 'annual', $kind, '2026-07-01', $end,
                self::CONDITION_CALENDAR_YEAR_TAX_PERIOD, self::DIRECT_DEBIT_PAGE);
        }

        return $entries;
    }

    private static function entry(string $model, int $fiscalYear, string $period, string $periodicity, string $kind,
        ?string $starts, string $ends, ?string $condition, string $url): array
    {
        $entry = ['calendar_year' => self::CALENDAR_YEAR, 'model' => $model, 'fiscal_year' => $fiscalYear, 'period' => $period,
            'periodicity' => $periodicity, 'deadline_kind' => $kind, 'starts_on' => $starts, 'ends_on' => $ends,
            'condition' => $condition, 'source_url' => $url, 'source_updated_on' => self::SOURCES[$url]];
        $entry['source_hash'] = hash('sha256', json_encode($entry, JSON_THROW_ON_ERROR));

        return $entry;
    }
}
