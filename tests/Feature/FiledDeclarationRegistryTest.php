<?php

namespace Tests\Feature;

use App\Models\CompanyCensusVersion;
use App\Models\CompanyProfile;
use App\Models\FiledTaxDeclaration;
use App\Models\JournalEntry;
use App\Models\TaxReturn;
use App\Models\User;
use App\Services\Tax\CompanyCensus;
use App\Services\Tax\FiledDeclarationReconciliation;
use App\Services\Tax\FiledDeclarationRegistry;
use App\Services\Tax\Model303Design;
use App\Services\Tax\VatReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class FiledDeclarationRegistryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['filesystems.private' => 'local']);
        $this->travelTo(now()->setDate(2026, 12, 3));
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function pdf(string $content = 'receipt'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('justificante.pdf', "%PDF-1.4\n% synthetic {$content}\n%%EOF\n");
    }

    private function record(array $data = [], ?User $user = null, ?UploadedFile $receipt = null): FiledTaxDeclaration
    {
        return app(FiledDeclarationRegistry::class)->record($data + ['model' => '303', 'fiscal_year' => 2025, 'period' => '2T',
            'filing_kind' => 'original', 'receipt_number' => '3030000000001', 'csv' => 'SYNTHETICCSV0001', 'filed_on' => '2025-07-18',
            'boxes' => ['07' => '1000.00', '09' => '210.00', '28' => '400', '29' => '84', '46' => '126.00', '69' => '126.00', '71' => '126.00'],
            'reason' => 'Synthetic filing typed from receipt'], $receipt ?? $this->pdf(), $user ?? $this->admin());
    }

    private function rejects(string $field, callable $callback): void
    {
        try {
            $callback();
            $this->fail("Expected a validation error on {$field}.");
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
    }

    public function test_each_design_accepts_only_its_own_filing_kinds_and_boxes(): void
    {
        $this->assertSame(['original', 'complementary'], Model303Design::filingKinds(2024, 2));
        $this->assertSame(['original', 'complementary', 'rectifying'], Model303Design::filingKinds(2024, 3));
        $this->assertSame(['original', 'rectifying'], Model303Design::filingKinds(2025, 1));
        $this->assertSame([], Model303Design::filingKinds(2023, 4));
        $this->assertContains('153', Model303Design::declaredBoxes(2024, 2, 'original'));
        $this->assertContains('165', Model303Design::declaredBoxes(2024, 4, 'original'));
        $this->assertNotContains('153', Model303Design::declaredBoxes(2025, 2, 'original'));
        $this->assertNotContains('70', Model303Design::declaredBoxes(2025, 2, 'original'));
        $this->assertContains('70', Model303Design::declaredBoxes(2024, 1, 'complementary'));
        $this->assertNotContains('108', Model303Design::declaredBoxes(2024, 3, 'complementary'));
        $this->assertContains('111', Model303Design::declaredBoxes(2025, 2, 'rectifying'));
        $this->assertNotContains('112', Model303Design::declaredBoxes(2026, 1, 'original'));
        $this->assertContains('112', Model303Design::declaredBoxes(2026, 2, 'original'));
        foreach (['10', '13', '27', '36', '39', '45'] as $box) {
            $this->assertContains($box, Model303Design::declaredBoxes(2024, 1, 'original'));
        }
        foreach (['44', '65', '68'] as $box) {
            $this->assertContains($box, Model303Design::declaredBoxes(2024, 1, 'original'));
            $this->assertContains($box, Model303Design::declaredBoxes(2026, 2, 'original'));
        }
        foreach (['151', '02', '42', '43', '58', '76'] as $box) {
            $this->assertNotContains($box, Model303Design::declaredBoxes(2025, 2, 'original'));
        }

        $this->rejects('period', fn () => $this->record(['fiscal_year' => 2023, 'period' => '4T']));
        $this->rejects('period', fn () => $this->record(['model' => '390']));
        $this->rejects('filing_kind', fn () => $this->record(['filing_kind' => 'complementary']));
        $this->rejects('filing_kind', fn () => $this->record(['filing_kind' => 'substitute']));
        $this->rejects('boxes', fn () => $this->record(['boxes' => ['43' => '210.00']]));
        $this->rejects('boxes', fn () => $this->record(['boxes' => ['108' => '1.00']]));
        $this->rejects('boxes', fn () => $this->record(['boxes' => ['153' => '1.00']]));
        $this->rejects('boxes', fn () => $this->record(['boxes' => ['09' => '1.005']]));
        $this->rejects('boxes', fn () => $this->record(['boxes' => ['09' => '']]));
        $this->rejects('filed_on', fn () => $this->record(['filed_on' => '2025-06-29']));
        $this->rejects('filed_on', fn () => $this->record(['filed_on' => '2026-12-04']));
        $this->rejects('filed_on', fn () => $this->record(['filed_on' => '2025-02-30']));
        $this->rejects('csv', fn () => $this->record(['csv' => '']));
        $this->rejects('receipt', fn () => $this->record(receipt: UploadedFile::fake()->createWithContent('x.pdf', 'not a pdf')));
        $this->assertSame(0, FiledTaxDeclaration::count());
        $this->assertSame([], Storage::disk('local')->allFiles());

        $filing = $this->record(['fiscal_year' => 2024, 'period' => '4T', 'filed_on' => '2025-01-30', 'boxes' => ['165' => '50', '167' => '1', '150' => '10.5']]);
        $this->assertSame(['150' => '10.50', '165' => '50.00', '167' => '1.00'], $filing->boxes);
        $this->assertSame('303-2024-4T-v1', $filing->design_version);
        $this->assertSame(Model303Design::SOURCE_2024_4T, $filing->design_source);
    }

    public function test_only_tax_admins_record_and_blank_boxes_are_never_stored_as_zero(): void
    {
        foreach (['technician', 'manager'] as $role) {
            try {
                $this->record(user: User::factory()->create(['role' => $role]));
                $this->fail('Expected forbidden.');
            } catch (HttpException $exception) {
                $this->assertSame(403, $exception->getStatusCode());
            }
        }
        $filing = $this->record(['boxes' => ['09' => '210.00', '03' => '', '06' => null]]);
        $this->assertSame(['09' => '210.00'], $filing->boxes);
        $this->assertTrue(Storage::disk('local')->exists($filing->receipt_path));
        $this->assertSame(hash('sha256', Storage::disk('local')->get($filing->receipt_path)), $filing->receipt_sha256);
    }

    public function test_corrections_form_a_linear_append_only_chain_without_touching_books(): void
    {
        $returns = TaxReturn::count();
        $entries = JournalEntry::count();
        $original = $this->record();
        $this->rejects('filing_kind', fn () => $this->record(['receipt_number' => '3030000000002']));
        $this->rejects('receipt_number', fn () => $this->record(['receipt_number' => '3030000000001', 'filing_kind' => 'rectifying',
            'corrected_receipt_number' => '3030000000001']));
        $this->rejects('corrected_receipt_number', fn () => $this->record(['receipt_number' => '3030000000002', 'filing_kind' => 'rectifying']));
        $this->rejects('corrected_receipt_number', fn () => $this->record(['receipt_number' => '3030000000002', 'filing_kind' => 'rectifying',
            'corrected_receipt_number' => '9999']));
        $this->rejects('filed_on', fn () => $this->record(['receipt_number' => '3030000000002', 'filing_kind' => 'rectifying',
            'corrected_receipt_number' => '3030000000001', 'filed_on' => '2025-07-10']));

        $first = $this->record(['receipt_number' => '3030000000002', 'filing_kind' => 'rectifying', 'filed_on' => '2025-10-02',
            'corrected_receipt_number' => '3030000000001', 'boxes' => ['09' => '231.00', '69' => '147.00', '70' => '126.00', '71' => '21.00']]);
        $this->assertSame($original->id, $first->corrects_filing_id);
        $this->rejects('corrected_receipt_number', fn () => $this->record(['receipt_number' => '3030000000003', 'filing_kind' => 'rectifying',
            'corrected_receipt_number' => '3030000000001', 'filed_on' => '2025-11-02']));
        $second = $this->record(['receipt_number' => '3030000000003', 'filing_kind' => 'rectifying', 'filed_on' => '2025-11-02',
            'corrected_receipt_number' => '3030000000002', 'boxes' => ['09' => '220.00']]);
        $this->assertSame($second->id, FiledDeclarationRegistry::current($original->company_profile_id, 2025, '2T')->id);
        $this->assertNull(FiledDeclarationRegistry::current($original->company_profile_id, 2025, '3T'));

        $this->assertThrows(fn () => $original->update(['csv' => 'changed']), \LogicException::class);
        $this->assertThrows(fn () => $second->delete(), \LogicException::class);
        $this->assertSame([$returns, $entries, 3], [TaxReturn::count(), JournalEntry::count(), FiledTaxDeclaration::count()]);
    }

    public function test_reconciliation_compares_each_box_and_never_reports_a_match_without_both_amounts(): void
    {
        $filing = $this->record(['boxes' => ['01' => '100.00', '03' => '4.00', '07' => '1000.00', '09' => '210.00', '28' => '400.00',
            '150' => '50.00', '46' => '126.00', '69' => '126.00', '71' => '125.00', '110' => '30.00', '78' => '10.00', '87' => '20.00']]);
        $projection = ['supported' => true, 'version' => '303-2025-v1',
            'groups' => [
                ['base_box' => '01', 'vat_box' => '03', 'base' => null, 'vat' => null],
                ['base_box' => '04', 'vat_box' => '06', 'base' => 50.0, 'vat' => 5.0],
                ['base_box' => '07', 'vat_box' => '09', 'base' => 1000.0, 'vat' => 210.01],
                ['base_box' => '14', 'vat_box' => '15', 'base' => null, 'vat' => null]],
            'deductions' => [['base_box' => '28', 'vat_box' => '29', 'base' => 400.0, 'vat' => 84.0],
                ['base_box' => '30', 'vat_box' => '31', 'base' => null, 'vat' => null]],
            'pendingIssued' => [['source_id' => 1]], 'pendingReceived' => [], 'zero_rate' => ['documents' => 2]];
        $saved = TaxReturn::create(['tax_type' => 'vat', 'year' => 2025, 'quarter' => 2, 'period_from' => '2025-04-01',
            'period_to' => '2025-06-30', 'status' => 'filed', 'output_vat' => '215.01', 'input_vat' => '84.00', 'result' => '131.01',
            'result_option' => 'payable', 'snapshot' => [], 'prepared_at' => now()]);

        $result = app(FiledDeclarationReconciliation::class)->make($filing, $projection, $saved);
        $boxes = collect($result['boxes'])->keyBy('box');
        $this->assertSame(['erp_no_candidates', '100.00', null], [$boxes['01']['status'], $boxes['01']['declared'], $boxes['01']['erp']]);
        $this->assertSame(['not_declared', null, '50.00'], [$boxes['04']['status'], $boxes['04']['declared'], $boxes['04']['erp']]);
        $this->assertSame(['matches', '0.00'], [$boxes['07']['status'], $boxes['07']['difference']]);
        $this->assertSame(['differs', '0.01'], [$boxes['09']['status'], $boxes['09']['difference']]);
        $this->assertSame(['matches', 'not_declared', 'no_data'], [$boxes['28']['status'], $boxes['29']['status'], $boxes['30']['status']]);
        foreach (['150', '46', '69', '71'] as $box) {
            $this->assertSame(['erp_not_calculated', null], [$boxes[$box]['status'], $boxes[$box]['erp']]);
        }
        $this->assertFalse($boxes->has('27'));
        $this->assertSame(['differs', '126.00', '131.01', '5.01'], [$result['settlement']['state'], $result['settlement']['declared'],
            $result['settlement']['erp'], $result['settlement']['difference']]);
        $checks = collect($result['internal_checks'])->keyBy('rule');
        $this->assertSame(['differs', '126.00', ['70', '109']], [$checks['71 = 69 - 70 + 109']['status'],
            $checks['71 = 69 - 70 + 109']['expected'], $checks['71 = 69 - 70 + 109']['blank_as_zero']]);
        $this->assertSame(['matches', '20.00'], [$checks['87 = 110 - 78']['status'], $checks['87 = 110 - 78']['expected']]);
        $this->assertSame(['issued' => 1, 'received' => 0, 'zero_rate' => 2], $result['pending']);
        $this->assertSame(['intact', true, false], [$result['receipt'], $result['design_current'], $result['ready']]);

        Storage::disk('local')->put($filing->receipt_path, 'tampered');
        $unsupported = app(FiledDeclarationReconciliation::class)->make($filing, ['supported' => false, 'version' => null, 'groups' => [], 'deductions' => []], null);
        $this->assertSame(['altered', false, 'no_settlement'], [$unsupported['receipt'], $unsupported['design_current'], $unsupported['settlement']['state']]);
        $this->assertSame(['erp_not_calculated'], collect($unsupported['boxes'])->pluck('status')->unique()->values()->all());
        // Internal checks use only the receipt, so they do not depend on the ERP.
        $this->assertSame('differs', collect($unsupported['internal_checks'])->firstWhere('rule', '71 = 69 - 70 + 109')['status']);
        Storage::disk('local')->delete($filing->receipt_path);
        $this->assertSame('missing', app(FiledDeclarationReconciliation::class)->make($filing, $projection, null)['receipt']);
    }

    public function test_reconciliation_for_a_period_uses_the_latest_filing_and_the_current_erp_projection(): void
    {
        $this->assertNull(app(FiledDeclarationReconciliation::class)->forPeriod(1, 2025, '2T'));
        $original = $this->record();
        $latest = $this->record(['receipt_number' => '3030000000002', 'filing_kind' => 'rectifying', 'filed_on' => '2025-10-02',
            'corrected_receipt_number' => '3030000000001', 'boxes' => ['09' => '0.00', '71' => '0.00']]);

        $result = app(FiledDeclarationReconciliation::class)->forPeriod($original->company_profile_id, 2025, '2T');
        $this->assertSame([$latest->id, 'rectifying', true], [$result['filing']['id'], $result['filing']['kind'], $result['design_current']]);
        $boxes = collect($result['boxes'])->keyBy('box');
        $this->assertSame(['erp_no_candidates', '0.00'], [$boxes['09']['status'], $boxes['09']['declared']]);
        $this->assertSame('no_settlement', $result['settlement']['state']);
        $this->assertSame('incomplete', collect($result['internal_checks'])->firstWhere('rule', '71 = 69 - 70 + 109')['status']);
    }

    public function test_monthly_filings_use_the_month_design_and_never_mix_with_quarterly_ones(): void
    {
        $may = $this->record(['period' => '05', 'filed_on' => '2025-06-20', 'receipt_number' => '303M0001']);
        $this->assertSame(['monthly', '303-2025-v1'], [$may->periodicity, $may->design_version]);
        $this->rejects('period', fn () => $this->record(['receipt_number' => '303Q0001']));
        $this->rejects('filed_on', fn () => $this->record(['period' => '06', 'filed_on' => '2025-06-29', 'receipt_number' => '303M0002']));
        $this->rejects('period', fn () => $this->record(['period' => '13', 'receipt_number' => '303M0003']));

        $this->rejects('filing_kind', fn () => $this->record(['fiscal_year' => 2024, 'period' => '08', 'filed_on' => '2024-09-20',
            'receipt_number' => '303M0004', 'filing_kind' => 'rectifying', 'corrected_receipt_number' => 'x']));
        $this->rejects('boxes', fn () => $this->record(['fiscal_year' => 2024, 'period' => '10', 'filed_on' => '2024-11-20',
            'receipt_number' => '303M0005', 'boxes' => ['112' => '1.00']]));
        $october = $this->record(['fiscal_year' => 2024, 'period' => '10', 'filed_on' => '2024-11-20', 'receipt_number' => '303M0006',
            'boxes' => ['165' => '100.00', '167' => '2.00']]);
        $this->assertSame('303-2024-4T-v1', $october->design_version);

        $result = app(FiledDeclarationReconciliation::class)->forPeriod($may->company_profile_id, 2025, '05');
        $this->assertSame(['05', 'monthly', true], [$result['filing']['period'], $result['filing']['periodicity'], $result['design_current']]);
        $this->assertSame('monthly_settlement_unavailable', $result['settlement']['state']);
        $this->assertSame('erp_no_candidates', collect($result['boxes'])->firstWhere('box', '09')['status']);
    }

    public function test_a_reviewed_census_with_another_periodicity_blocks_the_filing(): void
    {
        $company = CompanyProfile::firstOrFail();
        CompanyCensusVersion::create(['company_profile_id' => $company->id, 'year' => 2026, 'status' => 'reviewed',
            'settings' => ['model303' => 'yes', 'vat_regime' => 'general', 'periodicity' => 'quarterly', 'territory' => 'common',
                'cash_accounting' => 'no', 'cash_recipient' => 'no', 'prorrata' => 'none', 'redeme' => 'no', 'sii' => 'no'],
            'company_snapshot' => app(CompanyCensus::class)->identity($company),
            'company_fingerprint' => app(CompanyCensus::class)->fingerprint($company),
            'author_name' => 'Synthetic reviewer', 'source_reference' => 'Synthetic census', 'reason' => 'Synthetic census for tests']);

        $this->rejects('period', fn () => $this->record(['fiscal_year' => 2026, 'period' => '02', 'filed_on' => '2026-03-20']));
        $this->assertSame('quarterly', $this->record(['fiscal_year' => 2026, 'period' => '1T', 'filed_on' => '2026-04-20'])->periodicity);
        // Without a reviewed census for 2025 the periodicity is not contradicted.
        $this->assertSame('monthly', $this->record(['period' => '05', 'filed_on' => '2025-06-20', 'receipt_number' => '303M0001'])->periodicity);
    }

    public function test_vat_report_months_leave_the_quarterly_shape_untouched(): void
    {
        $report = app(VatReport::class);
        $this->assertSame(['from' => '2025-05-01', 'to' => '2025-05-31', 'year' => 2025, 'quarter' => null, 'month' => 5], $report->make(2025, null, 5)['period']);
        $this->assertSame(['from' => '2025-04-01', 'to' => '2025-06-30', 'year' => 2025, 'quarter' => 2], $report->make(2025, 2)['period']);
        $this->assertThrows(fn () => $report->make(2025, 2, 5), \InvalidArgumentException::class);
        $this->assertThrows(fn () => $report->make(2025, null, 13), \InvalidArgumentException::class);
    }

    private function census(string $territory, string $prorrata, int $year = 2025): void
    {
        $company = CompanyProfile::firstOrFail();
        CompanyCensusVersion::create(['company_profile_id' => $company->id, 'year' => $year, 'status' => 'reviewed',
            'settings' => ['model303' => 'yes', 'vat_regime' => 'general', 'periodicity' => 'quarterly', 'territory' => $territory,
                'cash_accounting' => 'no', 'cash_recipient' => 'no', 'prorrata' => $prorrata, 'redeme' => 'no', 'sii' => 'no'],
            'company_snapshot' => app(CompanyCensus::class)->identity($company),
            'company_fingerprint' => app(CompanyCensus::class)->fingerprint($company),
            'author_name' => 'Synthetic reviewer', 'source_reference' => 'Synthetic census', 'reason' => 'Synthetic census for tests']);
    }

    public function test_census_checks_compare_boxes_44_65_66_68_only_with_a_current_reviewed_census(): void
    {
        $filing = $this->record(['boxes' => ['46' => '126.00', '64' => '126.00', '65' => '100', '66' => '125.00', '44' => '3.00',
            '69' => '125.00', '71' => '125.00']]);
        $projection = ['supported' => false, 'version' => null, 'groups' => [], 'deductions' => []];
        $checks = fn () => collect(app(FiledDeclarationReconciliation::class)->make($filing, $projection, null)['census_checks'])->keyBy('box');

        // No census: nothing is concluded, and the declared amounts are still shown.
        $this->assertSame(['unavailable', 'census_not_reviewed', '100.00'], [$checks()['65']['status'], $checks()['65']['reason'], $checks()['65']['declared']]);
        $this->assertSame(['unavailable'], $checks()->pluck('status')->unique()->values()->all());

        $this->census('common', 'none');
        $result = $checks();
        $this->assertSame(['matches', '100.00'], [$result['65']['status'], $result['65']['expected']]);
        $this->assertSame(['differs', '126.00', '125.00'], [$result['66']['status'], $result['66']['expected'], $result['66']['declared']]);
        // Blank is how a non-applicable box appears on the receipt.
        $this->assertSame(['matches', '0.00', null], [$result['68']['status'], $result['68']['expected'], $result['68']['declared']]);
        $this->assertSame(['differs', '0.00', '3.00'], [$result['44']['status'], $result['44']['expected'], $result['44']['declared']]);
        $formula = collect(app(FiledDeclarationReconciliation::class)->make($filing, $projection, null)['internal_checks'])
            ->firstWhere('rule', '69 = 66 + 77 - 78 + 68 + 108');
        $this->assertSame(['matches', '125.00', ['77', '78', '68', '108']], [$formula['status'], $formula['expected'], $formula['blank_as_zero']]);

        $this->census('mixed', 'general');
        $result = $checks();
        $this->assertSame(['unavailable', 'territory_not_common'], [$result['66']['status'], $result['66']['reason']]);
        $this->assertSame(['unavailable', 'prorrata_not_modelled'], [$result['44']['status'], $result['44']['reason']]);

        // A reviewed census goes stale when the company identity changes.
        $this->census('common', 'none');
        CompanyProfile::firstOrFail()->update(['legal_name' => 'Changed Synthetic SL']);
        $this->assertSame(['unavailable'], $checks()->pluck('status')->unique()->values()->all());

        $missing64 = $this->record(['period' => '3T', 'filed_on' => '2025-10-20', 'receipt_number' => '3030000000003', 'boxes' => ['66' => '1.00']]);
        CompanyProfile::firstOrFail()->update(['legal_name' => 'Synthetic again SL']);
        $this->census('common', 'none');
        $check = collect(app(FiledDeclarationReconciliation::class)->make($missing64, $projection, null)['census_checks'])->firstWhere('box', '66');
        $this->assertSame(['incomplete', 'box_64_not_declared'], [$check['status'], $check['reason']]);
    }
}
