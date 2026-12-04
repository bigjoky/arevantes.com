<?php

namespace App\Services\Tax;

use App\Models\CompanyProfile;

/**
 * Whether the company must file the 390 for a fiscal year, judged only from a current reviewed census. Instructions
 * for the 390 (2024 and 2025): taxpayers keeping their VAT books through the SII (REDEME, large companies, VAT groups
 * and voluntary SII) are exonerated, as are quarterly taxpayers paying only in territorio común whose activity is under
 * the simplified regime and/or consists of leasing urban real estate; those must then complete the annual section of
 * their last 303. Taxpayers without periodic returns are not obliged.
 *
 * The census does not record whether the activity is solely leasing. The user stated on 04/12/2026 that Arevantes
 * installs photovoltaic, electrical, alarm and video-surveillance systems, with occasional parcel transport, so the
 * leasing exoneration does not apply to it; that statement is the basis kept with every "obliged" answer.
 */
final class Model390Obligation
{
    public const ACTIVITY_BASIS = 'activity_not_only_urban_leasing_confirmed_04_12_2026';

    /** @return array{status: string, reason: string, census_version_id: ?int, basis: ?string} */
    public function check(?CompanyProfile $company, int $year): array
    {
        $census = $company ? app(CompanyCensus::class)->check($company, $year) : ['current' => false, 'version_id' => null];
        $result = fn (string $status, string $reason, ?string $basis = null) => ['status' => $status, 'reason' => $reason,
            'census_version_id' => $census['version_id'] ?? null, 'basis' => $basis];
        if (! $census['current']) {
            return $result('unavailable', 'census_not_reviewed');
        }
        $settings = $census['settings'];

        return match (true) {
            $settings['model303'] === 'no' => $result('not_obliged', 'no_periodic_returns'),
            $settings['sii'] === 'yes' => $result('exonerated', 'sii'),
            $settings['redeme'] === 'yes' => $result('exonerated', 'redeme'),
            $settings['vat_regime'] === 'simplified' && $settings['periodicity'] === 'quarterly' && $settings['territory'] === 'common' => $result('exonerated', 'simplified_quarterly_common_territory'),
            // Part of the activity in another regime, or in foral territory: the exoneration needs a review.
            $settings['vat_regime'] !== 'general' || $settings['territory'] !== 'common' => $result('unavailable', 'regime_or_territory_not_modelled'),
            default => $result('obliged', 'general_regime_periodic_returns', self::ACTIVITY_BASIS),
        };
    }
}
