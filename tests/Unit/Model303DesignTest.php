<?php

namespace Tests\Unit;

use App\Services\Tax\Model303Design;
use App\Services\Tax\Model303Preview;
use App\Services\Tax\Model303RegulatoryContext;
use PHPUnit\Framework\TestCase;

class Model303DesignTest extends TestCase
{
    private function preview(int $year, int $quarter, array $rates): array
    {
        $rows = [];
        $documents = [];
        foreach ($rates as $id => $rate) {
            $rows[] = ['source_type' => 'sales_document', 'source_id' => $id + 1, 'rate' => $rate, 'base' => 100, 'vat' => $rate];
            $documents[$id + 1] = ['type' => 'invoice', 'country' => 'ES'];
        }

        return (new Model303Preview)->make(['period' => ['year' => $year, 'quarter' => $quarter], 'issued' => $rows, 'received' => []], $documents);
    }

    private function box(array $result, string $baseBox): ?array
    {
        return collect($result['groups'])->firstWhere('base_box', $baseBox);
    }

    public function test_each_year_and_quarter_has_its_own_version_and_source(): void
    {
        $expected = [
            [2024, 1, '303-2024-1T-2T-v1', Model303Design::SOURCE_2024_1T_2T], [2024, 2, '303-2024-1T-2T-v1', Model303Design::SOURCE_2024_1T_2T],
            [2024, 3, '303-2024-3T-v1', Model303Design::SOURCE_2024_3T], [2024, 4, '303-2024-4T-v1', Model303Design::SOURCE_2024_4T],
            [2025, 1, '303-2025-v1', Model303Design::SOURCE_2025], [2025, 4, '303-2025-v1', Model303Design::SOURCE_2025],
            [2026, 1, '303-2026-1T-v2', Model303Design::SOURCE_2026_1T], [2026, 3, '303-2026-2T-4T-v6', Model303Design::SOURCE_2026_2T_4T],
        ];
        foreach ($expected as [$year, $quarter, $version, $source]) {
            $result = $this->preview($year, $quarter, []);
            $this->assertSame([true, $version, $source], [$result['supported'], $result['version'], $result['source']], "{$year} {$quarter}T");
            $this->assertSame(['01', '04', '07', '14'], array_column(array_slice($result['groups'], 0, 4), 'base_box'));
            $this->assertFalse($result['ready']);
        }
        foreach ([[2023, 4], [2027, 1], [2024, 5]] as [$year, $quarter]) {
            $this->assertNull(Model303Design::for($year, $quarter));
        }
    }

    public function test_2024_period_rates_use_the_boxes_of_their_own_design(): void
    {
        $second = $this->preview(2024, 2, [5, 21]);
        $this->assertEquals([100, 5], [$this->box($second, '153')['base'], $this->box($second, '153')['vat']]);
        $this->assertSame(5, $this->box($second, '153')['rate']);
        $this->assertNull($this->box($second, '165'));

        $third = $this->preview(2024, 3, [5]);
        $this->assertEquals(5, $this->box($third, '153')['vat']);

        $fourth = $this->preview(2024, 4, [7.5, 2, 5]);
        $this->assertSame(7.5, $this->box($fourth, '153')['rate']);
        $this->assertEquals(7.5, $this->box($fourth, '153')['vat']);
        $this->assertEquals([2, 2], [$this->box($fourth, '165')['rate'], $this->box($fourth, '165')['vat']]);
        // 5 % is not a rate of the 4T 2024 design: it stays pending instead of being forced into a box.
        $this->assertFalse($fourth['issuedDiagnostics'][2]['candidate']);
        $this->assertContains('rate_not_supported', $fourth['issuedDiagnostics'][2]['fiscal_issues']);
    }

    public function test_2025_and_2026_do_not_inherit_temporary_2024_rates(): void
    {
        foreach ([[2025, 2], [2026, 2]] as [$year, $quarter]) {
            $result = $this->preview($year, $quarter, [5, 7.5, 2]);
            $this->assertNull($this->box($result, '153'));
            $this->assertNull($this->box($result, '165'));
            $this->assertCount(3, $result['pendingIssued']);
            $this->assertTrue(collect($result['issuedDiagnostics'])->every(fn ($row) => in_array('rate_not_supported', $row['fiscal_issues'], true)));
        }
    }

    public function test_zero_rate_documents_are_never_computed_in_boxes_150_to_152(): void
    {
        foreach ([[2024, 1], [2025, 3], [2026, 4]] as [$year, $quarter]) {
            $result = $this->preview($year, $quarter, [0, 21]);
            $this->assertSame(['unavailable', null, 1], [$result['zero_rate']['status'], $result['zero_rate']['amount'], $result['zero_rate']['documents']]);
            $this->assertNull($this->box($result, '150'));
            $this->assertContains('zero_rate_unverified', $result['issuedDiagnostics'][0]['fiscal_issues']);
            $this->assertSame(21.0, (float) $this->box($result, '07')['vat']);
        }
        $this->assertNull($this->preview(2023, 4, [0])['zero_rate']);
    }

    public function test_box_112_only_exists_from_the_second_quarter_of_2026(): void
    {
        foreach ([[2024, 4], [2025, 2], [2026, 1]] as [$year, $quarter]) {
            $this->assertNull($this->preview($year, $quarter, [])['special_payment_deduction']);
        }
        $this->assertSame('112', $this->preview(2026, 2, [])['special_payment_deduction']['box']);
    }

    public function test_regulatory_context_cites_each_year_without_enabling_unpublished_years(): void
    {
        $context = new Model303RegulatoryContext;
        $this->assertSame(['published_period_design', true], [$context->forYear(2024)['status'], $context->forYear(2024)['return_calculation_available']]);
        $this->assertSame(Model303Design::SOURCE_2024_4T, $context->forYear(2024)['period_sources']['4T']);
        $this->assertSame(Model303Design::SOURCE_2025, $context->forYear(2025)['source']);
        $this->assertSame('unsupported', $context->forYear(2023)['status']);
        $this->assertFalse($context->forYear(2027)['return_calculation_available']);
    }

    private function monthly(int $year, int $month, array $rates, array $received = []): array
    {
        $rows = [];
        $documents = [];
        foreach ($rates as $id => $rate) {
            $rows[] = ['source_type' => 'sales_document', 'source_id' => $id + 1, 'rate' => $rate, 'base' => 100, 'vat' => $rate];
            $documents[$id + 1] = ['type' => 'invoice', 'country' => 'ES'];
        }

        return (new Model303Preview)->make(['period' => ['year' => $year, 'quarter' => null, 'month' => $month], 'issued' => $rows, 'received' => $received], $documents);
    }

    public function test_each_month_uses_the_design_the_aeat_applies_to_it(): void
    {
        $expected = [
            [2024, 1, '303-2024-1T-2T-v1'], [2024, 8, '303-2024-1T-2T-v1'], [2024, 9, '303-2024-3T-v1'],
            [2024, 10, '303-2024-4T-v1'], [2024, 12, '303-2024-4T-v1'], [2025, 7, '303-2025-v1'],
            [2026, 1, '303-2026-1T-v2'], [2026, 2, '303-2026-2T-4T-v6'], [2026, 12, '303-2026-2T-4T-v6'],
        ];
        foreach ($expected as [$year, $month, $version]) {
            $this->assertSame($version, Model303Design::forPeriod($year, sprintf('%02d', $month))['version'], "{$month}/{$year}");
            $this->assertSame($version, $this->monthly($year, $month, [])['version']);
        }
        foreach ([[2023, '12'], [2027, '01'], [2026, '13'], [2026, '1'], [2026, '00'], [2026, '5T']] as [$year, $period]) {
            $this->assertNull(Model303Design::forPeriod($year, $period), "{$period}/{$year}");
        }
        $this->assertSame(3, Model303Design::designQuarter(2024, '3T'));
        $this->assertSame(['original', 'complementary'], Model303Design::filingKinds(2024, Model303Design::designQuarter(2024, '08')));
        $this->assertSame(['original', 'complementary', 'rectifying'], Model303Design::filingKinds(2024, Model303Design::designQuarter(2024, '09')));

        // 5 % only until 09/2024; 2 % and 7.5 % from 10/2024; none of them in 2025.
        $this->assertSame(5.0, (float) $this->box($this->monthly(2024, 9, [5]), '153')['vat']);
        $october = $this->monthly(2024, 10, [5, 2, 7.5]);
        $this->assertContains('rate_not_supported', $october['issuedDiagnostics'][0]['fiscal_issues']);
        $this->assertSame([2.0, 7.5], [(float) $this->box($october, '165')['vat'], (float) $this->box($october, '153')['vat']]);
        $this->assertContains('rate_not_supported', $this->monthly(2025, 3, [5])['issuedDiagnostics'][0]['fiscal_issues']);
        $this->assertNull($this->monthly(2026, 1, [])['special_payment_deduction']);
        $this->assertSame('112', $this->monthly(2026, 2, [])['special_payment_deduction']['box']);
    }

    public function test_monthly_received_invoices_stay_pending_because_reviews_record_a_quarter(): void
    {
        $received = [['source_type' => 'expense', 'source_id' => 7, 'base' => 100, 'vat' => 21, 'deductible_vat' => 21]];
        $result = $this->monthly(2025, 5, [21], $received);
        $this->assertSame(['deduction_month_unavailable'], $result['pendingReceived'][0]['fiscal_issues']);
        $this->assertSame([], $result['deferredReceived']);
        $this->assertSame([null, null], [$result['deductions'][0]['vat'], $result['deductions'][1]['vat']]);
        $this->assertSame(21.0, (float) $this->box($result, '07')['vat']);
        $this->assertFalse($result['ready']);
    }
}
