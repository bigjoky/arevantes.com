<?php

namespace App\Services\Tax;

use App\Models\CompanyProfile;
use Brick\Math\BigDecimal;

/**
 * What a current, reviewed census implies for boxes the ERP does not calculate. Instructions for model 303 (2025):
 * box 65 is 100 % for taxpayers that do not pay jointly to the State and the Haciendas Forales, and box 66 "coincidirá
 * con el de la casilla 64" except for them. Record layouts DR303e24 to DR303e26v101 reserve box 68 for joint taxation.
 * Box 44 regularizes the definitive prorrata percentage, so it only exists for taxpayers under a prorrata.
 * Without a current reviewed census, or with a territory or prorrata the ERP does not model, nothing is concluded.
 */
final class Model303CensusRules
{
    /** @return list<array{box: string, rule: string, status: string, expected: ?string, declared: ?string, reason: ?string}> */
    public function check(?CompanyProfile $company, int $year, array $declared): array
    {
        $census = $company ? app(CompanyCensus::class)->check($company, $year) : ['current' => false, 'settings' => null];
        $settings = $census['current'] ? $census['settings'] : null;
        $common = ($settings['territory'] ?? null) === 'common';
        $territoryReason = $settings === null ? 'census_not_reviewed' : 'territory_not_common';
        $checks = [
            $common ? $this->expect('65', '65 = 100', '100', $declared) : $this->unavailable('65', '65 = 100', $declared, $territoryReason),
            $common ? $this->expect('66', '66 = 64', $declared['64'] ?? null, $declared, '64')
                : $this->unavailable('66', '66 = 64', $declared, $territoryReason),
            $common ? $this->expect('68', '68 not applicable', '0', $declared, blankAllowed: true)
                : $this->unavailable('68', '68 not applicable', $declared, $territoryReason),
        ];
        $checks[] = match ($settings['prorrata'] ?? null) {
            'none' => $this->expect('44', '44 not applicable', '0', $declared, blankAllowed: true),
            null => $this->unavailable('44', '44 not applicable', $declared, 'census_not_reviewed'),
            // A definitive prorrata needs exempt operations told apart from the rest; the ERP cannot do that.
            default => $this->unavailable('44', '44 not applicable', $declared, 'prorrata_not_modelled'),
        };

        return $checks;
    }

    private function expect(string $box, string $rule, ?string $expected, array $declared, ?string $from = null, bool $blankAllowed = false): array
    {
        $value = $declared[$box] ?? null;
        if ($expected === null) {
            // The reference box ($from) is blank on the record: nothing to compare with.
            return ['box' => $box, 'rule' => $rule, 'status' => 'incomplete', 'expected' => null, 'declared' => $value, 'reason' => 'box_'.$from.'_not_declared'];
        }
        $expected = (string) BigDecimal::of($expected)->toScale(2);
        $status = match (true) {
            $value === null && $blankAllowed => 'matches',
            $value === null => 'incomplete',
            BigDecimal::of($value)->isEqualTo(BigDecimal::of($expected)) => 'matches',
            default => 'differs',
        };

        return ['box' => $box, 'rule' => $rule, 'status' => $status, 'expected' => $expected, 'declared' => $value,
            'reason' => $status === 'incomplete' ? 'box_'.$box.'_not_declared' : null];
    }

    private function unavailable(string $box, string $rule, array $declared, string $reason): array
    {
        return ['box' => $box, 'rule' => $rule, 'status' => 'unavailable', 'expected' => null, 'declared' => $declared[$box] ?? null, 'reason' => $reason];
    }
}
