<?php

namespace App\Services\Tax;

/**
 * Official 303 designs by fiscal year and quarter (régimen general, devengo and deducible boxes used by the ERP).
 * Each version mirrors only what the cited AEAT instructions state for that period; a year never inherits another
 * year's boxes or rates. Consulted 03/12/2026.
 */
final class Model303Design
{
    private const BASE = 'https://sede.agenciatributaria.gob.es/Sede/todas-gestiones/impuestos-tasas/iva/modelo-303-iva-autoliquidacion_/';

    public const SOURCE_2024_1T_2T = self::BASE.'instrucciones.html';

    public const SOURCE_2024_3T = self::BASE.'instrucciones/instrucciones-09-12-3t-4t-2024.html';

    public const SOURCE_2024_4T = self::BASE.'instrucciones/instrucciones-4t-2024.html';

    public const SOURCE_2025 = self::BASE.'instrucciones-2025.html';

    public const SOURCE_2026_1T = self::BASE.'instrucciones-2026.html';

    public const SOURCE_2026_2T_4T = self::BASE.'instrucciones-2026/instrucciones-02-12-2t-4t-2026.html';

    /** Rates common to every supported design, kept first and in this order for existing consumers. */
    private const COMMON = [
        ['base_box' => '01', 'rate_box' => '02', 'vat_box' => '03', 'rate' => 4],
        ['base_box' => '04', 'rate_box' => '05', 'vat_box' => '06', 'rate' => 10],
        ['base_box' => '07', 'rate_box' => '08', 'vat_box' => '09', 'rate' => 21],
    ];

    /** Boxes 14-15: modifications are never broken down by rate. */
    public const MODIFICATIONS = ['base_box' => '14', 'rate_box' => null, 'vat_box' => '15', 'rate' => null];

    /** Boxes 150-152 (0 %): a 0 % document may be a zero-rated supply or an exempt one; the ERP cannot tell them apart. */
    public const ZERO_RATE_BOXES = ['150', '151', '152'];

    /** Deductible boxes 28-31 (range "28 a 39" of every cited version) that the ERP calculates. */
    public const DEDUCTION_BOXES = ['28', '29', '30', '31'];

    /**
     * Boxes captioned identically in record layouts DR303e24, DR303e24v200, DR303e25 and DR303e26v101: intra-EU
     * acquisitions 10-11, other reverse charge 12-13, imports 32-35, intra-EU deductions 36-39, rectified deductions
     * 40-41 and the totals 27 ("Total cuota devengada") and 45 ("Total a deducir").
     */
    public const LAYOUT_BOXES = ['10', '11', '12', '13', '27', '32', '33', '34', '35', '36', '37', '38', '39', '40', '41', '45'];

    /**
     * Result boxes common to every cited version (46, 64, 66, 69, 71, 77, 78, 87, 110), plus those only filled in
     * a corrective filing (70, 109) or only in an autoliquidación rectificativa (108, 111). 27 and 45 are only in the
     * record layouts (see LAYOUT_BOXES).
     */
    public const RESULT_BOXES = ['46', '64', '66', '69', '71', '77', '78', '87', '110'];

    /**
     * Captioned identically in the four record layouts and kept so that a filed return can be recorded whole:
     * 44 "Regularización por aplicación del porcentaje definitivo de prorrata", 65 "% Atribuible a la Administración del
     * Estado" and 68 "Resultado de la regularización anual" (joint taxation with the Haciendas Forales only). The ERP
     * calculates none of them; Model303CensusRules states what a reviewed census implies for them.
     */
    public const CENSUS_BOXES = ['44', '65', '68'];

    public const CORRECTION_BOXES = ['70', '109'];

    public const RECTIFYING_BOXES = ['108', '111'];

    /**
     * Corrective filings described by each version: complementaria until 2024 (still listed in 3T-4T 2024) and
     * autoliquidación rectificativa from 3T 2024. No cited version describes a "sustitutiva".
     *
     * @return list<string>
     */
    public static function filingKinds(int $year, int $quarter): array
    {
        return match (true) {
            self::for($year, $quarter) === null => [],
            $year === 2024 && $quarter <= 2 => ['original', 'complementary'],
            $year === 2024 => ['original', 'complementary', 'rectifying'],
            default => ['original', 'rectifying'],
        };
    }

    /**
     * Boxes a filed declaration of this design may record; rate boxes are fixed by the design and not typed.
     *
     * @return list<string>
     */
    public static function declaredBoxes(int $year, int $quarter, string $kind): array
    {
        $design = self::for($year, $quarter);
        if (! $design || ! in_array($kind, self::filingKinds($year, $quarter), true)) {
            return [];
        }
        $boxes = [];
        foreach ([...$design['rates'], self::MODIFICATIONS] as $group) {
            array_push($boxes, $group['base_box'], $group['vat_box']);
        }

        return [...$boxes, self::ZERO_RATE_BOXES[0], self::ZERO_RATE_BOXES[2], ...self::DEDUCTION_BOXES, ...self::LAYOUT_BOXES, ...self::RESULT_BOXES, ...self::CENSUS_BOXES,
            ...($kind === 'original' ? [] : self::CORRECTION_BOXES),
            ...($kind === 'rectifying' ? self::RECTIFYING_BOXES : []),
            ...($design['special_payment_box'] ? ['112'] : [])];
    }

    /**
     * Quarterly design that the AEAT instructions apply to a calendar month. Pages: 2024 "01 a 08, 1T y 2T",
     * "09 a 12 y 3T" (5 % only "Para 09/3T") and 4T ("Para 10 a 12/4T": 2 % and 7.5 %); 2025 a single version;
     * 2026 "01-1T" and "02 a 12 y 2T a 4T".
     */
    public static function quarterForMonth(int $year, int $month): ?int
    {
        return match (true) {
            $month < 1 || $month > 12 => null,
            $year === 2024 => $month <= 8 ? 1 : ($month === 9 ? 3 : 4),
            $year === 2025 => 1,
            $year === 2026 => $month === 1 ? 1 : 2,
            default => null,
        };
    }

    /**
     * Design for a quarterly ("1T".."4T") or monthly ("01".."12") period.
     *
     * @return array{version: string, source: string, rates: list<array<string, mixed>>, special_payment_box: bool}|null
     */
    public static function forPeriod(int $year, string $period): ?array
    {
        $quarter = self::designQuarter($year, $period);

        return $quarter ? self::for($year, $quarter) : null;
    }

    /** The quarter whose design governs the period, or null when the period has no official design. */
    public static function designQuarter(int $year, string $period): ?int
    {
        if (preg_match('/^([1-4])T$/D', $period, $match)) {
            return self::for($year, (int) $match[1]) ? (int) $match[1] : null;
        }

        return preg_match('/^(0[1-9]|1[0-2])$/D', $period) ? self::quarterForMonth($year, (int) $period) : null;
    }

    /** @return array{version: string, source: string, rates: list<array<string, mixed>>, special_payment_box: bool}|null */
    public static function for(int $year, int $quarter): ?array
    {
        $design = match (true) {
            $year === 2024 && in_array($quarter, [1, 2], true) => ['303-2024-1T-2T-v1', self::SOURCE_2024_1T_2T, [
                ['base_box' => '153', 'rate_box' => '154', 'vat_box' => '155', 'rate' => 5]], false],
            $year === 2024 && $quarter === 3 => ['303-2024-3T-v1', self::SOURCE_2024_3T, [
                ['base_box' => '153', 'rate_box' => '154', 'vat_box' => '155', 'rate' => 5]], false],
            $year === 2024 && $quarter === 4 => ['303-2024-4T-v1', self::SOURCE_2024_4T, [
                ['base_box' => '165', 'rate_box' => '166', 'vat_box' => '167', 'rate' => 2],
                ['base_box' => '153', 'rate_box' => '154', 'vat_box' => '155', 'rate' => 7.5]], false],
            // 2025 lists boxes 153-155 and 165-167 without a rate: they are not used.
            $year === 2025 && in_array($quarter, [1, 2, 3, 4], true) => ['303-2025-v1', self::SOURCE_2025, [], false],
            $year === 2026 && $quarter === 1 => ['303-2026-1T-v2', self::SOURCE_2026_1T, [], false],
            $year === 2026 && in_array($quarter, [2, 3, 4], true) => ['303-2026-2T-4T-v6', self::SOURCE_2026_2T_4T, [], true],
            default => null,
        };
        if (! $design) {
            return null;
        }
        [$version, $source, $extra, $special] = $design;

        return ['version' => $version, 'source' => $source, 'rates' => [...self::COMMON, ...$extra], 'special_payment_box' => $special];
    }
}
