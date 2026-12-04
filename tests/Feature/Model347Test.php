<?php

namespace Tests\Feature;

use App\Models\CompanyCensusVersion;
use App\Models\CompanyProfile;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Filed347Record;
use App\Models\FiledTaxDeclaration;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Models\Person;
use App\Models\SalesDocument;
use App\Models\TaxReturn;
use App\Models\User;
use App\Services\Tax\CompanyCensus;
use App\Services\Tax\ExpenseDocumentaryCalculation;
use App\Services\Tax\ExpenseFiscalReview;
use App\Services\Tax\FiledDeclarationRegistry;
use App\Services\Tax\Model347Design;
use App\Services\Tax\Model347Obligation;
use App\Services\Tax\Model347Projection;
use App\Services\Tax\Model347Reconciliation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Support\EconomicFixture;
use Tests\TestCase;

class Model347Test extends TestCase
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
        FiscalYear::updateOrCreate(['year' => 2026], ['starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'status' => 'open']);
    }

    private function party(array $overrides = []): array
    {
        return ['declared_tax_id' => 'B12345674', 'name' => 'CLIENTE SINTETICO SL', 'province_code' => '28', 'operation_key' => 'B',
            'annual_amount' => '4840.00', 'q1_amount' => '1210.00', 'q2_amount' => '0', 'q3_amount' => '3630.00', 'q4_amount' => '0', ...$overrides];
    }

    private function record(array $data = []): FiledTaxDeclaration
    {
        return app(FiledDeclarationRegistry::class)->record($data + ['model' => '347', 'fiscal_year' => 2025, 'period' => '0A',
            'filing_kind' => 'original', 'receipt_number' => '3470000000001', 'csv' => 'SYNTHETIC347', 'filed_on' => '2026-02-20',
            'boxes' => ['declared_count' => '1', 'annual_total' => '4840.00'], 'records' => [$this->party()],
            'reason' => 'Synthetic 347 typed from receipt'],
            UploadedFile::fake()->createWithContent('347.pdf', "%PDF-1.4\n% synthetic\n%%EOF\n"), $this->admin);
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

    private function census(array $overrides = [], int $year = 2026): void
    {
        $company = CompanyProfile::firstOrFail();
        CompanyCensusVersion::create(['company_profile_id' => $company->id, 'year' => $year, 'status' => 'reviewed',
            'settings' => [...['model303' => 'yes', 'vat_regime' => 'general', 'periodicity' => 'quarterly', 'territory' => 'common',
                'cash_accounting' => 'no', 'cash_recipient' => 'no', 'prorrata' => 'none', 'redeme' => 'no', 'sii' => 'no'], ...$overrides],
            'company_snapshot' => app(CompanyCensus::class)->identity($company),
            'company_fingerprint' => app(CompanyCensus::class)->fingerprint($company),
            'author_name' => 'Synthetic reviewer', 'source_reference' => 'Synthetic census', 'reason' => 'Synthetic census for tests']);
    }

    private function invoice(array $snapshot, string $date, string $amount, array $overrides = []): SalesDocument
    {
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Synthetic 347 customer']);

        return SalesDocument::create(['type' => 'invoice', 'person_id' => $customer->id, 'number' => 'S347-'.Str::random(10),
            'status' => 'issued', 'issue_date' => $date, 'due_date' => $date, 'locked_at' => now(), 'subtotal' => $amount, 'tax_amount' => 0,
            'amount' => $amount, 'paid_amount' => 0, 'customer_snapshot' => ['company_name' => 'Cliente Sintético SL', 'country' => 'ES',
                'postal_code' => '28001', ...$snapshot], ...$overrides]);
    }

    private function expense(array $overrides = [], bool $review = true): Expense
    {
        $calculation = app(ExpenseDocumentaryCalculation::class)->calculate([
            'currency_code' => 'EUR', 'tax_regime' => 'standard', 'withholding_rate' => '0', 'withholding_amount' => '0',
            'tax_lines' => [['calculation_id' => 'line-1', 'kind' => 'vat', 'taxable_base' => '3000', 'tax_rate' => '21', 'tax_amount' => '630', 'deductible_percent' => '100']],
        ], 'Supplier documentary quota');
        $lines = $calculation['tax_lines'];
        unset($calculation['tax_lines']);
        $expense = EconomicFixture::expense([...$calculation, 'expense_category_id' => ExpenseCategory::firstOrFail()->id,
            'number' => 'EXP-347-'.Str::random(6), 'type' => 'invoice', 'document_number' => 'SUP-'.Str::random(8),
            'issuer_legal_name' => 'Proveedor Sintético SA', 'issuer_tax_id' => 'A58818501', 'issuer_country' => 'ES',
            'expense_date' => '2026-09-15', 'currency_code' => 'EUR', 'tax_regime' => 'standard', 'status' => 'pending', ...$overrides]);
        $expense->taxLines()->createMany($lines);
        if ($review) {
            $this->actingAs($this->admin)->post(route('tax.expenses.classification.update', $expense), [
                'revision' => app(ExpenseFiscalReview::class)->revision($expense->fresh()), 'operation_class' => 'domestic_current',
                'reason' => 'Invoice, VAT territory and deduction period checked', 'confirmed' => true, 'source_reference' => 'Supplier invoice',
                'registered_on' => $expense->expense_date->toDateString(), 'deduction_year' => 2026, 'deduction_quarter' => 4])->assertSessionHasNoErrors();
        }

        return $expense->fresh();
    }

    public function test_one_official_layout_serves_2025_onwards_and_2024_stays_provisional(): void
    {
        $this->assertNull(Model347Design::for(2023));
        $this->assertSame([true, false, false], [Model347Design::for(2024)['provisional'], Model347Design::for(2025)['provisional'],
            Model347Design::for(2026)['provisional']]);
        $this->assertSame('14583ea5ee04441356c4572d30630d46bfe0818366e575ac186370dd3fe38361', Model347Design::for(2025)['source_sha256']);
        $this->assertSame(['B12345674', '12345678Z', 'X1234567L', 'A58818501', null, null], [Model347Design::spanishTaxId('ES-B12345674'),
            Model347Design::spanishTaxId('12345678z'), Model347Design::spanishTaxId('X1234567L'), Model347Design::spanishTaxId('A58818501'),
            Model347Design::spanishTaxId('DE123456789'), Model347Design::spanishTaxId(null)]);
        $this->assertSame(['28', '01', '52', null, null], [Model347Design::provinceFromPostalCode('28001'), Model347Design::provinceFromPostalCode('01005'),
            Model347Design::provinceFromPostalCode('52001'), Model347Design::provinceFromPostalCode('53000'), Model347Design::provinceFromPostalCode('2800')]);
    }

    public function test_a_filed_347_keeps_its_declared_party_records_and_its_chain_of_filings(): void
    {
        $entries = JournalEntry::count();
        $original = $this->record();
        $this->assertSame(['347', '0A', 'annual', '347-2025-siguientes'], [$original->model, $original->period, $original->periodicity, $original->design_version]);
        $record = $original->records()->firstOrFail();
        $this->assertSame(['B12345674', 'B', '4840.00', '0.00', null, 2025, false], [$record->declared_tax_id, $record->operation_key,
            $record->annual_amount, $record->q2_amount, $record->cash_amount, $record->cash_year, $record->reverse_charge]);
        $this->expectsAppendOnly($record);

        foreach ([
            ['records.0.declared_tax_id', ['records' => [$this->party(['declared_tax_id' => 'DE123456789'])]]],
            ['records.0.province_code', ['records' => [$this->party(['province_code' => '99'])]]],
            ['records.0.province_code', ['records' => [$this->party(['province_code' => '53'])]]],
            ['records.0.operation_key', ['records' => [$this->party(['operation_key' => 'Z'])]]],
            ['records.0.annual_amount', ['records' => [$this->party(['annual_amount' => '1.234'])]]],
            ['records.0.cash_amount', ['records' => [$this->party(['cash_amount' => '-7000'])]]],
            ['records.1.declared_tax_id', ['records' => [$this->party(), $this->party()]]],
            ['records', ['records' => []]],
            ['boxes', ['boxes' => ['declared_count' => '1']]],
            ['boxes', ['boxes' => ['declared_count' => '1', 'annual_total' => '1', '05' => '1']]],
            ['filing_kind', ['filing_kind' => 'substitute_insolvency']],
            ['corrected_receipt_number', ['filing_kind' => 'complementary']],
            ['period', ['period' => '4T']],
            ['period', ['fiscal_year' => 2023]],
            ['filing_kind', []],
        ] as $index => [$field, $data]) {
            $this->rejects($field, fn () => $this->record(['receipt_number' => "x{$index}", ...$data]));
        }
        $this->assertSame(1, Filed347Record::count());

        // A non-resident is declared with 99 and its country.
        $complementary = $this->record(['filing_kind' => 'complementary', 'receipt_number' => '3470000000002', 'filed_on' => '2026-03-02',
            'corrected_receipt_number' => '3470000000001', 'boxes' => ['declared_count' => '1', 'annual_total' => '3500.00'],
            'records' => [$this->party(['declared_tax_id' => '12345678Z', 'name' => 'GARCIA LOPEZ ANA', 'province_code' => '99',
                'country_code' => 'pt', 'operation_key' => 'A', 'annual_amount' => '3500', 'reverse_charge' => true])]]);
        $this->assertSame(['PT', true], [$complementary->records()->first()->country_code, $complementary->records()->first()->reverse_charge]);
        $this->assertSame($complementary->id, FiledDeclarationRegistry::current($original->company_profile_id, 2025, '0A', '347')->id);
        $this->assertSame([$entries, 0], [JournalEntry::count(), TaxReturn::count()]);
    }

    private function expectsAppendOnly(Filed347Record $record): void
    {
        foreach ([fn () => $record->update(['annual_amount' => '1.00']), fn () => $record->delete()] as $change) {
            try {
                $change();
                $this->fail('A filed 347 record must be append-only.');
            } catch (\LogicException) {
                $this->assertSame('4840.00', $record->fresh()->annual_amount);
            }
        }
    }

    public function test_the_projection_groups_by_nif_and_explains_every_document_left_out(): void
    {
        // Customer above the threshold, with a credit note and cash above 6,000 euros.
        $big = $this->invoice(['tax_id' => 'B12345674'], '2026-02-10', '5000.00');
        $this->invoice(['tax_id' => 'ES-B12345674', 'postal_code' => '28002'], '2026-08-10', '2000.00');
        $this->invoice(['tax_id' => 'B12345674'], '2026-08-20', '500.00', ['type' => 'credit_note']);
        $big->payments()->create(['paid_at' => '2026-03-01', 'amount' => '5000.00', 'method' => 'cash']);
        $this->invoice(['tax_id' => 'B12345674'], '2026-09-01', '1500.00')->payments()->create(['paid_at' => '2026-09-02', 'amount' => '1500.00', 'method' => 'cash']);
        // Below the threshold, foreign, without NIF, advance.
        $this->invoice(['tax_id' => 'A58818501'], '2026-05-01', '3005.06');
        $this->invoice(['tax_id' => 'FR12345678901', 'country' => 'FR'], '2026-05-02', '9000.00');
        $this->invoice(['tax_id' => null], '2026-05-03', '9000.00');
        $this->invoice(['tax_id' => '12345678Z'], '2026-05-04', '9000.00', ['collect_before_invoice' => true]);
        // An invoice of another year does not count.
        $this->invoice(['tax_id' => 'B12345674'], '2025-12-31', '9000.00');

        $this->expense();
        $this->expense(['expense_date' => '2026-10-01']);
        $this->expense(['withholding_amount' => '450', 'withholding_rate' => '15'], false);
        $this->expense(['tax_regime' => 'intra_community', 'issuer_country' => 'DE', 'issuer_tax_id' => 'DE123456789'], false);
        $this->expense(['document_number' => 'PENDING-1'], false);

        $entries = JournalEntry::count();
        $result = app(Model347Projection::class)->make(2026);
        $records = collect($result['records'])->keyBy(fn ($record) => $record['declared_tax_id'].'|'.$record['operation_key']);
        $this->assertSame(['B12345674|B', 'A58818501|A'], $records->keys()->all());
        $sales = $records['B12345674|B'];
        $this->assertSame(['8000.00', '5000.00', '0.00', '3000.00', '0.00', '6500.00', '28'], [$sales['annual_amount'], $sales['q1_amount'],
            $sales['q2_amount'], $sales['q3_amount'], $sales['q4_amount'], $sales['cash_amount'], $sales['province_code']]);
        $this->assertSame(['7260.00', '7260.00', null, false], [$records['A58818501|A']['annual_amount'], $records['A58818501|A']['q4_amount'],
            $records['A58818501|A']['cash_amount'], $records['A58818501|A']['reverse_charge']]);
        $this->assertSame([['declared_tax_id' => 'A58818501', 'operation_key' => 'B', 'annual_amount' => '3005.06']], $result['below_threshold']);
        $this->assertEqualsCanonicalizing(['foreign_customer', 'withholding_190_180', 'intra_community_349'], collect($result['excluded'])->pluck('reason')->all());
        $this->assertEqualsCanonicalizing(['tax_id_missing_or_invalid', 'advance_review', 'fiscal_review_pending'], collect($result['pending'])->pluck('reason')->all());
        $this->assertSame([false, false, true], [$result['year_complete'], $result['ready'], $result['supported']]);
        $this->assertSame($entries, JournalEntry::count());
        $this->assertFalse(app(Model347Projection::class)->make(2023)['supported']);
    }

    public function test_obligation_needs_a_reviewed_census_and_never_concludes_from_an_incomplete_year(): void
    {
        $company = CompanyProfile::firstOrFail();
        $empty = ['supported' => true, 'records' => [], 'pending' => [], 'year_complete' => true];
        $check = fn (array $projection = []) => app(Model347Obligation::class)->check($company, 2026, $projection + $empty);
        $this->assertSame(['unavailable', 'census_not_reviewed'], [$check()['status'], $check()['reason']]);
        $this->census();
        $this->assertSame(['not_obliged', 'no_party_above_threshold'], [$check()['status'], $check()['reason']]);
        $this->assertSame(['unavailable', 'erp_incomplete'], [$check(['year_complete' => false])['status'], $check(['pending' => [['reason' => 'x']]])['reason']]);
        $this->assertSame('obliged', $check(['records' => [['declared_tax_id' => 'B12345674']]])['status']);
        foreach ([[['sii' => 'yes'], 'exonerated', 'sii'], [['cash_accounting' => 'yes'], 'unavailable', 'regime_or_territory_not_modelled'],
            [['territory' => 'foral'], 'unavailable', 'regime_or_territory_not_modelled']] as [$settings, $status, $reason]) {
            $this->census($settings);
            $this->assertSame([$status, $reason], [$check()['status'], $check()['reason']], json_encode($settings));
        }
    }

    public function test_reconciliation_compares_the_records_in_force_party_by_party(): void
    {
        $original = $this->record(['boxes' => ['declared_count' => '3', 'annual_total' => '8840.00', 'property_count' => '0'], 'records' => [
            $this->party(),
            $this->party(['declared_tax_id' => 'A58818501', 'operation_key' => 'A', 'annual_amount' => '4000.00', 'q1_amount' => '4000.00', 'q3_amount' => '0']),
            $this->party(['declared_tax_id' => '12345678Z', 'lease_premises' => true, 'annual_amount' => '160.00']),
        ]]);
        $complementary = $this->record(['filing_kind' => 'complementary', 'receipt_number' => '3470000000002', 'filed_on' => '2026-03-02',
            'corrected_receipt_number' => '3470000000001', 'boxes' => ['declared_count' => '1', 'annual_total' => '3200.00'],
            'records' => [$this->party(['declared_tax_id' => 'X1234567L', 'annual_amount' => '3200.00', 'q1_amount' => '3200.00', 'q3_amount' => '0'])]]);
        $erp = fn (string $taxId, string $key, string $annual, array $quarters, ?string $cash = null) => ['declared_tax_id' => $taxId,
            'operation_key' => $key, ...array_fill_keys(Model347Design::FLAGS, false), 'annual_amount' => $annual, 'q1_amount' => $quarters[0],
            'q2_amount' => $quarters[1], 'q3_amount' => $quarters[2], 'q4_amount' => $quarters[3], 'cash_amount' => $cash];
        $projection = ['supported' => true, 'year_complete' => true, 'pending' => [], 'excluded' => [['reason' => 'foreign_customer']],
            'below_threshold' => [['declared_tax_id' => 'X1234567L', 'operation_key' => 'B', 'annual_amount' => '3000.00']],
            'not_calculated' => Model347Projection::NOT_CALCULATED, 'records' => [
                $erp('B12345674', 'B', '4840.00', ['1210.00', '0.00', '3630.00', '0.00']),
                $erp('A58818501', 'A', '4000.00', ['3000.00', '1000.00', '0.00', '0.00']),
                $erp('B99999998', 'B', '5000.00', ['5000.00', '0.00', '0.00', '0.00'], '6100.00'),
            ]];

        $result = app(Model347Reconciliation::class)->make($complementary, $projection);
        $rows = collect($result['records'])->keyBy(fn ($row) => $row['declared_tax_id'].'|'.$row['operation_key']);
        $this->assertSame([$original->id, $complementary->id], array_column($result['chain'], 'id'));
        $this->assertSame(['matches', 'differs', 'erp_not_calculated', 'missing_in_erp', 'missing_in_filing'], [$rows['B12345674|B']['status'],
            $rows['A58818501|A']['status'], $rows['12345678Z|B']['status'], $rows['X1234567L|B']['status'], $rows['B99999998|B']['status']]);
        $this->assertSame(['q1_amount', 'q2_amount'], array_keys($rows['A58818501|A']['differences']));
        $this->assertSame('below_threshold_in_erp', $rows['X1234567L|B']['reason']);
        $summary = collect($result['summary_checks'])->groupBy('filing_id');
        $this->assertSame(['matches', 'differs', 'not_checked'], $summary[$original->id]->pluck('status')->all());
        $this->assertSame('9000.00', $summary[$original->id][1]['expected']);
        $this->assertSame(['matches', 'matches', 'not_declared'], $summary[$complementary->id]->pluck('status')->all());
        $this->assertSame([[], ['foreign_customer' => 1], false], [$result['duplicates'], $result['erp']['excluded'], $result['ready']]);

        // A substitute replaces everything before it.
        $substitute = $this->record(['filing_kind' => 'substitute', 'receipt_number' => '3470000000003', 'filed_on' => '2026-03-05',
            'corrected_receipt_number' => '3470000000002']);
        $result = app(Model347Reconciliation::class)->make($substitute, $projection);
        $this->assertSame([$substitute->id], array_column($result['chain'], 'id'));
        $this->assertSame(['A58818501|A|0|0|0|0|2025', 'B12345674|B|0|0|0|0|2025', 'B99999998|B|0|0|0|0|2025'], collect($result['records'])->pluck('identity')->all());
        $this->assertNull(app(Model347Reconciliation::class)->forYear($original->company_profile_id, 2024));
    }
}
