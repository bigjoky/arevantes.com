<?php

namespace Tests\Unit;

use App\Services\Tax\Model303Preview;
use PHPUnit\Framework\TestCase;

class Model303PreviewTest extends TestCase
{
    private function row(int $id, float $rate = 21, float $base = 100, float $vat = 21): array
    {
        return ['source_type' => 'sales_document', 'source_id' => $id, 'rate' => $rate, 'base' => $base, 'vat' => $vat];
    }

    private function report(array $issued = [], array $received = []): array
    {
        return ['period' => ['year' => 2026, 'quarter' => 3], 'issued' => $issued, 'received' => $received];
    }

    public function test_preserves_documentary_rounding_in_official_candidate_boxes(): void
    {
        $result = (new Model303Preview)->make($this->report([$this->row(1, 10, 3.46, 0.34), $this->row(2, 10, 3.46, 0.34)]), array_fill_keys([1, 2], ['type' => 'invoice', 'country' => 'ES']));
        $this->assertSame(6.92, $result['groups'][1]['base']);
        $this->assertSame(0.68, $result['groups'][1]['vat']);
        $this->assertSame('04', $result['groups'][1]['base_box']);
        $this->assertSame('06', $result['groups'][1]['vat_box']);
        $this->assertFalse($result['ready']);
    }

    public function test_groups_rectifications_with_sign_without_rate_breakdown(): void
    {
        $result = (new Model303Preview)->make($this->report([$this->row(1, 21, -100, -21), $this->row(1, 10, -50, -5)]), [1 => ['type' => 'credit_note', 'country' => 'ES']]);
        $this->assertEquals(-150, $result['groups'][3]['base']);
        $this->assertEquals(-26, $result['groups'][3]['vat']);
        $this->assertNull($result['groups'][3]['rate']);
        $this->assertNull($result['groups'][2]['vat']);
        $this->assertCount(2, $result['groups'][3]['documents']);
    }

    public function test_does_not_invent_exemptions_geography_or_deduction_classification(): void
    {
        $rows = [$this->row(1, 0, 100, 0), $this->row(2), $this->row(3), $this->row(4, 7)];
        $received = [['source_type' => 'expense', 'source_id' => 7, 'deductible_vat' => 0.34]];
        $result = (new Model303Preview)->make($this->report($rows, $received), [1 => ['type' => 'invoice', 'country' => 'ES'], 2 => ['type' => 'invoice', 'country' => 'FR'], 4 => ['type' => 'invoice', 'country' => 'ES']]);
        $this->assertSame($rows, $result['pendingIssued']);
        $this->assertSame($received, $result['pendingReceived']);
        foreach ($result['groups'] as $group) {
            $this->assertNull($group['base']);
            $this->assertNull($group['vat']);
        }
    }

    public function test_issued_diagnostics_explain_candidates_and_missing_classification_without_changing_amounts(): void
    {
        $rows = [$this->row(1), $this->row(2, 21, -100, -21), $this->row(3, 0), $this->row(4)];
        $documents = [1 => ['type' => 'invoice', 'country' => 'ES', 'advance_indicator' => true],
            2 => ['type' => 'credit_note', 'country' => 'ES'], 3 => ['type' => 'invoice', 'country' => ''], 4 => ['type' => 'invoice', 'country' => 'FR']];
        $result = (new Model303Preview)->make($this->report($rows), $documents);
        $this->assertTrue($result['issuedDiagnostics'][0]['candidate']);
        $this->assertContains('advance_indicator', $result['issuedDiagnostics'][0]['fiscal_issues']);
        $this->assertContains('classification_unverified', $result['issuedDiagnostics'][0]['fiscal_issues']);
        $this->assertContains('rectification_unverified', $result['issuedDiagnostics'][1]['fiscal_issues']);
        $this->assertContains('customer_country_missing', $result['issuedDiagnostics'][2]['fiscal_issues']);
        $this->assertContains('zero_rate_unverified', $result['issuedDiagnostics'][2]['fiscal_issues']);
        $this->assertNotContains('rate_not_supported', $result['issuedDiagnostics'][2]['fiscal_issues']);
        $this->assertSame(['boxes' => ['150', '151', '152'], 'status' => 'unavailable', 'amount' => null,
            'reason' => 'zero_rate_or_exemption_unverified', 'documents' => 1], $result['zero_rate']);
        $this->assertContains('customer_country_non_es', $result['issuedDiagnostics'][3]['fiscal_issues']);
        $this->assertFalse($result['issuedDiagnostics'][3]['candidate']);
        $this->assertEquals(21, $result['groups'][2]['vat']);
        $this->assertEquals(-21, $result['groups'][3]['vat']);
        $this->assertCount(2, $result['pendingIssued']);
        $this->assertFalse($result['ready']);
    }

    public function test_first_quarter_uses_its_own_source_and_preliminary_version(): void
    {
        $report = $this->report([$this->row(1, 4, 100, 4), $this->row(2, 10, 100, 10), $this->row(3, 21, 100, 21)]);
        $report['period']['quarter'] = 1;
        $result = (new Model303Preview)->make($report, array_fill_keys([1, 2, 3], ['type' => 'invoice', 'country' => 'ES']));
        $this->assertTrue($result['supported']);
        $this->assertFalse($result['ready']);
        $this->assertSame('303-2026-1T-v2', $result['version']);
        $this->assertSame(Model303Preview::FIRST_QUARTER_SOURCE, $result['source']);
        $this->assertNull($result['special_payment_deduction']);
        $this->assertEquals([4, 10, 21], array_column(array_slice($result['groups'], 0, 3), 'vat'));
    }

    public function test_special_payment_box_is_unavailable_only_from_second_quarter_and_never_fabricates_amount(): void
    {
        foreach ([2, 3, 4] as $quarter) {
            $report = $this->report();
            $report['period']['quarter'] = $quarter;
            $result = (new Model303Preview)->make($report, []);

            $this->assertSame(['box' => '112', 'status' => 'unavailable', 'amount' => null,
                'reason' => 'qualifying_regime_and_payment_evidence_unavailable',
                'source' => 'https://www.boe.es/eli/es/o/2026/01/22/hac27'], $result['special_payment_deduction']);
            $this->assertFalse($result['ready']);
        }

        $unsupported = $this->report();
        $unsupported['period'] = ['year' => 2027, 'quarter' => 2];
        $this->assertNull((new Model303Preview)->make($unsupported, [])['special_payment_deduction']);
    }

    public function test_requires_a_validated_period_specific_design(): void
    {
        foreach ([[2027, 3], [2023, 4], [2026, null]] as [$year, $quarter]) {
            $report = $this->report([$this->row(1)]);
            $report['period'] = ['year' => $year, 'quarter' => $quarter];
            $result = (new Model303Preview)->make($report, [1 => ['type' => 'invoice', 'country' => 'ES']]);
            $this->assertFalse($result['supported']);
            $this->assertNull($result['version']);
            $this->assertNull($result['source']);
            $this->assertNull($result['groups'][2]['vat']);
            $this->assertCount(1, $result['pendingIssued']);
            $this->assertContains('period_unsupported', $result['issuedDiagnostics'][0]['fiscal_issues']);
            $this->assertFalse($result['issuedDiagnostics'][0]['candidate']);
        }
    }

    public function test_published_2027_law_is_disclosed_without_reusing_2026_design_or_enabling_returns(): void
    {
        $report = $this->report([$this->row(1)]);
        $report['period'] = ['year' => 2027, 'quarter' => 1];
        $result = (new Model303Preview)->make($report, [1 => ['type' => 'invoice', 'country' => 'ES']]);

        $this->assertFalse($result['supported']);
        $this->assertFalse($result['ready']);
        $this->assertNull($result['version']);
        $this->assertNull($result['source']);
        $this->assertSame('unavailable', $result['regulatory_context']['casillas']);
        $this->assertSame('rdl-43-2026-annual-small-business-regime', $result['regulatory_context']['changes'][0]['id']);
        $this->assertFalse($result['regulatory_context']['changes'][0]['calculable']);
        $this->assertSame(85000, $result['regulatory_context']['changes'][0]['legal_scope']['turnover_ceiling_eur']);
        $this->assertSame(['April', 'July', 'October'], $result['regulatory_context']['changes'][0]['legal_scope']['advance_payment_months']);
        $this->assertCount(1, $result['pendingIssued']);
    }

    public function test_hac_27_2026_payment_deduction_is_explicitly_non_calculable_without_qualifying_evidence(): void
    {
        $result = (new Model303Preview)->make($this->report(), []);
        $change = $result['regulatory_context']['changes'][0];

        $this->assertSame('hac-27-2026-advance-payment-deduction', $change['id']);
        $this->assertSame('2026-2T', $change['first_application']['quarterly']);
        $this->assertSame('2026-02', $change['first_application']['monthly']);
        $this->assertFalse($change['calculable']);
        $this->assertContains('guarantee_reference', $change['missing_data']);
        $this->assertFalse($result['ready']);
    }

    public function test_deductions_need_current_explicit_review_and_keep_unprorated_bases(): void
    {
        $row = ['source_type' => 'expense', 'source_id' => 1, 'base' => 100, 'vat' => 21, 'deductible_vat' => 10.5];
        $report = $this->report([], [$row, [...$row, 'source_id' => 2], [...$row, 'source_type' => 'purchase_document'], [...$row, 'source_id' => 3, 'deductible_vat' => 0]]);
        $classifications = ['expense:1' => ['current' => true, 'operation_class' => 'domestic_current', 'registered_on' => '2026-07-01', 'deduction_year' => 2026, 'deduction_quarter' => 3],
            'expense:2' => ['current' => false, 'operation_class' => 'domestic_current'],
            'expense:3' => ['current' => true, 'operation_class' => 'domestic_current']];
        $result = (new Model303Preview)->make($report, [], $classifications);
        $this->assertEquals(100, $result['deductions'][0]['base']);
        $this->assertEquals(10.5, $result['deductions'][0]['vat']);
        $this->assertCount(1, $result['deductions'][0]['documents']);
        $this->assertCount(3, $result['pendingReceived']);
        $this->assertNull($result['deductions'][1]['base']);
        $this->assertFalse($result['ready']);
    }

    public function test_purchase_diagnostics_remain_pending_without_current_review(): void
    {
        $row = ['source_type' => 'purchase_document', 'source_id' => 1, 'base' => 3.46, 'vat' => 0.34, 'deductible_vat' => 0.34];
        $service = new Model303Preview;
        $result = $service->make($this->report([], [$row]), [], ['purchase_document:1' => [
            'current' => false, 'operation_class' => 'domestic_current', 'issues' => ['purchase_shipping_pending'],
        ]]);
        $this->assertSame(['purchase_shipping_pending'], $result['pendingReceived'][0]['fiscal_issues']);
        $this->assertSame(0.34, $result['pendingReceived'][0]['vat']);
        $this->assertNull($result['deductions'][0]['vat']);
        $missing = $service->make($this->report([], [$row]), []);
        $this->assertSame(['purchase_review_pending'], $missing['pendingReceived'][0]['fiscal_issues']);
    }
}
