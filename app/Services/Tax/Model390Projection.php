<?php

namespace App\Services\Tax;

/**
 * The ERP's read-only 390 candidates for a fiscal year. Built from the same documents and reviews as the four
 * quarterly 303 previews (so every deduction falls in the year its review states), re-aggregated by rate as the
 * 390 layout asks; the results of the 303s are never summed. Only boxes the ERP can support are produced: zero-rated
 * and exempt supplies, the equivalence surcharge, special regimes, prorrata, the volume of operations and the rate
 * breakdown of imports (a customs declaration may mix rates) are not calculated.
 */
final class Model390Projection
{
    public function __construct(private readonly Model303Projection $quarters) {}

    public function make(int $year): array
    {
        $design = Model390Design::for($year);
        if (! $design) {
            return ['year' => $year, 'supported' => false, 'ready' => false, 'boxes' => []];
        }
        $cents = [];
        $pending = ['issued' => 0, 'received' => 0, 'zero_rate' => 0, 'rate_without_box' => 0, 'unsupported_quarters' => []];
        $add = function (?array $boxes, float $base, float $vat) use (&$cents, &$pending): void {
            if ($boxes === null) {
                // Counted, never dropped silently: the row has no rate or a rate without a 390 box.
                $pending['rate_without_box']++;

                return;
            }
            $cents[$boxes[0]] = ($cents[$boxes[0]] ?? 0) + (int) round($base * 100);
            $cents[$boxes[1]] = ($cents[$boxes[1]] ?? 0) + (int) round($vat * 100);
        };
        foreach ([1, 2, 3, 4] as $quarter) {
            $preview = $this->quarters->make($year, $quarter)['preview'];
            if (! ($preview['supported'] ?? false)) {
                $pending['unsupported_quarters'][] = $quarter;

                continue;
            }
            $pending['issued'] += count($preview['pendingIssued']);
            $pending['received'] += count($preview['pendingReceived']);
            $pending['zero_rate'] += $preview['zero_rate']['documents'] ?? 0;
            foreach ($preview['groups'] as $group) {
                foreach ($group['documents'] as $row) {
                    // Rectifying documents are modifications (303 boxes 14-15, 390 boxes 29-30), never split by rate.
                    $boxes = $group['rate'] === null ? ['29', '30'] : Model390Design::rateBoxes('accrued_ordinary', (float) $group['rate']);
                    $add($boxes, (float) $row['base'], (float) $row['vat']);
                }
            }
            foreach ($preview['deductions'] as $group) {
                $section = $group['base_box'] === '28' ? 'deductible_domestic_current' : 'deductible_domestic_investment';
                foreach ($group['documents'] as $row) {
                    $add($this->deductible($section, $row['rate'] ?? null), (float) $row['base'], (float) $row['deductible_vat']);
                }
            }
            foreach ($preview['self_assessed']['accrued'] ?? [] as $group) {
                foreach ($group['documents'] as $row) {
                    $boxes = match ($row['operation_kind']) {
                        'intra_eu_goods' => Model390Design::rateBoxes('accrued_intra_goods', (float) $row['rate']),
                        'intra_eu_services' => Model390Design::rateBoxes('accrued_intra_services', (float) $row['rate']),
                        // Other reverse charge (art. 84.Uno.2.º and 4.º LIVA) is reported as a total.
                        default => ['27', '28'],
                    };
                    $add($boxes, (float) $row['base'], (float) $row['vat']);
                }
            }
            foreach ($preview['self_assessed']['deductions'] ?? [] as $group) {
                foreach ($group['documents'] as $row) {
                    $section = match (true) {
                        $row['operation_kind'] === 'intra_eu_services' => 'deductible_intra_services',
                        $row['operation_kind'] === 'intra_eu_goods' && $row['investment'] => 'deductible_intra_goods_investment',
                        $row['operation_kind'] === 'intra_eu_goods' => 'deductible_intra_goods_current',
                        // Confirmed by the user on 04/12/2026: other reverse charge is deducted as an interior operation.
                        $row['investment'] => 'deductible_domestic_investment',
                        default => 'deductible_domestic_current',
                    };
                    $add($this->deductible($section, $row['rate']), (float) $row['base'], (float) $row['deductible_vat']);
                }
            }
            foreach ($preview['imports']['deductions'] ?? [] as $group) {
                // Only totals: the rate breakdown of a customs declaration is not reviewed.
                $section = $group['base_box'] === '32' ? 'deductible_imports_current' : 'deductible_imports_investment';
                foreach ($group['documents'] as $row) {
                    $add(Model390Design::TOTALS[$section], (float) $row['base'], (float) $row['deductible_vat']);
                }
            }
        }
        // Section totals are the sum of their rate boxes; imports were added to their totals directly.
        foreach (Model390Design::TOTALS as $section => $totalBoxes) {
            if (! isset(Model390Design::RATES[$section])) {
                continue;
            }
            foreach (Model390Design::RATES[$section] as $boxes) {
                foreach ([0, 1] as $index) {
                    if (isset($cents[$boxes[$index]])) {
                        $cents[$totalBoxes[$index]] = ($cents[$totalBoxes[$index]] ?? 0) + $cents[$boxes[$index]];
                    }
                }
            }
        }
        $boxes = [];
        foreach ($this->calculatedBoxes() as $box) {
            $boxes[$box] = isset($cents[$box]) ? (float) ($cents[$box] / 100) : null;
        }

        return ['year' => $year, 'supported' => true, 'version' => $design['version'], 'provisional' => $design['provisional'],
            // A year still running, or one with quarters the ERP cannot project, is never complete.
            'year_complete' => today()->gt(sprintf('%04d-12-31', $year)) && $pending['unsupported_quarters'] === [],
            'boxes' => $boxes, 'pending' => $pending, 'ready' => false];
    }

    /** Every box this projection may fill; any other box of the layout is not calculated by the ERP. */
    public function calculatedBoxes(): array
    {
        $boxes = ['27', '28', '29', '30'];
        foreach (Model390Design::RATES as $section => $rates) {
            foreach ($rates as $rate => $pair) {
                // 0 % is zero-rated or exempt: the ERP cannot tell them apart.
                if ((float) $rate !== 0.0) {
                    array_push($boxes, ...$pair);
                }
            }
        }
        foreach (Model390Design::TOTALS as $pair) {
            array_push($boxes, ...$pair);
        }

        return array_values(array_unique($boxes));
    }

    /** A deductible row without a rate in the layout (or with none at all) is left out instead of being guessed. */
    private function deductible(string $section, mixed $rate): ?array
    {
        return $rate === null ? null : Model390Design::rateBoxes($section, (float) $rate);
    }
}
