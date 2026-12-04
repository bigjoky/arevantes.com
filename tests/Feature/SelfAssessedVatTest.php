<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FiledTaxDeclaration;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Models\SelfAssessedVatReview;
use App\Models\TaxReturn;
use App\Models\User;
use App\Services\Tax\FiledDeclarationReconciliation;
use App\Services\Tax\FiledDeclarationRegistry;
use App\Services\Tax\Model303Preview;
use App\Services\Tax\Model303Projection;
use App\Services\Tax\SelfAssessedVat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\EconomicFixture;
use Tests\TestCase;

class SelfAssessedVatTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 3));
        FiscalYear::updateOrCreate(['year' => 2026], ['starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'status' => 'open']);
        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    private function expense(array $overrides = []): Expense
    {
        return EconomicFixture::expense(['expense_category_id' => ExpenseCategory::firstOrFail()->id, 'created_by' => $this->admin->id,
            'number' => 'EXP-SELF-'.bin2hex(random_bytes(3)), 'type' => 'invoice', 'document_number' => 'EU-2026-7',
            'issuer_legal_name' => 'Lieferant GmbH', 'issuer_tax_id' => 'DE123456789', 'issuer_country' => 'DE',
            'expense_date' => '2026-08-10', 'currency_code' => 'EUR', 'tax_regime' => 'intra_community',
            'subtotal' => 1000, 'tax_amount' => 0, 'amount' => 1000, 'status' => 'pending', ...$overrides]);
    }

    private function review(Expense $expense, array $data = [], ?User $user = null): SelfAssessedVatReview
    {
        return app(SelfAssessedVat::class)->review($expense, $data + ['revision' => app(SelfAssessedVat::class)->revision($expense->fresh()),
            'operation_kind' => 'intra_eu_goods', 'investment' => false, 'supplier_vat_number' => 'DE 123456789',
            'invoice_mention_confirmed' => true, 'tax_rate' => '21', 'deductible_vat' => '210.00',
            'accrual_year' => 2026, 'accrual_quarter' => 3, 'deduction_year' => 2026, 'deduction_quarter' => 3,
            'source_reference' => 'Supplier invoice EU-2026-7', 'reason' => 'Intra-EU acquisition checked'], $user ?? $this->admin);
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

    private function group(array $preview, string $part, string $box): array
    {
        return collect($preview['self_assessed'][$part])->firstWhere('base_box', $box);
    }

    public function test_intra_eu_acquisition_accrues_in_10_11_and_is_deducted_in_36_37_without_touching_books(): void
    {
        $expense = $this->expense();
        $entries = JournalEntry::count();
        $review = $this->review($expense);
        $this->assertSame(['1000.00', '210.00', '210.00', 'DE123456789', '303-2026-2T-4T-v6'], [$review->taxable_base,
            $review->output_vat, $review->deductible_vat, $review->supplier_vat_number, $review->design_version]);

        $preview = app(Model303Projection::class)->make(2026, 3)['preview'];
        $this->assertSame([1000.0, 210.0], [$this->group($preview, 'accrued', '10')['base'], $this->group($preview, 'accrued', '10')['vat']]);
        $this->assertSame([1000.0, 210.0], [$this->group($preview, 'deductions', '36')['base'], $this->group($preview, 'deductions', '36')['vat']]);
        $this->assertNull($this->group($preview, 'accrued', '12')['vat']);
        $this->assertNull($this->group($preview, 'deductions', '28')['vat']);
        $this->assertFalse(collect($preview['pendingReceived'])->contains('source_id', $expense->id));
        $boxes = Model303Preview::boxes($preview);
        $this->assertSame([210.0, 210.0, null], [$boxes['11'], $boxes['37'], $boxes['13']]);
        $this->assertFalse($preview['ready']);
        $this->assertSame($entries, JournalEntry::count());
        $this->assertSame('1000.00', $expense->fresh()->subtotal);

        // Without a review the expense stays pending and no box is calculated.
        $other = $this->expense(['document_number' => 'EU-2026-8']);
        $preview = app(Model303Projection::class)->make(2026, 3)['preview'];
        $this->assertTrue(collect($preview['pendingReceived'])->contains('source_id', $other->id));
        $this->assertSame(210.0, $this->group($preview, 'accrued', '10')['vat']);
    }

    public function test_reverse_charge_accrues_in_12_13_and_is_deducted_as_an_interior_operation_in_its_own_period(): void
    {
        $works = $this->expense(['tax_regime' => 'reverse_charge', 'issuer_country' => 'ES', 'issuer_tax_id' => 'B12345678',
            'issuer_legal_name' => 'Subcontrata SL', 'expense_date' => '2026-09-20', 'subtotal' => 500, 'amount' => 500]);
        $this->rejects('legal_basis', fn () => $this->review($works, ['operation_kind' => 'reverse_charge_domestic']));
        $this->review($works, ['operation_kind' => 'reverse_charge_domestic', 'legal_basis' => 'Art. 84.Uno.2.º f) LIVA',
            'investment' => true, 'deductible_vat' => '100.00', 'deduction_quarter' => 4]);
        $software = $this->expense(['tax_regime' => 'reverse_charge', 'issuer_country' => 'US', 'issuer_tax_id' => 'US-991',
            'issuer_legal_name' => 'Software Inc', 'subtotal' => 100.05, 'amount' => 100.05]);
        $this->rejects('operation_kind', fn () => $this->review($this->expense(['tax_regime' => 'reverse_charge', 'document_number' => 'X']),
            ['operation_kind' => 'reverse_charge_foreign_services']));
        $review = $this->review($software, ['operation_kind' => 'reverse_charge_foreign_services', 'deductible_vat' => '21.01']);
        $this->assertSame('21.01', $review->output_vat);

        $third = app(Model303Projection::class)->make(2026, 3)['preview'];
        $this->assertSame([600.05, 126.01], [$this->group($third, 'accrued', '12')['base'], $this->group($third, 'accrued', '12')['vat']]);
        $this->assertSame([100.05, 21.01], [$this->group($third, 'deductions', '28')['base'], $this->group($third, 'deductions', '28')['vat']]);
        $this->assertNull($this->group($third, 'deductions', '30')['vat']);
        $fourth = app(Model303Projection::class)->make(2026, 4)['preview'];
        $this->assertNull($this->group($fourth, 'accrued', '12')['vat']);
        $this->assertSame([500.0, 100.0], [$this->group($fourth, 'deductions', '30')['base'], $this->group($fourth, 'deductions', '30')['vat']]);
    }

    public function test_every_decision_is_explicit_and_checked_against_the_official_design(): void
    {
        $expense = $this->expense();
        $this->rejects('operation_kind', fn () => $this->review($expense, ['operation_kind' => 'reverse_charge_domestic']));
        $this->rejects('operation_kind', fn () => $this->review($expense, ['operation_kind' => 'import']));
        $this->rejects('supplier_vat_number', fn () => $this->review($expense, ['supplier_vat_number' => 'FR12345678901']));
        $this->rejects('supplier_vat_number', fn () => $this->review($expense, ['supplier_vat_number' => null]));
        $this->rejects('investment', fn () => $this->review($expense, ['operation_kind' => 'intra_eu_services', 'investment' => true]));
        $this->rejects('tax_rate', fn () => $this->review($expense, ['tax_rate' => '5']));
        $this->rejects('tax_rate', fn () => $this->review($expense, ['tax_rate' => '21.001']));
        $this->rejects('deductible_vat', fn () => $this->review($expense, ['deductible_vat' => '210.01']));
        $this->rejects('deduction_quarter', fn () => $this->review($expense, ['deduction_quarter' => 2]));
        $this->rejects('accrual_quarter', fn () => $this->review($expense, ['accrual_year' => 2023, 'accrual_quarter' => 4]));
        $this->rejects('accrual_quarter', fn () => $this->review($expense, ['accrual_year' => 2025, 'accrual_quarter' => 4]));
        $this->rejects('invoice_mention_confirmed', fn () => $this->review($expense, ['invoice_mention_confirmed' => false]));
        $this->rejects('source_reference', fn () => $this->review($expense, ['source_reference' => '']));
        $this->rejects('revision', fn () => $this->review($expense, ['revision' => 'stale']));
        foreach ([['tax_regime' => 'standard'], ['currency_code' => 'USD'], ['tax_amount' => 21, 'amount' => 1021]] as $override) {
            $this->rejects('operation_kind', fn () => $this->review($this->expense([...$override, 'document_number' => 'D-'.bin2hex(random_bytes(2))])));
        }
        try {
            $this->review($expense, user: User::factory()->create(['role' => 'technician']));
            $this->fail('Expected forbidden.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $this->assertSame(0, SelfAssessedVatReview::count());

        // Zero deduction is explicit: the VAT accrues but nothing is deducted.
        $this->review($expense, ['deductible_vat' => '0']);
        $preview = app(Model303Projection::class)->make(2026, 3)['preview'];
        $this->assertSame(210.0, $this->group($preview, 'accrued', '10')['vat']);
        $this->assertNull($this->group($preview, 'deductions', '36')['vat']);
    }

    public function test_reviews_are_append_only_go_stale_with_the_evidence_and_respect_protected_periods(): void
    {
        $expense = $this->expense();
        $first = $this->review($expense);
        $second = $this->review($expense, ['tax_rate' => '10', 'deductible_vat' => '100.00']);
        $this->assertSame($second->id, app(SelfAssessedVat::class)->current($expense->fresh())->id);
        $this->assertThrows(fn () => $first->update(['reason' => 'x']), \LogicException::class);
        $this->assertThrows(fn () => $first->delete(), \LogicException::class);

        $expense->update(['subtotal' => 1200, 'amount' => 1200]);
        $this->assertNull(app(SelfAssessedVat::class)->current($expense->fresh()));
        $preview = app(Model303Projection::class)->make(2026, 3)['preview'];
        $this->assertNull($this->group($preview, 'accrued', '10')['vat']);
        $this->assertTrue(collect($preview['pendingReceived'])->contains('source_id', $expense->id));

        TaxReturn::create(['tax_type' => 'vat', 'year' => 2026, 'quarter' => 3, 'period_from' => '2026-07-01', 'period_to' => '2026-09-30',
            'status' => 'filed', 'output_vat' => 0, 'input_vat' => 0, 'result' => 0, 'result_option' => 'none', 'snapshot' => [], 'prepared_at' => now()]);
        $this->rejects('accrual_quarter', fn () => $this->review($expense));
        $this->rejects('accrual_quarter', fn () => $this->review($this->expense(['document_number' => 'EU-Q4', 'expense_date' => '2026-10-05']),
            ['accrual_quarter' => 3, 'deduction_quarter' => 4]));
        FiscalYear::where('year', 2026)->update(['status' => 'closed']);
        $this->rejects('accrual_quarter', fn () => $this->review($this->expense(['document_number' => 'EU-Q4b', 'expense_date' => '2026-11-05']),
            ['accrual_quarter' => 4, 'deduction_quarter' => 4]));
        $this->assertSame(2, SelfAssessedVatReview::count());
    }

    public function test_monthly_preview_and_filed_reconciliation_use_the_self_assessed_boxes(): void
    {
        Storage::fake('local');
        config(['filesystems.private' => 'local']);
        $this->review($this->expense());

        $this->assertSame(['unavailable', 'quarterly_reviews_only'], array_values(array_intersect_key(
            app(Model303Projection::class)->month(2026, 8)['preview']['self_assessed'], array_flip(['status', 'reason']))));

        $filing = app(FiledDeclarationRegistry::class)->record(['model' => '303', 'fiscal_year' => 2026, 'period' => '3T',
            'filing_kind' => 'original', 'receipt_number' => '303SELF1', 'csv' => 'SYNTHETICCSV', 'filed_on' => '2026-10-20',
            'boxes' => ['10' => '1000.00', '11' => '210.00', '36' => '1000.00', '37' => '200.00', '27' => '210.00', '45' => '200.00'],
            'reason' => 'Synthetic filing'], UploadedFile::fake()->createWithContent('j.pdf', "%PDF-1.4\n%%EOF\n"), $this->admin);
        $this->assertInstanceOf(FiledTaxDeclaration::class, $filing);
        $boxes = collect(app(FiledDeclarationReconciliation::class)->forPeriod($filing->company_profile_id, 2026, '3T')['boxes'])->keyBy('box');
        $this->assertSame(['matches', 'matches', 'differs', '10.00'], [$boxes['10']['status'], $boxes['11']['status'],
            $boxes['37']['status'], $boxes['37']['difference']]);
        $this->assertSame(['no_data', 'erp_not_calculated', 'erp_not_calculated'], [$boxes['13']['status'], $boxes['27']['status'], $boxes['45']['status']]);
    }
}
