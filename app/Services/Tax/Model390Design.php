<?php

namespace App\Services\Tax;

/**
 * Official 390 designs by fiscal year. Boxes, captions and signs come only from the AEAT record layout of each year
 * (database/data/model390), generated without edits; formulas come only from the instructions of that year.
 * Record layouts DR390e2024 and DR390e2025 share their 375 boxes and captions; DR390e2026 adds box 112 (payment on
 * account for fuel deliveries). The 2026 instructions are not published yet (consulted 04/12/2026), so 2026 is
 * provisional and its formulas are not checked. Consulted 04/12/2026.
 */
final class Model390Design
{
    private const LAYOUT = 'https://sede.agenciatributaria.gob.es/static_files/Sede/Disenyo_registro/DR_300_399/';

    public const INSTRUCTIONS_2025 = 'https://sede.agenciatributaria.gob.es/static_files/Sede/Procedimiento_ayuda/G412/Instrucciones_modelo_390-2025.pdf';

    public const INSTRUCTIONS_2024 = 'https://sede.agenciatributaria.gob.es/static_files/Sede/Procedimiento_ayuda/G412/instr390.pdf';

    /**
     * "Declaración sustitutiva" and "sustitutiva por rectificación de cuotas deducidas en caso de concurso de
     * acreedores (art. 80.Tres LIVA)", page 1 of every cited layout. The 390 has no complementary filing.
     */
    public const FILING_KINDS = ['original', 'substitute', 'substitute_insolvency'];

    /**
     * Formulas the instructions of 2024 and 2025 state literally (identical in both). Formula 34 is printed with
     * "+46" between 678 and 648 in both years; box 46 is the insolvency modification of the equivalence surcharge,
     * which formula 47 already adds, while the criterio de caja 10 % quota (646) is missing. It is read as 646.
     */
    private const FORMULAS = [
        ['result' => '33', 'terms' => ['700', '667', '01', '702', '669', '03', '05', '704', '671', '500', '706', '673', '502', '504',
            '708', '675', '643', '710', '677', '645', '647', '712', '679', '07', '714', '681', '09', '11', '13', '716', '683', '21',
            '718', '685', '23', '25', '720', '687', '545', '722', '689', '547', '551', '27', '29', '649', '31']],
        ['result' => '34', 'terms' => ['701', '668', '02', '703', '670', '04', '06', '705', '672', '501', '707', '674', '503', '505',
            '709', '676', '644', '711', '678', '646', '648', '713', '680', '08', '715', '682', '10', '12', '14', '717', '684', '22',
            '719', '686', '24', '26', '721', '688', '546', '723', '690', '548', '552', '28', '30', '650', '32']],
        ['result' => '47', 'terms' => ['34', '664', '692', '36', '666', '694', '600', '602', '42', '44', '46']],
        ['result' => '84', 'terms' => ['65', '83', '658']],
        ['result' => '86', 'terms' => ['84', '659', '-85']],
        ['result' => '108', 'terms' => ['99', '653', '103', '104', '105', '110', '100', '101', '102', '125', '126', '127', '128',
            '227', '228', '-106', '-107']],
    ];

    /**
     * Rate breakdowns of the layout (base box, quota box) by rate; identical in the three layouts. Rates without a
     * box in a section (e.g. 0 % in the deductions) are simply absent.
     */
    public const RATES = [
        'accrued_ordinary' => ['0' => ['700', '701'], '2' => ['667', '668'], '4' => ['01', '02'], '5' => ['702', '703'], '7.5' => ['669', '670'], '10' => ['03', '04'], '21' => ['05', '06']],
        'accrued_intra_goods' => ['0' => ['716', '717'], '2' => ['683', '684'], '4' => ['21', '22'], '5' => ['718', '719'], '7.5' => ['685', '686'], '10' => ['23', '24'], '21' => ['25', '26']],
        'accrued_intra_services' => ['0' => ['720', '721'], '2' => ['687', '688'], '4' => ['545', '546'], '5' => ['722', '723'], '7.5' => ['689', '690'], '10' => ['547', '548'], '21' => ['551', '552']],
        'deductible_domestic_current' => ['2' => ['695', '696'], '4' => ['190', '191'], '5' => ['724', '725'], '7.5' => ['697', '698'], '10' => ['603', '604'], '21' => ['605', '606']],
        'deductible_domestic_investment' => ['2' => ['749', '750'], '4' => ['196', '197'], '5' => ['728', '729'], '7.5' => ['751', '752'], '10' => ['611', '612'], '21' => ['613', '614']],
        'deductible_intra_goods_current' => ['2' => ['765', '766'], '4' => ['214', '215'], '5' => ['736', '737'], '7.5' => ['767', '768'], '10' => ['627', '628'], '21' => ['629', '630']],
        'deductible_intra_goods_investment' => ['2' => ['769', '770'], '4' => ['220', '221'], '5' => ['738', '739'], '7.5' => ['771', '772'], '10' => ['631', '632'], '21' => ['633', '634']],
        'deductible_intra_services' => ['2' => ['773', '774'], '4' => ['587', '588'], '5' => ['740', '741'], '7.5' => ['775', '776'], '10' => ['635', '636'], '21' => ['637', '638']],
    ];

    /** Section totals (base, quota) of the rate breakdowns above, plus imports, which the layout also totals. */
    public const TOTALS = [
        'deductible_domestic_current' => ['48', '49'], 'deductible_domestic_investment' => ['50', '51'],
        'deductible_imports_current' => ['52', '53'], 'deductible_imports_investment' => ['54', '55'],
        'deductible_intra_goods_current' => ['56', '57'], 'deductible_intra_goods_investment' => ['58', '59'],
        'deductible_intra_services' => ['597', '598'],
    ];

    /** @var array<int, array> */
    private static array $layouts = [];

    public static function for(int $year): ?array
    {
        if (! in_array($year, [2024, 2025, 2026], true)) {
            return null;
        }
        $layout = self::$layouts[$year] ??= require database_path("data/model390/dr390e{$year}.php");
        $instructions = match ($year) {
            2024 => self::INSTRUCTIONS_2024,
            2025 => self::INSTRUCTIONS_2025,
            default => null,
        };

        return ['year' => $year, 'version' => $layout['version'], 'layout_sha256' => $layout['sha256'],
            'source' => self::LAYOUT.'archivos_'.substr((string) $year, 2).'/'.$layout['file'], 'instructions' => $instructions,
            'provisional' => $instructions === null, 'boxes' => $layout['boxes'], 'filing_kinds' => self::FILING_KINDS,
            'formulas' => $instructions === null ? [] : self::FORMULAS];
    }

    /** Boxes that may be typed from a filed 390 of the year; empty when there is no design. */
    public static function declaredBoxes(int $year): array
    {
        return array_map('strval', array_keys(self::for($year)['boxes'] ?? []));
    }

    /** Whether the layout types the box as signed (N); unsigned boxes (Num) never hold a negative amount. */
    public static function signed(int $year, string $box): bool
    {
        return (bool) (self::for($year)['boxes'][$box][1] ?? false);
    }

    /** The 390 boxes (base, quota) of a rate in a section, or null when the layout has no box for it. */
    public static function rateBoxes(string $section, float $rate): ?array
    {
        foreach (self::RATES[$section] as $candidate => $boxes) {
            if (abs((float) $candidate - $rate) < 0.001) {
                return $boxes;
            }
        }

        return null;
    }
}
