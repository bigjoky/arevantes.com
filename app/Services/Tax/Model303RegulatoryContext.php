<?php

namespace App\Services\Tax;

/** Published rule context is separate from whether this ERP can calculate a return. */
class Model303RegulatoryContext
{
    public function forYear(int $year): array
    {
        if ($year === 2024) {
            return [
                'year' => 2024,
                'status' => 'published_period_design',
                'return_calculation_available' => true,
                'source' => Model303Design::SOURCE_2024_1T_2T,
                'period_sources' => ['1T-2T' => Model303Design::SOURCE_2024_1T_2T, '3T' => Model303Design::SOURCE_2024_3T,
                    '4T' => Model303Design::SOURCE_2024_4T],
                'changes' => [[
                    'id' => 'aeat-303-2024-period-rates',
                    'status' => 'published_period_design',
                    'description' => 'AEAT 2024 instructions by period: 5 % in boxes 153-155 for 1T-3T; in 4T, 7.5 % in boxes 153-155 and 2 % in boxes 165-167.',
                    'calculable' => true,
                ]],
            ];
        }

        if ($year === 2025) {
            return [
                'year' => 2025,
                'status' => 'published_period_design',
                'return_calculation_available' => true,
                'source' => Model303Design::SOURCE_2025,
                'changes' => [],
            ];
        }

        if ($year === 2026) {
            return [
                'year' => 2026,
                'status' => 'published_period_design',
                'return_calculation_available' => true,
                'source' => 'https://www.boe.es/eli/es/o/2026/01/22/hac27',
                'changes' => [[
                    'id' => 'hac-27-2026-advance-payment-deduction',
                    'effective_from' => '2026-04-01',
                    'first_application' => ['quarterly' => '2026-2T', 'monthly' => '2026-02'],
                    'status' => 'published_data_contract_missing',
                    'description' => 'Specific deduction of the advance payment under section XI.3.b of the VAT Law annex in the return including the subsequent guaranteed taxable, non-exempt delivery.',
                    'calculable' => false,
                    'missing_data' => ['qualifying_payment_legal_basis', 'guarantee_reference', 'subsequent_delivery', 'payment_amount_and_period'],
                ]],
            ];
        }

        if ($year === 2027) {
            return [
                'year' => 2027,
                'status' => 'statutory_changes_published_form_design_unavailable',
                'return_calculation_available' => false,
                'source' => 'https://www.boe.es/diario_boe/txt.php?id=BOE-A-2026-24701',
                'changes' => [[
                    'id' => 'rdl-43-2026-annual-small-business-regime',
                    'effective_from' => '2027-01-01',
                    'status' => 'published_census_and_formal_rules_incomplete_in_erp',
                    'description' => 'Annual VAT return regime for qualifying small businesses/professionals; option, eligibility, exclusions, annual liquidation period and three advance payments are defined in RDL 43/2026.',
                    'calculable' => false,
                    'requires_explicit_census' => true,
                    'requires_official_303_design' => true,
                    'legal_scope' => [
                        'eligible_taxpayer' => 'Natural persons and IRPF income-attribution entities whose members/participants are all natural persons.',
                        'turnover_ceiling_eur' => 85000,
                        'liquidation_period' => 'calendar_year',
                        'advance_payment_months' => ['April', 'July', 'October'],
                        'advance_payment_reference' => 'Prior-year annual VAT liability under statutory reference rules; zero on non-positive reference or qualifying activity start.',
                        'excluded_regimes' => ['simplified', 'group_of_entities', 'cash_accounting'],
                        'option_source' => 'census_declaration',
                        'minimum_renunciation_years' => 3,
                    ],
                ]],
                'casillas' => 'unavailable',
            ];
        }

        return [
            'year' => $year,
            'status' => 'unsupported',
            'return_calculation_available' => false,
            'source' => null,
            'changes' => [],
        ];
    }
}
