<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FiscalYear;
use App\Models\ImportVatReview;
use App\Models\JournalEntry;
use App\Models\TaxReturn;
use App\Models\User;
use App\Services\Tax\FiledDeclarationReconciliation;
use App\Services\Tax\FiledDeclarationRegistry;
use App\Services\Tax\ImportVat;
use App\Services\Tax\Model303Preview;
use App\Services\Tax\Model303Projection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\EconomicFixture;
use Tests\TestCase;

class ImportVatTest extends TestCase
{
    use RefreshDatabase;

    private const MRN = '26ES00281112345678';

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
            'number' => 'EXP-IMP-'.bin2hex(random_bytes(3)), 'type' => 'invoice', 'document_number' => 'CN-2026-41',
            'issuer_legal_name' => 'Shenzhen Supplier Ltd', 'issuer_tax_id' => 'CN91440300MA5', 'issuer_country' => 'CN',
            'expense_date' => '2026-08-10', 'currency_code' => 'USD', 'tax_regime' => 'import',
            'subtotal' => 1100, 'tax_amount' => 0, 'amount' => 1100, 'status' => 'pending', ...$overrides]);
    }

    private function review(Expense $expense, array $data = [], ?User $user = null): ImportVatReview
    {
        return app(ImportVat::class)->review($expense, $data + ['revision' => app(ImportVat::class)->revision($expense->fresh()),
            'customs_reference' => '26ES 0028 1112 3456 78', 'customs_date' => '2026-08-20', 'investment' => false,
            'taxable_base' => '1050.40', 'import_vat' => '220.58', 'deductible_vat' => '220.58',
            'deduction_year' => 2026, 'deduction_quarter' => 3, 'customs_document_confirmed' => true,
            'source_reference' => 'DUA 26ES00281112345678', 'reason' => 'Import VAT checked against the DUA'], $user ?? $this->admin);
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

    private function group(array $preview, string $box): array
    {
        return collect($preview['imports']['deductions'])->firstWhere('base_box', $box);
    }

    public function test_import_vat_is_taken_from_the_customs_declaration_and_deducted_in_32_33_without_touching_books(): void
    {
        $expense = $this->expense();
        $entries = JournalEntry::count();
        $review = $this->review($expense);
        // The DUA amounts are kept as stated there, whatever the currency of the supplier invoice.
        $this->assertSame([self::MRN, '2026-08-20', '1050.40', '220.58', '220.58', '303-2026-2T-4T-v6'], [$review->customs_reference,
            $review->customs_date->toDateString(), $review->taxable_base, $review->import_vat, $review->deductible_vat, $review->design_version]);

        $preview = app(Model303Projection::class)->make(2026, 3)['preview'];
        $this->assertSame([1050.4, 220.58], [$this->group($preview, '32')['base'], $this->group($preview, '32')['vat']]);
        $this->assertSame([null, null], [$this->group($preview, '34')['base'], $this->group($preview, '34')['vat']]);
        $this->assertFalse(collect($preview['pendingReceived'])->contains('source_id', $expense->id));
        $boxes = Model303Preview::boxes($preview);
        $this->assertSame([1050.4, 220.58, null], [$boxes['32'], $boxes['33'], $boxes['35']]);
        $this->assertArrayNotHasKey('77', $boxes);
        $this->assertFalse($preview['ready']);
        $this->assertSame($entries, JournalEntry::count());

        // An investment import deducted in a later quarter, with a partial deduction, goes to 34-35 of that quarter only.
        $machine = $this->expense(['document_number' => 'CN-2026-42']);
        $this->review($machine, ['customs_reference' => '26ES00281112345679', 'investment' => true, 'taxable_base' => '5000',
            'import_vat' => '1050', 'deductible_vat' => '525.5', 'deduction_quarter' => 4]);
        $third = app(Model303Projection::class)->make(2026, 3)['preview'];
        $this->assertNull($this->group($third, '34')['vat']);
        $this->assertFalse(collect($third['pendingReceived'])->contains('source_id', $machine->id));
        $fourth = app(Model303Projection::class)->make(2026, 4)['preview'];
        $this->assertSame([5000.0, 525.5], [$this->group($fourth, '34')['base'], $this->group($fourth, '34')['vat']]);
        $this->assertNull($this->group($fourth, '32')['vat']);

        // Without a review the import expense stays pending and no box is calculated.
        $other = $this->expense(['document_number' => 'CN-2026-43']);
        $this->assertTrue(collect(app(Model303Projection::class)->make(2026, 3)['preview']['pendingReceived'])->contains('source_id', $other->id));
    }

    public function test_every_decision_is_explicit_and_checked_against_the_customs_declaration(): void
    {
        $expense = $this->expense();
        $this->rejects('customs_reference', fn () => $this->review($expense, ['customs_reference' => '26FR00281112345678']));
        $this->rejects('customs_reference', fn () => $this->review($expense, ['customs_reference' => '26ES0028111234567']));
        $this->rejects('customs_date', fn () => $this->review($expense, ['customs_date' => '2025-12-20']));
        $this->rejects('customs_date', fn () => $this->review($expense, ['customs_date' => '2026-12-04']));
        $this->rejects('customs_date', fn () => $this->review($expense, ['customs_date' => '2026-02-30']));
        $this->rejects('import_vat', fn () => $this->review($expense, ['import_vat' => '0']));
        $this->rejects('taxable_base', fn () => $this->review($expense, ['taxable_base' => '10.001']));
        $this->rejects('deductible_vat', fn () => $this->review($expense, ['deductible_vat' => '220.59']));
        $this->rejects('deduction_quarter', fn () => $this->review($expense, ['deduction_quarter' => 2]));
        $this->rejects('deduction_quarter', fn () => $this->review($expense, ['deduction_year' => 2028, 'deduction_quarter' => 1]));
        $this->rejects('customs_document_confirmed', fn () => $this->review($expense, ['customs_document_confirmed' => false]));
        $this->rejects('source_reference', fn () => $this->review($expense, ['source_reference' => '']));
        $this->rejects('reason', fn () => $this->review($expense, ['reason' => null]));
        $this->rejects('revision', fn () => $this->review($expense, ['revision' => 'stale']));
        foreach ([['tax_regime' => 'standard'], ['tax_regime' => 'intra_community'], ['tax_amount' => 21, 'amount' => 1121]] as $override) {
            $this->rejects('customs_reference', fn () => $this->review($this->expense([...$override, 'document_number' => 'D-'.bin2hex(random_bytes(2))])));
        }
        try {
            $this->review($expense, user: User::factory()->create(['role' => 'technician']));
            $this->fail('Expected forbidden.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $this->assertSame(0, ImportVatReview::count());

        // One DUA is deducted once: another expense cannot carry the same MRN while the first review is current.
        $this->review($expense);
        $agent = $this->expense(['document_number' => 'AGENT-7', 'issuer_legal_name' => 'Agente de Aduanas SL', 'issuer_country' => 'ES', 'currency_code' => 'EUR']);
        $this->rejects('customs_reference', fn () => $this->review($agent));
        // Once the first expense's evidence changes, its review is no longer current and the DUA can move.
        $expense->update(['subtotal' => 1200, 'amount' => 1200]);
        $this->assertSame($agent->id, $this->review($agent)->expense_id);

        // Zero deduction is explicit: nothing is deducted and the expense leaves the pending list.
        $zero = $this->expense(['document_number' => 'CN-2026-44']);
        $this->review($zero, ['customs_reference' => '26ES00281112345670', 'deductible_vat' => '0']);
        $preview = app(Model303Projection::class)->make(2026, 3)['preview'];
        $this->assertSame([1050.4, 220.58], [$this->group($preview, '32')['base'], $this->group($preview, '32')['vat']]);
        $this->assertFalse(collect($preview['pendingReceived'])->contains('source_id', $zero->id));
    }

    public function test_reviews_are_append_only_go_stale_with_the_evidence_and_respect_protected_periods(): void
    {
        $expense = $this->expense();
        $first = $this->review($expense);
        $second = $this->review($expense, ['deductible_vat' => '100.00']);
        $this->assertSame($second->id, app(ImportVat::class)->current($expense->fresh())->id);
        $this->assertThrows(fn () => $first->update(['reason' => 'x']), \LogicException::class);
        $this->assertThrows(fn () => $first->delete(), \LogicException::class);

        $expense->update(['tax_regime' => 'standard']);
        $this->assertNull(app(ImportVat::class)->current($expense->fresh()));
        $preview = app(Model303Projection::class)->make(2026, 3)['preview'];
        $this->assertNull($this->group($preview, '32')['vat']);
        $this->assertTrue(collect($preview['pendingReceived'])->contains('source_id', $expense->id));

        TaxReturn::create(['tax_type' => 'vat', 'year' => 2026, 'quarter' => 3, 'period_from' => '2026-07-01', 'period_to' => '2026-09-30',
            'status' => 'filed', 'output_vat' => 0, 'input_vat' => 0, 'result' => 0, 'result_option' => 'none', 'snapshot' => [], 'prepared_at' => now()]);
        // The filed third quarter protects both the expense date and that deduction period.
        $this->rejects('deduction_quarter', fn () => $this->review($this->expense(['document_number' => 'CN-Q3'])));
        $this->rejects('deduction_quarter', fn () => $this->review($this->expense(['document_number' => 'CN-Q4', 'expense_date' => '2026-10-05']),
            ['customs_reference' => '26ES00281112345671']));
        $this->assertSame(4, $this->review($this->expense(['document_number' => 'CN-Q4c', 'expense_date' => '2026-10-05']),
            ['customs_reference' => '26ES00281112345672', 'customs_date' => '2026-10-02', 'deduction_quarter' => 4])->deduction_quarter);
        FiscalYear::where('year', 2026)->update(['status' => 'closed']);
        $this->rejects('deduction_quarter', fn () => $this->review($this->expense(['document_number' => 'CN-Q4b', 'expense_date' => '2026-11-05']),
            ['customs_reference' => '26ES00281112345673', 'customs_date' => '2026-11-02', 'deduction_quarter' => 4]));
        $this->assertSame(3, ImportVatReview::count());
    }

    public function test_monthly_preview_is_unavailable_and_filed_reconciliation_compares_the_import_boxes(): void
    {
        Storage::fake('local');
        config(['filesystems.private' => 'local']);
        $this->review($this->expense());

        $this->assertSame(['unavailable', 'quarterly_reviews_only', null], array_values(
            app(Model303Projection::class)->month(2026, 8)['preview']['imports']));

        $filing = app(FiledDeclarationRegistry::class)->record(['model' => '303', 'fiscal_year' => 2026, 'period' => '3T',
            'filing_kind' => 'original', 'receipt_number' => '303IMP1', 'csv' => 'SYNTHETICCSV', 'filed_on' => '2026-10-20',
            'boxes' => ['32' => '1050.40', '33' => '220.00', '34' => '0', '45' => '220.00'],
            'reason' => 'Synthetic filing'], UploadedFile::fake()->createWithContent('j.pdf', "%PDF-1.4\n%%EOF\n"), $this->admin);
        $boxes = collect(app(FiledDeclarationReconciliation::class)->forPeriod($filing->company_profile_id, 2026, '3T')['boxes'])->keyBy('box');
        $this->assertSame(['matches', 'differs', '0.58'], [$boxes['32']['status'], $boxes['33']['status'], $boxes['33']['difference']]);
        $this->assertSame(['erp_no_candidates', 'no_data', 'erp_not_calculated'], [$boxes['34']['status'], $boxes['35']['status'], $boxes['45']['status']]);
    }
}
