<?php

namespace App\Services\Tax;

/** Read-only candidates, never a declaration or a substitute for fiscal classification. */
class Model303Preview
{
    public const FIRST_QUARTER_SOURCE = Model303Design::SOURCE_2026_1T;

    public const SOURCE = Model303Design::SOURCE_2026_2T_4T;

    /**
     * @param  array{rows?: list<array<string, mixed>>, reviewed_expense_ids?: list<int>}  $selfAssessed  Current reviews of
     *                                                                                                    self-assessed VAT (SelfAssessedVat::forQuarter) and the expenses they cover.
     * @param  array{rows?: list<array<string, mixed>>, reviewed_expense_ids?: list<int>}  $imports  Current import VAT reviews
     *                                                                                               (ImportVat::forQuarter) and the expenses they cover.
     */
    public function make(array $report, array $documents, array $classifications = [], array $selfAssessed = [], array $imports = []): array
    {
        // Each fiscal year and quarter uses only its own official design; nothing is reused across versions.
        $monthly = is_int($report['period']['month'] ?? null);
        $design = match (true) {
            $monthly => Model303Design::forPeriod((int) $report['period']['year'], sprintf('%02d', $report['period']['month'])),
            is_int($report['period']['quarter'] ?? null) => Model303Design::for((int) $report['period']['year'], $report['period']['quarter']),
            default => null,
        };
        $supported = $design !== null;
        // Keep 4 %, 10 %, 21 % and modifications at positions 0-3; design-specific rates follow.
        $rateGroups = $design ? $design['rates'] : array_slice(Model303Design::for(2026, 1)['rates'], 0, 3);
        $groups = [...array_slice($rateGroups, 0, 3), Model303Design::MODIFICATIONS, ...array_slice($rateGroups, 3)];
        $rates = [];
        foreach ($groups as $index => $group) {
            if ($group['rate'] !== null) {
                $rates[(string) (float) $group['rate']] = $index;
            }
        }
        $zeroRateDocuments = 0;
        foreach ($groups as &$group) {
            $group += ['base' => null, 'vat' => null, 'documents' => []];
        }
        unset($group);
        $pending = [];
        $issuedDiagnostics = [];
        foreach ($report['issued'] as $row) {
            $document = $documents[$row['source_id']] ?? [];
            $rate = (float) $row['rate'];
            $country = strtoupper(trim((string) ($document['country'] ?? '')));
            $rateIndex = $rates[(string) $rate] ?? null;
            $eligible = $supported && $row['source_type'] === 'sales_document'
                && $country === 'ES' && $rateIndex !== null
                && in_array($document['type'] ?? null, ['invoice', 'credit_note'], true);
            $issues = ($document['review_current'] ?? false) ? [] : ['classification_unverified', 'accrual_unverified'];
            if (($document['review_exists'] ?? false) && ! ($document['review_current'] ?? false)) {
                $issues[] = 'review_stale';
            }
            if (! $supported) {
                $issues[] = 'period_unsupported';
            }
            if ($row['source_type'] !== 'sales_document' || ! isset($document['type'])) {
                $issues[] = 'document_unidentified';
            }
            if ($country !== 'ES') {
                $issues[] = $country === '' ? 'customer_country_missing' : 'customer_country_non_es';
            }
            if ($rate === 0.0) {
                // Boxes 150-152 are for zero-rated supplies only; exempt operations go elsewhere.
                $issues[] = 'zero_rate_unverified';
                $zeroRateDocuments++;
            } elseif ($rateIndex === null) {
                $issues[] = 'rate_not_supported';
            }
            if (($document['type'] ?? null) === 'credit_note') {
                $issues[] = 'rectification_unverified';
            }
            if ($document['advance_indicator'] ?? false) {
                $issues[] = 'advance_indicator';
            }
            $eventCases = $document['event_evidence_cases'] ?? [];
            if (collect($eventCases)->contains(fn ($case) => $case['status'] === 'evidence_stale')) {
                $issues[] = 'event_evidence_stale';
            } elseif ($eventCases !== []) {
                $issues[] = 'event_evidence_unvalidated';
            }
            $issuedDiagnostics[] = [...$row, 'candidate' => $eligible, 'review_current' => (bool) ($document['review_current'] ?? false),
                'event_evidence_cases' => $eventCases, 'fiscal_issues' => array_values(array_unique($issues))];
            if (! $eligible) {
                $pending[] = $row;

                continue;
            }
            $index = $document['type'] === 'credit_note' ? 3 : $rateIndex;
            // Preserve the supplier/customer document's rounded amounts; do not recompute VAT.
            $groups[$index]['base'] = ($groups[$index]['base'] ?? 0) + (int) round((float) $row['base'] * 100);
            $groups[$index]['vat'] = ($groups[$index]['vat'] ?? 0) + (int) round((float) $row['vat'] * 100);
            $groups[$index]['documents'][] = $row;
        }
        foreach ($groups as &$group) {
            $group['base'] = $group['base'] === null ? null : $group['base'] / 100;
            $group['vat'] = $group['vat'] === null ? null : $group['vat'] / 100;
        }
        unset($group);

        $deductions = [
            ['base_box' => '28', 'vat_box' => '29', 'operation_class' => 'domestic_current', 'base' => null, 'vat' => null, 'documents' => []],
            ['base_box' => '30', 'vat_box' => '31', 'operation_class' => 'domestic_investment', 'base' => null, 'vat' => null, 'documents' => []],
        ];
        $pendingReceived = [];
        $deferredReceived = [];
        $selfReviewed = array_flip([...($selfAssessed['reviewed_expense_ids'] ?? []), ...($imports['reviewed_expense_ids'] ?? [])]);
        foreach ($report['received'] as $row) {
            // Handled by its self-assessed or import VAT review, in the periods that review states.
            if ($row['source_type'] === 'expense' && isset($selfReviewed[$row['source_id']])) {
                continue;
            }
            if ($monthly) {
                // Reviews record a deduction quarter, never a month: a quarter is not split across months.
                $pendingReceived[] = [...$row, 'fiscal_issues' => ['deduction_month_unavailable']];

                continue;
            }
            $classification = $classifications[$row['source_type'].':'.$row['source_id']] ?? [];
            $class = $classification['operation_class'] ?? null;
            if ($class === ExpenseFiscalReview::NOT_DEDUCTED && ($classification['current'] ?? false)) {
                continue;
            }
            $periodExplicit = filled($classification['registered_on'] ?? null) && app(FiscalDeductionPeriod::class)->supports((int) ($classification['deduction_year'] ?? 0), (int) ($classification['deduction_quarter'] ?? 0));
            if ($periodExplicit && in_array($row['source_type'], ['expense', 'purchase_document'], true) && ($classification['current'] ?? false)) {
                $row = [...$row, 'registered_on' => $classification['registered_on'] ?? null,
                    'deduction_year' => $classification['deduction_year'] ?? null,
                    'deduction_quarter' => $classification['deduction_quarter'] ?? null];
                if ($row['deduction_year'] !== $report['period']['year'] || $row['deduction_quarter'] !== $report['period']['quarter']) {
                    $deferredReceived[] = $row;

                    continue;
                }
            }
            if (! $supported || ! $periodExplicit || ! ($classification['current'] ?? false) || ! in_array($row['source_type'], ['expense', 'purchase_document'], true)
                || ! in_array($class, ['domestic_current', 'domestic_investment'], true)
                || (float) $row['vat'] <= 0 || (float) ($row['deductible_vat'] ?? -1) <= 0) {
                $pendingReceived[] = $row['source_type'] === 'purchase_document'
                    ? [...$row, 'fiscal_issues' => $classification['issues'] ?? ['purchase_review_pending']]
                    : $row;

                continue;
            }
            $index = $class === 'domestic_current' ? 0 : 1;
            // Bases are not prorated. Only the documented deductible quota is used.
            $deductions[$index]['base'] = ($deductions[$index]['base'] ?? 0) + (int) round((float) $row['base'] * 100);
            $deductions[$index]['vat'] = ($deductions[$index]['vat'] ?? 0) + (int) round((float) $row['deductible_vat'] * 100);
            $deductions[$index]['documents'][] = $row;
        }
        foreach ($deductions as &$deduction) {
            $deduction['base'] = $deduction['base'] === null ? null : $deduction['base'] / 100;
            $deduction['vat'] = $deduction['vat'] === null ? null : $deduction['vat'] / 100;
        }
        unset($deduction);

        $specialPaymentDeduction = $supported && $design['special_payment_box']
            ? ['box' => '112', 'status' => 'unavailable', 'amount' => null,
                'reason' => 'qualifying_regime_and_payment_evidence_unavailable',
                'source' => (new Model303RegulatoryContext)->forYear(2026)['source']]
            : null;

        return [
            'self_assessed' => $this->selfAssessed($supported, $monthly, $selfAssessed['rows'] ?? []),
            'imports' => $this->imports($supported, $monthly, $imports['rows'] ?? []),
            'period' => $report['period'], 'version' => $design['version'] ?? null, 'source' => $design['source'] ?? null,
            // Never computed: the ERP does not distinguish zero-rated from exempt supplies.
            'zero_rate' => $supported ? ['boxes' => Model303Design::ZERO_RATE_BOXES, 'status' => 'unavailable', 'amount' => null,
                'reason' => 'zero_rate_or_exemption_unverified', 'documents' => $zeroRateDocuments] : null,
            'regulatory_context' => (new Model303RegulatoryContext)->forYear((int) $report['period']['year']),
            'special_payment_deduction' => $specialPaymentDeduction,
            'supported' => $supported, 'ready' => false,
            'groups' => $groups, 'pendingIssued' => $pending, 'issuedDiagnostics' => $issuedDiagnostics,
            'deductions' => $deductions, 'pendingReceived' => $pendingReceived, 'deferredReceived' => $deferredReceived,
        ];
    }

    /** Boxes 10-13 and the deduction boxes of self-assessed VAT; candidates only, never a declaration. */
    private function selfAssessed(bool $supported, bool $monthly, array $rows): ?array
    {
        if (! $supported) {
            return null;
        }
        if ($monthly) {
            // Reviews record an accrual and a deduction quarter, never a month.
            return ['status' => 'unavailable', 'reason' => 'quarterly_reviews_only', 'accrued' => null, 'deductions' => null];
        }
        $accrued = ['10' => ['base_box' => '10', 'vat_box' => '11'], '12' => ['base_box' => '12', 'vat_box' => '13']];
        $deductions = ['28' => ['base_box' => '28', 'vat_box' => '29'], '30' => ['base_box' => '30', 'vat_box' => '31'],
            '36' => ['base_box' => '36', 'vat_box' => '37'], '38' => ['base_box' => '38', 'vat_box' => '39']];
        foreach ([&$accrued, &$deductions] as &$groups) {
            foreach ($groups as &$group) {
                $group += ['base' => null, 'vat' => null, 'documents' => []];
            }
            unset($group);
        }
        unset($groups);
        foreach ($rows as $row) {
            $boxes = SelfAssessedVat::boxes($row['operation_kind'], (bool) $row['investment']);
            if ($row['accrues']) {
                $group = &$accrued[$boxes['accrued'][0]];
                $group['base'] = ($group['base'] ?? 0) + (int) round($row['base'] * 100);
                $group['vat'] = ($group['vat'] ?? 0) + (int) round($row['vat'] * 100);
                $group['documents'][] = $row;
                unset($group);
            }
            if ($row['deducted'] && $row['deductible_vat'] > 0) {
                // Bases are not prorated: the base of an operation with a deductible quota is reported whole.
                $group = &$deductions[$boxes['deduction'][0]];
                $group['base'] = ($group['base'] ?? 0) + (int) round($row['base'] * 100);
                $group['vat'] = ($group['vat'] ?? 0) + (int) round($row['deductible_vat'] * 100);
                $group['documents'][] = $row;
                unset($group);
            }
        }
        $cents = fn (array $groups) => array_values(array_map(fn ($group) => [...$group,
            'base' => $group['base'] === null ? null : (float) ($group['base'] / 100), 'vat' => $group['vat'] === null ? null : (float) ($group['vat'] / 100)], $groups));

        return ['status' => 'available', 'reason' => null, 'accrued' => $cents($accrued), 'deductions' => $cents($deductions)];
    }

    /** Boxes 32-35: import VAT liquidated by customs, deducted in the quarter its review states. Box 77 is not covered. */
    private function imports(bool $supported, bool $monthly, array $rows): ?array
    {
        if (! $supported) {
            return null;
        }
        if ($monthly) {
            // Reviews record a deduction quarter, never a month.
            return ['status' => 'unavailable', 'reason' => 'quarterly_reviews_only', 'deductions' => null];
        }
        $deductions = ['32' => ['base_box' => '32', 'vat_box' => '33', 'base' => null, 'vat' => null, 'documents' => []],
            '34' => ['base_box' => '34', 'vat_box' => '35', 'base' => null, 'vat' => null, 'documents' => []]];
        foreach ($rows as $row) {
            if ($row['deductible_vat'] <= 0) {
                continue;
            }
            // The customs base is reported whole; only the reviewed deductible quota is deducted.
            $group = &$deductions[ImportVat::boxes((bool) $row['investment'])[0]];
            $group['base'] = ($group['base'] ?? 0) + (int) round($row['base'] * 100);
            $group['vat'] = ($group['vat'] ?? 0) + (int) round($row['deductible_vat'] * 100);
            $group['documents'][] = $row;
            unset($group);
        }

        return ['status' => 'available', 'reason' => null, 'deductions' => array_values(array_map(fn ($group) => [...$group,
            'base' => $group['base'] === null ? null : (float) ($group['base'] / 100),
            'vat' => $group['vat'] === null ? null : (float) ($group['vat'] / 100)], $deductions))];
    }

    /**
     * Every box the ERP calculates for the period, combining the general groups with self-assessed and import VAT.
     *
     * @return array<string, float|null> null when no candidate contributes to the box
     */
    public static function boxes(array $preview): array
    {
        $boxes = [];
        if (! ($preview['supported'] ?? false)) {
            return $boxes;
        }
        $self = $preview['self_assessed'] ?? null;
        foreach ([...$preview['groups'], ...$preview['deductions'], ...($self['accrued'] ?? []), ...($self['deductions'] ?? []),
            ...($preview['imports']['deductions'] ?? [])] as $group) {
            foreach (['base_box' => 'base', 'vat_box' => 'vat'] as $box => $field) {
                $code = $group[$box];
                if (! array_key_exists($code, $boxes) || $boxes[$code] === null) {
                    $boxes[$code] = $group[$field];
                } elseif ($group[$field] !== null) {
                    $boxes[$code] = (round($boxes[$code] * 100) + round($group[$field] * 100)) / 100;
                }
            }
        }

        return $boxes;
    }
}
