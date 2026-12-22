<?php

namespace Tests\Feature;

use App\Models\CompanyCensusVersion;
use App\Models\CompanyProfile;
use App\Models\ExpenseCategory;
use App\Models\FiledTaxDeclaration;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Models\TaxReturn;
use App\Models\User;
use App\Services\Tax\CompanyCensus;
use App\Services\Tax\FiledDeclarationRegistry;
use App\Services\Tax\ImportVat;
use App\Services\Tax\Model303Projection;
use App\Services\Tax\Model390Design;
use App\Services\Tax\Model390Obligation;
use App\Services\Tax\Model390Projection;
use App\Services\Tax\Model390Reconciliation;
use App\Services\Tax\SelfAssessedVat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Support\EconomicFixture;
use Tests\TestCase;

class Model390Test extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['filesystems.private' => 'local']);
        $this->travelTo(now()->setDate(2026, 12, 3));
        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    private function record(array $data = []): FiledTaxDeclaration
    {
        return app(FiledDeclarationRegistry::class)->record($data + ['model' => '390', 'fiscal_year' => 2025, 'period' => '0A',
            'filing_kind' => 'original', 'receipt_number' => '3900000000001', 'csv' => 'SYNTHETIC390', 'filed_on' => '2026-01-28',
            'boxes' => ['05' => '4000.00', '06' => '840.00'], 'reason' => 'Synthetic 390 typed from receipt'],
            UploadedFile::fake()->createWithContent('390.pdf', "%PDF-1.4\n% synthetic\n%%EOF\n"), $this->admin);
    }

    private function quarterly(string $period, array $boxes, string $receipt): FiledTaxDeclaration
    {
        $end = ['1T' => '2025-04-20', '2T' => '2025-07-20', '3T' => '2025-10-20', '4T' => '2026-01-30'][$period];

        return app(FiledDeclarationRegistry::class)->record(['model' => '303', 'fiscal_year' => 2025, 'period' => $period,
            'filing_kind' => 'original', 'receipt_number' => $receipt, 'csv' => 'SYNTHETIC303', 'filed_on' => $end, 'boxes' => $boxes,
            'reason' => 'Synthetic 303'], UploadedFile::fake()->createWithContent('303.pdf', "%PDF-1.4\n%%EOF\n"), $this->admin);
    }

    private function rejects(string $field, callable $callback): void
    {
        try {
            $callback();
            $this->fail("Expected a validation error on {$field}.");
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors(), json_encode($exception->errors()));
        }
    }

    private function census(array $overrides = [], int $year = 2025): void
    {
        $company = CompanyProfile::firstOrFail();
        CompanyCensusVersion::create(['company_profile_id' => $company->id, 'year' => $year, 'status' => 'reviewed',
            'settings' => [...['model303' => 'yes', 'vat_regime' => 'general', 'periodicity' => 'quarterly', 'territory' => 'common',
                'cash_accounting' => 'no', 'cash_recipient' => 'no', 'prorrata' => 'none', 'redeme' => 'no', 'sii' => 'no'], ...$overrides],
            'company_snapshot' => app(CompanyCensus::class)->identity($company),
            'company_fingerprint' => app(CompanyCensus::class)->fingerprint($company),
            'author_name' => 'Synthetic reviewer', 'source_reference' => 'Synthetic census', 'reason' => 'Synthetic census for tests']);
    }

    public function test_each_year_uses_its_own_record_layout_and_2026_stays_provisional(): void
    {
        $this->assertNull(Model390Design::for(2023));
        $this->assertSame(['390-2024-v1.03', '390-2025-v1.02', '390-2026-v1.00'], [Model390Design::for(2024)['version'],
            Model390Design::for(2025)['version'], Model390Design::for(2026)['version']]);
        $this->assertSame([369, 369, 370], [count(Model390Design::declaredBoxes(2024)), count(Model390Design::declaredBoxes(2025)),
            count(Model390Design::declaredBoxes(2026))]);
        $this->assertNotContains('112', Model390Design::declaredBoxes(2025));
        $this->assertContains('112', Model390Design::declaredBoxes(2026));
        // Boxes repeated per activity or prorrata sector cannot be stored as one box.
        foreach (['66', '114', '118'] as $box) {
            $this->assertNotContains($box, Model390Design::declaredBoxes(2025));
        }
        $this->assertSame('5. Operaciones Reg. Gral. - IVA deducible - Suma de deducciones', Model390Design::for(2025)['boxes']['64'][0]);
        $this->assertSame([true, false], [Model390Design::signed(2025, '65'), Model390Design::signed(2025, '95')]);
        $this->assertSame([false, true, []], [Model390Design::for(2025)['provisional'], Model390Design::for(2026)['provisional'],
            Model390Design::for(2026)['formulas']]);
        $this->assertSame(['669', '670'], Model390Design::rateBoxes('accrued_ordinary', 7.5));
        $this->assertNull(Model390Design::rateBoxes('deductible_domestic_current', 0));
        // Every layout file is the generated, hashed copy of the official one.
        $this->assertSame('6d33d8a4245976e55dc31ff85065b420f76d1588110dc1eb541a8039c5e3f252', Model390Design::for(2025)['layout_sha256']);
    }

    public function test_a_filed_390_is_recorded_once_per_year_with_its_own_kinds_boxes_and_signs(): void
    {
        $entries = JournalEntry::count();
        $original = $this->record();
        $this->assertSame(['390', '0A', 'annual', '390-2025-v1.02', ['05' => '4000.00', '06' => '840.00']], [$original->model,
            $original->period, $original->periodicity, $original->design_version, $original->boxes]);
        $this->assertSame($original->id, FiledDeclarationRegistry::current($original->company_profile_id, 2025, '0A', '390')->id);
        $this->assertNull(FiledDeclarationRegistry::current($original->company_profile_id, 2025, '0A'));

        $this->rejects('period', fn () => $this->record(['period' => '4T', 'receipt_number' => 'x1']));
        $this->rejects('period', fn () => $this->record(['fiscal_year' => 2023, 'receipt_number' => 'x2']));
        $this->rejects('filing_kind', fn () => $this->record(['filing_kind' => 'complementary', 'receipt_number' => 'x3']));
        $this->rejects('filing_kind', fn () => $this->record(['receipt_number' => 'x4']));
        $this->rejects('boxes', fn () => $this->record(['fiscal_year' => 2024, 'filed_on' => '2025-01-29', 'receipt_number' => 'x5', 'boxes' => ['66' => '1']]));
        $this->rejects('boxes', fn () => $this->record(['fiscal_year' => 2024, 'filed_on' => '2025-01-29', 'receipt_number' => 'x6', 'boxes' => ['112' => '1']]));
        $this->rejects('boxes', fn () => $this->record(['fiscal_year' => 2024, 'filed_on' => '2025-01-29', 'receipt_number' => 'x7', 'boxes' => ['95' => '-1.00']]));
        $this->rejects('filed_on', fn () => $this->record(['fiscal_year' => 2024, 'filed_on' => '2024-12-30', 'receipt_number' => 'x8']));
        $this->rejects('corrected_receipt_number', fn () => $this->record(['filing_kind' => 'substitute', 'receipt_number' => 'x9']));
        // Signed boxes may be negative.
        $this->assertSame('-10.00', $this->record(['fiscal_year' => 2024, 'filed_on' => '2025-01-29', 'receipt_number' => '3900000000002',
            'boxes' => ['65' => '-10']])->boxes['65']);

        $substitute = $this->record(['filing_kind' => 'substitute', 'receipt_number' => '3900000000003', 'filed_on' => '2026-03-02',
            'corrected_receipt_number' => '3900000000001', 'boxes' => ['05' => '4100.00']]);
        $this->assertSame($substitute->id, FiledDeclarationRegistry::current($original->company_profile_id, 2025, '0A', '390')->id);
        $this->assertSame([$entries, 0], [JournalEntry::count(), TaxReturn::count()]);
    }

    public function test_obligation_comes_only_from_a_current_reviewed_census(): void
    {
        $company = CompanyProfile::firstOrFail();
        $check = fn () => app(Model390Obligation::class)->check($company, 2025);
        $this->assertSame(['unavailable', 'census_not_reviewed'], [$check()['status'], $check()['reason']]);

        $this->census();
        $this->assertSame(['obliged', Model390Obligation::ACTIVITY_BASIS], [$check()['status'], $check()['basis']]);
        foreach ([[['sii' => 'yes'], 'exonerated', 'sii'], [['redeme' => 'yes'], 'exonerated', 'redeme'],
            [['vat_regime' => 'simplified'], 'exonerated', 'simplified_quarterly_common_territory'],
            [['model303' => 'no'], 'not_obliged', 'no_periodic_returns'],
            [['vat_regime' => 'mixed'], 'unavailable', 'regime_or_territory_not_modelled'],
            [['territory' => 'mixed'], 'unavailable', 'regime_or_territory_not_modelled']] as [$settings, $status, $reason]) {
            $this->census($settings);
            $this->assertSame([$status, $reason], [$check()['status'], $check()['reason']], json_encode($settings));
        }
    }

    public function test_the_annual_projection_regroups_the_quarterly_documents_by_rate_and_never_sums_303_results(): void
    {
        $empty = ['supported' => true, 'groups' => [], 'deductions' => [], 'pendingIssued' => [], 'pendingReceived' => [],
            'zero_rate' => ['documents' => 0], 'self_assessed' => ['accrued' => [], 'deductions' => []], 'imports' => ['deductions' => []]];
        $previews = [
            1 => [...$empty, 'groups' => [['rate' => 21, 'documents' => [['base' => 1000, 'vat' => 210], ['base' => 100.05, 'vat' => 21.01]]],
                ['rate' => null, 'documents' => [['base' => -50, 'vat' => -10.5]]]],
                'deductions' => [['base_box' => '28', 'documents' => [['rate' => 21, 'base' => 400, 'deductible_vat' => 84],
                    ['rate' => 10, 'base' => 100, 'deductible_vat' => 10], ['rate' => 3, 'base' => 1, 'deductible_vat' => 0.03]]],
                    ['base_box' => '30', 'documents' => [['rate' => 21, 'base' => 2000, 'deductible_vat' => 420]]]],
                'pendingIssued' => [['source_id' => 9]], 'zero_rate' => ['documents' => 2]],
            2 => [...$empty, 'groups' => [['rate' => 10, 'documents' => [['base' => 300, 'vat' => 30]]]],
                'self_assessed' => ['accrued' => [['documents' => [
                    ['operation_kind' => 'intra_eu_goods', 'rate' => 21, 'base' => 1000, 'vat' => 210],
                    ['operation_kind' => 'intra_eu_services', 'rate' => 21, 'base' => 200, 'vat' => 42],
                    ['operation_kind' => 'reverse_charge_domestic', 'rate' => 21, 'base' => 500, 'vat' => 105]]]],
                    'deductions' => [['documents' => [
                        ['operation_kind' => 'intra_eu_goods', 'investment' => true, 'rate' => 21, 'base' => 1000, 'deductible_vat' => 210],
                        ['operation_kind' => 'intra_eu_services', 'investment' => false, 'rate' => 21, 'base' => 200, 'deductible_vat' => 42],
                        ['operation_kind' => 'reverse_charge_domestic', 'investment' => false, 'rate' => 21, 'base' => 500, 'deductible_vat' => 100]]]]],
                'imports' => ['deductions' => [['base_box' => '32', 'documents' => [['base' => 1050.4, 'deductible_vat' => 220.58]]],
                    ['base_box' => '34', 'documents' => []]]]],
            3 => $empty,
            4 => ['supported' => false],
        ];
        $mock = $this->mock(Model303Projection::class);
        foreach ($previews as $quarter => $preview) {
            $mock->shouldReceive('make')->with(2025, $quarter)->andReturn(['books' => [], 'preview' => $preview]);
        }

        $result = app(Model390Projection::class)->make(2025);
        $boxes = $result['boxes'];
        $this->assertSame([1100.05, 231.01, 300.0, 30.0, -50.0, -10.5], [$boxes['05'], $boxes['06'], $boxes['03'], $boxes['04'], $boxes['29'], $boxes['30']]);
        $this->assertSame([1000.0, 210.0, 200.0, 42.0, 500.0, 105.0], [$boxes['25'], $boxes['26'], $boxes['551'], $boxes['552'], $boxes['27'], $boxes['28']]);
        $this->assertSame([900.0, 184.0, 100.0, 10.0, 1000.0, 194.0], [$boxes['605'], $boxes['606'], $boxes['603'], $boxes['604'], $boxes['48'], $boxes['49']]);
        $this->assertSame([2000.0, 420.0, 1000.0, 210.0, 200.0, 42.0], [$boxes['50'], $boxes['51'], $boxes['58'], $boxes['59'], $boxes['597'], $boxes['598']]);
        $this->assertSame([1050.4, 220.58, null], [$boxes['52'], $boxes['53'], $boxes['54']]);
        $this->assertArrayNotHasKey('621', $boxes);
        // Zero-rated supplies, volume of operations and results are never calculated; absent rates are not guessed.
        foreach (['700', '701', '33', '34', '64', '65', '95', '99', '108'] as $box) {
            $this->assertArrayNotHasKey($box, $boxes);
        }
        $this->assertNull($boxes['01']);
        $this->assertSame(['issued' => 1, 'received' => 0, 'zero_rate' => 2, 'rate_without_box' => 1, 'unsupported_quarters' => [4]], $result['pending']);
        $this->assertSame([false, false], [$result['year_complete'], $result['ready']]);
    }

    public function test_the_projection_uses_the_real_quarterly_reviews_without_touching_books(): void
    {
        FiscalYear::updateOrCreate(['year' => 2026], ['starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'status' => 'open']);
        $entries = JournalEntry::count();
        $expense = fn (array $overrides) => EconomicFixture::expense(['expense_category_id' => ExpenseCategory::firstOrFail()->id,
            'created_by' => $this->admin->id, 'number' => 'EXP-390-'.bin2hex(random_bytes(3)), 'type' => 'invoice',
            'expense_date' => '2026-08-10', 'subtotal' => 1000, 'tax_amount' => 0, 'amount' => 1000, 'status' => 'pending', ...$overrides]);
        $intra = $expense(['document_number' => 'EU-390', 'issuer_legal_name' => 'Lieferant GmbH', 'issuer_tax_id' => 'DE123456789',
            'issuer_country' => 'DE', 'currency_code' => 'EUR', 'tax_regime' => 'intra_community']);
        app(SelfAssessedVat::class)->review($intra, ['revision' => app(SelfAssessedVat::class)->revision($intra), 'operation_kind' => 'intra_eu_services',
            'investment' => false, 'supplier_vat_number' => 'DE123456789', 'invoice_mention_confirmed' => true, 'tax_rate' => '21',
            'deductible_vat' => '210.00', 'accrual_year' => 2026, 'accrual_quarter' => 3, 'deduction_year' => 2026, 'deduction_quarter' => 3,
            'source_reference' => 'Invoice', 'reason' => 'Synthetic'], $this->admin);
        $import = $expense(['document_number' => 'CN-390', 'issuer_legal_name' => 'Shenzhen Ltd', 'issuer_tax_id' => 'CN9144', 'issuer_country' => 'CN',
            'currency_code' => 'USD', 'tax_regime' => 'import']);
        app(ImportVat::class)->review($import, ['revision' => app(ImportVat::class)->revision($import), 'customs_reference' => '26ES00281112345678',
            'customs_date' => '2026-08-20', 'investment' => true, 'taxable_base' => '900', 'import_vat' => '189', 'deductible_vat' => '189',
            'deduction_year' => 2026, 'deduction_quarter' => 4, 'customs_document_confirmed' => true, 'source_reference' => 'DUA', 'reason' => 'Synthetic'], $this->admin);

        $result = app(Model390Projection::class)->make(2026);
        $this->assertSame([1000.0, 210.0, 1000.0, 210.0, 900.0, 189.0], [$result['boxes']['551'], $result['boxes']['552'],
            $result['boxes']['637'], $result['boxes']['598'], $result['boxes']['54'], $result['boxes']['55']]);
        $this->assertSame([true, false, '390-2026-v1.00'], [$result['provisional'], $result['year_complete'], $result['version']]);
        $this->assertSame($entries, JournalEntry::count());
    }

    public function test_reconciliation_checks_the_390_against_the_filed_303s_the_erp_and_the_formulas(): void
    {
        $this->census();
        $filing = $this->record(['boxes' => ['05' => '4000.00', '06' => '840.00', '03' => '100.00', '04' => '10.00', '29' => '-50.00', '30' => '-10.50',
            '34' => '839.50', '47' => '839.50', '48' => '400.00', '49' => '84.00', '64' => '84.00', '65' => '755.50', '84' => '755.50',
            '86' => '755.50', '95' => '800.00', '97' => '44.50', '99' => '4050.00', '108' => '4050.00']]);
        $base = ['07' => '1000.00', '09' => '210.00', '28' => '100.00', '29' => '21.00'];
        $this->quarterly('1T', $base + ['04' => '100.00', '06' => '10.00', '14' => '-50.00', '15' => '-10.50', '69' => '178.50', '71' => '178.50'], '303Q1');
        $this->quarterly('2T', $base + ['69' => '189.00', '71' => '189.00'], '303Q2');
        $this->quarterly('3T', $base + ['69' => '432.50', '71' => '432.50'], '303Q3');
        $projection = ['boxes' => ['05' => 4000.0, '06' => 840.0, '48' => 400.0, '49' => 84.01, '01' => null], 'year_complete' => true, 'pending' => []];
        $reconciliation = app(Model390Reconciliation::class);

        // Without the fourth quarter nothing periodic is concluded.
        $result = $reconciliation->make($filing, $projection, $reconciliation->periodicFilings($filing->company_profile_id, 2025));
        $this->assertSame(['incomplete'], collect($result['periodic_checks'])->pluck('status')->unique()->values()->all());
        $this->assertSame(['4T'], $result['periodic_checks'][0]['missing_periods']);

        $this->quarterly('4T', $base + ['69' => '-44.50', '71' => '-44.50'], '303Q4');
        $result = $reconciliation->make($filing, $projection, $reconciliation->periodicFilings($filing->company_profile_id, 2025));
        $checks = collect($result['periodic_checks'])->keyBy('rule');
        $this->assertSame(['matches', '4000.00'], [$checks['390[05] = Σ303[07]']['status'], $checks['390[05] = Σ303[07]']['expected']]);
        $this->assertSame('matches', $checks['390[06] = Σ303[09]']['status']);
        $this->assertSame(['matches', 'matches'], [$checks['390[03] = Σ303[04]']['status'], $checks['390[29+649+31] = Σ303[14]']['status']]);
        $this->assertSame(['matches', 'matches'], [$checks['390[48+512] = Σ303[28]']['status'], $checks['390[49+513] = Σ303[29]']['status']]);
        // The negative fourth quarter adds nothing to the amounts to pay.
        $this->assertSame(['matches', '800.00'], [$checks['390[95] = Σ max(0, 303[69])']['status'], $checks['390[95] = Σ max(0, 303[69])']['expected']]);
        $this->assertSame(['matches', '44.50'], [$checks['390[97+98] = |303[71]| of the last period when negative']['status'],
            $checks['390[97+98] = |303[71]| of the last period when negative']['expected']]);

        $boxes = collect($result['boxes'])->keyBy('box');
        $this->assertSame(['matches', 'differs', 'no_data', 'erp_not_calculated'], [$boxes['05']['status'], $boxes['49']['status'],
            $boxes['01']['status'], $boxes['95']['status']]);
        $formulas = collect($result['internal_checks'])->keyBy(fn ($check) => strtok($check['rule'], ' '));
        $this->assertSame(['matches', 'matches', 'matches', 'matches', 'matches'], [$formulas['34']['status'], $formulas['47']['status'],
            $formulas['84']['status'], $formulas['86']['status'], $formulas['108']['status']]);
        $this->assertSame('incomplete', $formulas['33']['status']);
        $this->assertSame(['available', 'obliged', 'intact', true, false], [$result['internal_checks_status'], $result['obligation']['status'],
            $result['receipt'], $result['design_current'], $result['ready']]);
        $this->assertSame($result['filing']['id'], $reconciliation->forYear($filing->company_profile_id, 2025)['filing']['id']);
        $this->assertNull($reconciliation->forYear($filing->company_profile_id, 2024));
    }

    public function test_2026_is_recorded_against_its_provisional_layout_without_formula_checks(): void
    {
        $this->travelTo(now()->setDate(2027, 1, 20));
        $filing = $this->record(['fiscal_year' => 2026, 'filed_on' => '2027-01-20', 'receipt_number' => '3902026000001',
            'boxes' => ['112' => '5.00', '34' => '1.00']]);
        $result = app(Model390Reconciliation::class)->make($filing, ['boxes' => []], []);
        $this->assertSame(['390-2026-v1.00', true, [], 'instructions_not_published'], [$filing->design_version, $result['provisional'],
            $result['internal_checks'], $result['internal_checks_status']]);
    }
}
