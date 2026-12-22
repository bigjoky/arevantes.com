<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FiscalYear;
use App\Models\IssuedFiscalReview;
use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use App\Models\PurchaseDocument;
use App\Models\SalesDocument;
use App\Models\User;
use App\Services\Accounting\AccountingSynchronizer;
use App\Services\Tax\ImportVat;
use App\Services\Tax\SelfAssessedVat;
use App\Services\Tax\VatReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\EconomicFixture;
use Tests\TestCase;

/** FISCAL-SIMPLE-08 and -09: ordinary invoices reviewed together, self-assessed and import VAT with their screen and entry. */
class QuarterReviewTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-22');
        FiscalYear::updateOrCreate(['year' => 2026], ['starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'status' => 'open']);
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($this->admin);
    }

    private function expense(array $data = [], ?float $deductible = 21): Expense
    {
        $expense = EconomicFixture::expense(['expense_category_id' => ExpenseCategory::firstOrFail()->id, 'created_by' => $this->admin->id, 'number' => 'EXP-'.uniqid(),
            'type' => 'invoice', 'document_number' => 'D-'.uniqid(), 'issuer_legal_name' => 'Proveedor, S.L.', 'issuer_country' => 'ES', 'expense_date' => '2026-11-10',
            'currency_code' => 'EUR', 'tax_regime' => 'standard', 'subtotal' => 100, 'tax_amount' => 21, 'withholding_rate' => 0, 'withholding_amount' => 0, 'amount' => 121, 'status' => 'pending', ...$data]);
        if ((float) $expense->tax_amount > 0) {
            $expense->taxLines()->create(['position' => 1, 'kind' => 'vat', 'taxable_base' => 100, 'tax_rate' => 21, 'tax_amount' => 21,
                'deductible_percent' => round($deductible / 21 * 100, 2), 'deductible_amount' => $deductible]);
        }
        app(AccountingSynchronizer::class)->syncExpense($expense->fresh(), $this->admin->id);

        return $expense->fresh();
    }

    private function purchase(array $data = []): PurchaseDocument
    {
        $supplier = EconomicFixture::supplier(['legal_name' => 'Almacén, S.A.']);
        $document = PurchaseDocument::create(['type' => 'supplier_invoice', 'supplier_id' => $supplier->id, 'number' => 'P-'.uniqid(), 'supplier_number' => 'S-1', 'status' => 'registered',
            'issue_date' => '2026-11-12', 'locked_at' => now(), 'supplier_snapshot' => ['legal_name' => 'Almacén, S.A.', 'tax_id' => 'A12345674', 'country' => 'ES'],
            'subtotal' => 110, 'tax_amount' => 23.1, 'shipping_cost' => 10, 'amount' => 133.1, 'paid_amount' => 0, ...$data]);
        $document->lines()->create(['position' => 1, 'description' => 'Panel', 'quantity' => 1, 'unit_price' => 100, 'discount_percent' => 0, 'tax_percent' => 21, 'subtotal' => 100, 'tax_amount' => 21, 'total' => 121]);

        return $document;
    }

    private function sale(array $data = []): SalesDocument
    {
        $document = SalesDocument::create(['type' => 'invoice', 'number' => 'F-'.uniqid(), 'status' => 'issued', 'issue_date' => '2026-11-15', 'issued_at' => now(), 'locked_at' => now(),
            'subtotal' => 100, 'discount_amount' => 0, 'tax_amount' => 21, 'amount' => 121, 'paid_amount' => 0,
            'customer_snapshot' => ['company_name' => 'Cliente, S.L.', 'tax_id' => 'B12345674', 'country' => 'ES'], ...$data]);
        $document->lines()->create(['position' => 1, 'description' => 'Servicio', 'quantity' => 1, 'unit_price' => 100, 'discount_percent' => 0, 'tax_percent' => 21, 'subtotal' => 100, 'discount_amount' => 0, 'tax_amount' => 21, 'total' => 121]);

        return $document;
    }

    private function rows(): array
    {
        return collect($this->get('/tax/models/303?year=2026&quarter=4')->assertOk()->inertiaProps('review'))->keyBy('key')->all();
    }

    private function bulk(array $rows, array $extra = [])
    {
        return $this->post('/tax/reviews', ['year' => 2026, 'quarter' => 4, 'confirmed' => true,
            'documents' => array_map(fn ($row) => ['key' => $row['key'], 'revision' => $row['revision'] ?? str_repeat('0', 64)], array_values($rows)), ...$extra]);
    }

    public function test_ordinary_invoices_are_reviewed_together_and_the_rest_stay_apart(): void
    {
        $expense = $this->expense();
        $insurance = $this->expense(['tax_amount' => 0, 'amount' => 100]);
        $purchase = $this->purchase();
        $sale = $this->sale();
        $ticket = $this->expense(['type' => 'simplified_invoice']);
        $abroad = $this->sale(['customer_snapshot' => ['company_name' => 'Client', 'tax_id' => 'X1', 'country' => 'FR']]);
        $dollars = $this->expense(['currency_code' => 'USD']);
        $rows = $this->rows();
        $groups = array_map(fn ($row) => [$row['group'], $row['class']], $rows);
        $this->assertSame(['ordinary', 'domestic_current'], $groups["expense:{$expense->id}"]);
        $this->assertSame(['ordinary', 'not_deducted'], $groups["expense:{$insurance->id}"]);
        $this->assertSame(['ordinary', 'domestic_current'], $groups["purchase_document:{$purchase->id}"]);
        $this->assertSame(['ordinary', 'domestic_standard'], $groups["sales_document:{$sale->id}"]);
        foreach (["expense:{$ticket->id}", "sales_document:{$abroad->id}", "expense:{$dollars->id}"] as $key) {
            $this->assertSame(['doubtful', null], $groups[$key], $key);
        }
        $entries = JournalEntry::count();
        $ordinary = array_filter($rows, fn ($row) => $row['group'] === 'ordinary');

        // Nothing is saved when one of them is not ordinary, was not confirmed or has changed.
        $this->bulk([...$ordinary, $rows["expense:{$ticket->id}"]])->assertSessionHasErrors('documents');
        $this->bulk($ordinary, ['confirmed' => false])->assertSessionHasErrors('confirmed');
        $changed = $ordinary;
        $changed["expense:{$expense->id}"]['revision'] = str_repeat('0', 64);
        $this->bulk($changed)->assertSessionHasErrors('documents');
        $this->assertSame(0, IssuedFiscalReview::count() + AuditLog::whereIn('event', ['expense_fiscal_classified', 'purchase_fiscal_classified'])->count());

        $this->bulk($ordinary)->assertSessionHasNoErrors();
        $this->assertSame([1, 2, 1, $entries], [IssuedFiscalReview::count(), AuditLog::where('event', 'expense_fiscal_classified')->count(),
            AuditLog::where('event', 'purchase_fiscal_classified')->count(), JournalEntry::count()]);
        $this->assertSame(['100.00', '21.00', '121.00'], [$expense->fresh()->subtotal, $expense->fresh()->tax_amount, $expense->fresh()->amount]);
        $this->assertSame([], array_values(array_filter($this->rows(), fn ($row) => $row['group'] === 'ordinary')));
        $current = collect($this->get('/tax/models/303?year=2026&quarter=4')->inertiaProps('preview.deductions'))->firstWhere('base_box', '28');
        // 100 of the expense, 100 of the purchase and its 10 of shipping.
        $this->assertEqualsWithDelta(210, $current['base'], 0.001);
        $this->assertEqualsWithDelta(44.1, $current['vat'], 0.001);

        // A reviewed expense without VAT to deduct comes back if it stops being so.
        $insurance->update(['tax_amount' => 21, 'amount' => 121]);
        $this->assertArrayHasKey("expense:{$insurance->id}", $this->rows());
    }

    public function test_only_an_administrator_reviews(): void
    {
        $this->expense();
        $rows = $this->rows();
        $this->actingAs(User::factory()->create(['role' => 'finance']));
        $this->bulk($rows)->assertForbidden();
        $this->get('/tax/expenses/'.Expense::value('id').'/special-vat')->assertForbidden();
    }

    public function test_self_assessed_vat_posts_its_entry_and_a_new_review_replaces_it(): void
    {
        $expense = $this->expense(['issuer_country' => 'DE', 'issuer_tax_id' => 'DE123456789', 'tax_regime' => 'intra_community', 'subtotal' => 1000, 'tax_amount' => 0, 'amount' => 1000]);
        $this->assertSame('special', $this->rows()["expense:{$expense->id}"]['group']);
        $this->get("/tax/expenses/{$expense->id}/special-vat")->assertOk()->assertInertia(fn (Assert $p) => $p->component('tax/special-vat')->where('kind', 'self_assessed')->where('issues', [])->where('current', null));
        $review = fn (array $data = []) => $this->post("/tax/expenses/{$expense->id}/special-vat", ['revision' => app(SelfAssessedVat::class)->revision($expense->fresh()),
            'operation_kind' => 'intra_eu_goods', 'investment' => false, 'supplier_vat_number' => 'DE123456789', 'invoice_mention_confirmed' => true, 'tax_rate' => '21', 'deductible_vat' => '210.00',
            'accrual_year' => 2026, 'accrual_quarter' => 4, 'deduction_year' => 2026, 'deduction_quarter' => 4, 'source_reference' => 'Factura', 'reason' => 'Revisada', ...$data]);
        $review()->assertSessionHasNoErrors()->assertSessionHas('toast.type', 'success');
        $books = app(VatReport::class)->make(2026, 4);
        $this->assertSame([210.0, 210.0, true], [$books['accountingCheck']['outputVat'], $books['accountingCheck']['inputVat'], $books['accountingCheck']['matches']]);
        $this->assertEqualsWithDelta(0, $books['summary']['result'], 0.001);

        $review(['deductible_vat' => '105.00'])->assertSessionHasNoErrors();
        $books = app(VatReport::class)->make(2026, 4);
        $this->assertSame([210.0, 105.0, true], [$books['accountingCheck']['outputVat'], $books['accountingCheck']['inputVat'], $books['accountingCheck']['matches']]);
        $this->assertEqualsWithDelta(105, $books['summary']['result'], 0.001);
        $this->assertSame([2, 1], [JournalEntry::where('event', 'special_vat')->count(), JournalEntry::where('entry_kind', 'reversal')->count()]);
        $this->assertArrayNotHasKey("expense:{$expense->id}", $this->rows());
    }

    public function test_import_vat_posts_against_the_account_that_paid_customs(): void
    {
        $expense = $this->expense(['issuer_country' => 'CN', 'issuer_tax_id' => 'CN1', 'tax_regime' => 'import', 'subtotal' => 1000, 'tax_amount' => 0, 'amount' => 1000]);
        $agent = LedgerAccount::create(['code' => '41000099', 'name' => 'Transitario', 'type' => 'liability', 'parent_code' => '410', 'is_active' => true, 'is_postable' => true]);
        $other = LedgerAccount::where('code', 'like', '6%')->where('is_postable', true)->firstOrFail();
        $review = fn (array $data = []) => $this->post("/tax/expenses/{$expense->id}/special-vat", ['revision' => app(ImportVat::class)->revision($expense->fresh()),
            'customs_reference' => '26ES00281112345678', 'customs_date' => '2026-11-20', 'taxable_base' => '1050.40', 'import_vat' => '220.58', 'deductible_vat' => '220.58', 'investment' => false,
            'deduction_year' => 2026, 'deduction_quarter' => 4, 'customs_document_confirmed' => true, 'source_reference' => 'DUA', 'reason' => 'Revisado',
            'counterpart_id' => $agent->id, 'entry_date' => '2026-11-20', ...$data]);
        $review(['counterpart_id' => $other->id])->assertNotFound();
        $review(['entry_date' => '2026-09-20'])->assertSessionHasErrors('entry_date');
        $this->assertSame(0, JournalEntry::where('event', 'special_vat')->count());
        $review()->assertSessionHasNoErrors();
        $books = app(VatReport::class)->make(2026, 4);
        $this->assertSame([220.58, 220.58, true], [$books['summary']['deductibleVat'], $books['accountingCheck']['inputVat'], $books['accountingCheck']['matches']]);
        $this->assertTrue(JournalEntry::where('event', 'special_vat')->sole()->lines()->where('ledger_account_id', $agent->id)->where('credit', 220.58)->exists());
        $this->get("/tax/expenses/{$expense->id}/special-vat")->assertInertia(fn (Assert $p) => $p->where('kind', 'import')->whereNot('current.entry', null));
    }
}
