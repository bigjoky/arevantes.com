<?php

namespace App\Services\Tax;

use App\Models\CompanyProfile;

/**
 * Whether the company must file the 347 for a fiscal year, judged from a current reviewed census and the ERP's
 * candidates. Art. 32-33 RGAT: taxpayers keeping their VAT books through the SII are exonerated; otherwise the return
 * is due only if some party exceeds 3,005.06 euros (or cash above 6,000 euros) in the year. "Not obliged" is never
 * concluded from an incomplete year or while documents are pending review.
 */
final class Model347Obligation
{
    /** @return array{status: string, reason: string, census_version_id: ?int} */
    public function check(?CompanyProfile $company, int $year, ?array $projection = null): array
    {
        $census = $company ? app(CompanyCensus::class)->check($company, $year) : ['current' => false, 'version_id' => null];
        $result = fn (string $status, string $reason) => ['status' => $status, 'reason' => $reason, 'census_version_id' => $census['version_id'] ?? null];
        if (! $census['current']) {
            return $result('unavailable', 'census_not_reviewed');
        }
        $settings = $census['settings'];
        if ($settings['sii'] === 'yes') {
            return $result('exonerated', 'sii');
        }
        // Foral territories have their own return; the simplified regime and the cash-basis regime change what is declared.
        if ($settings['territory'] !== 'common' || $settings['vat_regime'] !== 'general' || $settings['cash_accounting'] !== 'no'
            || $settings['cash_recipient'] !== 'no') {
            return $result('unavailable', 'regime_or_territory_not_modelled');
        }
        $projection ??= app(Model347Projection::class)->make($year);
        if (! ($projection['supported'] ?? false)) {
            return $result('unavailable', 'design_not_available');
        }

        return match (true) {
            $projection['records'] !== [] => $result('obliged', 'party_above_threshold'),
            ! $projection['year_complete'] || $projection['pending'] !== [] => $result('unavailable', 'erp_incomplete'),
            default => $result('not_obliged', 'no_party_above_threshold'),
        };
    }
}
