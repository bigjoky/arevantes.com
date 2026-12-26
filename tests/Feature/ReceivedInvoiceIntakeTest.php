<?php

namespace Tests\Feature;

use App\Models\AccountingPeriod;
use App\Models\DocumentSeries;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FiscalYear;
use App\Models\PurchaseDocument;
use App\Models\Supplier;
use App\Models\TaxReturn;
use App\Models\User;
use App\Services\Accounting\ExpenseCorrection;
use App\Services\Finance\ReceivedInvoiceNumbering;
use App\Services\Tax\VatReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\EconomicFixture;
use Tests\TestCase;

/** Unified received-invoice intake: four dates, protections and identity. Synthetic data only. */
class ReceivedInvoiceIntakeTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['role' => 'admin']);
        $this->supplier = EconomicFixture::supplier(['legal_name' => 'Proveedor sintético unificado', 'tax_id' => 'B87654321', 'country' => 'ES', 'is_active' => true]);
    }

    private function invoice(array $overrides = []): array
    {
        return [
            'intake' => 'unified', 'type' => 'invoice', 'expense_category_id' => ExpenseCategory::firstOrFail()->id,
            'supplier_id' => $this->supplier->id, 'document_number' => 'SINT-001',
            'expense_date' => '2026-10-05', 'accounting_date' => '2026-10-05',
            'tax_lines' => [['kind' => 'vat', 'taxable_base' => 100, 'tax_rate' => 21, 'tax_amount' => 21, 'deductible_percent' => 100]],
            'withholding_rate' => 0, 'withholding_amount' => 0, ...$overrides,
        ];
    }

    private function store(array $overrides = [])
    {
        $payload = $this->invoice($overrides);

        return $this->actingAs($this->user)->post(route('expenses.store'), $payload);
    }

    private function openYear(int $year): FiscalYear
    {
        $fiscalYear = FiscalYear::firstOrCreate(['year' => $year], ['starts_on' => "$year-01-01", 'ends_on' => "$year-12-31", 'status' => 'open']);
        foreach (['expense' => 'EXP', 'journal_entry' => 'AST', 'supplier_invoice' => 'FR'] as $type => $prefix) {
            DocumentSeries::firstOrCreate(['document_type' => $type, 'fiscal_year_id' => $fiscalYear->id], ['name' => "Serie sintética $type", 'prefix' => $prefix, 'next_number' => 1, 'fiscal_year' => $year, 'is_active' => true]);
        }

        return $fiscalYear;
    }

    public function test_current_invoice_applies_defaults_and_posts_on_the_accounting_date(): void
    {
        $this->store(['accounting_date' => '2026-10-07', 'document_reference' => 'ALB-77'])->assertSessionHasNoErrors()->assertRedirect();
        $expense = Expense::firstOrFail();
        $this->assertSame('2026-10-05', $expense->expense_date->toDateString());
        $this->assertSame('2026-10-05', $expense->operation_date->toDateString());
        $this->assertSame('2026-10-07', $expense->accounting_date->toDateString());
        $this->assertSame('2026-10-07', $expense->registered_on->toDateString());
        $this->assertSame('ALB-77', $expense->document_reference);
        $this->assertSame('form', $expense->intake_source);
        $this->assertSame('2026-10-07', $expense->accountingEntry->entry_date->toDateString());
        $this->assertNull($expense->fiscalClassification);
    }

    public function test_the_category_must_be_chosen_explicitly(): void
    {
        $this->store(['expense_category_id' => ''])->assertSessionHasErrors('expense_category_id');
        $this->assertSame(0, Expense::count());
    }

    public function test_operation_date_may_differ_from_invoice_date_in_both_directions(): void
    {
        $this->store(['operation_date' => '2026-09-20'])->assertSessionHasNoErrors();
        $this->store(['document_number' => 'SINT-002', 'operation_date' => '2026-10-20'])->assertSessionHasNoErrors();
        $this->assertSame(['2026-09-20', '2026-10-20'], Expense::orderBy('id')->get()->map(fn ($e) => $e->operation_date->toDateString())->all());
    }

    public function test_accounting_date_in_another_month_and_rules_against_invoice_date(): void
    {
        $this->store(['accounting_date' => '2026-10-04'])->assertSessionHasErrors('accounting_date');
        $this->store(['registered_on' => '2026-10-01'])->assertSessionHasErrors('registered_on');
        $this->store(['registered_on' => now()->addDay()->toDateString()])->assertSessionHasErrors('registered_on');
        $this->assertDatabaseCount('expenses', 0);
        $this->store(['accounting_date' => '2026-11-15', 'registered_on' => '2026-11-10'])->assertSessionHasNoErrors();
        $expense = Expense::firstOrFail();
        $this->assertSame('2026-11-15', $expense->accountingEntry->entry_date->toDateString());
        $this->assertSame('2026-11-10', $expense->registered_on->toDateString());
    }

    public function test_old_invoice_posted_in_following_year_requires_explicit_confirmation(): void
    {
        $this->openYear(2025)->update(['status' => 'closed']);
        $old = ['expense_date' => '2025-12-20', 'accounting_date' => '2026-01-10', 'document_number' => 'SINT-2025-9'];
        $this->store($old)->assertSessionHasErrors('confirm_other_year');
        $this->store([...$old, 'confirm_other_year' => true])->assertSessionHasNoErrors();
        $expense = Expense::firstOrFail();
        $this->assertSame('2025-12-20', $expense->expense_date->toDateString());
        $this->assertSame('2026-01-10', $expense->accountingEntry->entry_date->toDateString());
        $this->assertNull($expense->registrationNumber());
        app(ReceivedInvoiceNumbering::class)->numberYear(FiscalYear::where('year', 2026)->sole());
        $this->assertStringContainsString('-2026-', $expense->fresh()->number);
        // A closed fiscal year never receives the posting.
        $this->store(['expense_date' => '2025-11-02', 'accounting_date' => '2025-12-01', 'document_number' => 'SINT-2025-10'])->assertSessionHasErrors('accounting_date');
    }

    public function test_closed_month_and_protected_vat_return_reject_without_side_effects(): void
    {
        AccountingPeriod::updateOrCreate(['year' => 2026, 'month' => 10], ['fiscal_year_id' => FiscalYear::where('year', 2026)->firstOrFail()->id, 'status' => 'closed']);
        $this->store()->assertSessionHasErrors('accounting_period');
        AccountingPeriod::where('year', 2026)->where('month', 10)->update(['status' => 'open']);
        TaxReturn::create(['tax_type' => 'vat', 'year' => 2026, 'quarter' => 4, 'period_from' => '2026-10-01', 'period_to' => '2026-12-31', 'status' => 'prepared', 'output_vat' => 0, 'input_vat' => 0, 'result' => 0, 'snapshot' => [], 'prepared_at' => now()]);
        $this->store()->assertSessionHasErrors('accounting_date');
        $this->assertDatabaseCount('expenses', 0);
        $this->assertDatabaseCount('journal_entries', 0);
    }

    public function test_late_invoice_is_booked_by_registration_not_by_a_filed_issue_quarter(): void
    {
        TaxReturn::create(['tax_type' => 'vat', 'year' => 2026, 'quarter' => 2, 'period_from' => '2026-04-01', 'period_to' => '2026-06-30', 'status' => 'filed', 'output_vat' => 0, 'input_vat' => 0, 'result' => 0, 'snapshot' => [], 'prepared_at' => now()]);
        $this->store(['expense_date' => '2026-06-15', 'accounting_date' => '2026-10-02'])->assertSessionHasNoErrors();
        $report = app(VatReport::class);
        $this->assertCount(0, collect($report->make(2026, 2)['received'])->where('source_type', 'expense'));
        $row = collect($report->make(2026, 4)['received'])->firstWhere('source_type', 'expense');
        $this->assertSame('2026-10-02', $row['date']);
        $this->assertSame('2026-06-15', $row['issue_date']);
    }

    public function test_legacy_expense_form_is_now_blocked_by_a_protected_return(): void
    {
        TaxReturn::create(['tax_type' => 'vat', 'year' => 2026, 'quarter' => 3, 'period_from' => '2026-07-01', 'period_to' => '2026-09-30', 'status' => 'filed', 'output_vat' => 0, 'input_vat' => 0, 'result' => 0, 'snapshot' => [], 'prepared_at' => now()]);
        $payload = $this->invoice(['expense_date' => '2026-08-01']);
        unset($payload['intake'], $payload['accounting_date']);
        $this->actingAs($this->user)->post(route('expenses.store'), $payload)->assertSessionHasErrors('accounting_date');
        $this->assertDatabaseCount('expenses', 0);
        // Legacy callers cannot smuggle intake dates without the unified marker.
        $this->post(route('expenses.store'), [...$payload, 'expense_date' => '2026-10-01', 'registered_on' => '2026-10-02'])->assertSessionHasErrors('registered_on');
    }

    public function test_duplicate_is_global_across_years_and_modules(): void
    {
        $this->store()->assertSessionHasNoErrors();
        $this->store(['expense_date' => '2026-11-05', 'accounting_date' => '2026-11-05'])->assertSessionHasErrors('document_number');
        EconomicFixture::purchase(['type' => 'supplier_invoice', 'supplier_id' => $this->supplier->id, 'number' => 'FR-SINT-1', 'supplier_number' => 'SINT-PUR', 'issue_date' => '2026-10-01', 'status' => 'registered', 'subtotal' => 100, 'tax_amount' => 21, 'amount' => 121]);
        $this->store(['document_number' => 'SINT-PUR'])->assertSessionHasErrors('document_number');
        $this->assertDatabaseCount('expenses', 1);
    }

    public function test_order_linked_invoice_uses_the_same_dates_and_guards(): void
    {
        $this->actingAs($this->user)->post(route('purchases.store'), [
            'type' => 'purchase_order', 'supplier_id' => $this->supplier->id, 'issue_date' => '2026-10-01',
            'lines' => [['product_id' => null, 'description' => 'Servicio sintético', 'quantity' => 1, 'unit_price' => 100, 'discount_percent' => 0, 'tax_percent' => 21]],
        ])->assertSessionHasNoErrors();
        $order = PurchaseDocument::where('type', 'purchase_order')->firstOrFail();
        $this->post(route('purchases.invoice', $order), ['intake' => 'unified', 'supplier_number' => 'PED-SINT-1', 'issue_date' => '2026-10-02', 'accounting_date' => '2026-10-01'])->assertSessionHasErrors('accounting_date');
        $this->post(route('purchases.invoice', $order), ['intake' => 'unified', 'supplier_number' => 'PED-SINT-1', 'issue_date' => '2026-10-02',
            'operation_date' => '2026-09-30', 'accounting_date' => '2026-11-03', 'document_reference' => 'PED-REF'])->assertSessionHasNoErrors();
        $invoice = PurchaseDocument::where('type', 'supplier_invoice')->firstOrFail();
        $this->assertSame('2026-11-03', $invoice->accounting_date->toDateString());
        $this->assertSame('2026-11-03', $invoice->registered_on->toDateString());
        $this->assertSame('2026-09-30', $invoice->operation_date->toDateString());
        $this->assertSame('2026-11-03', $invoice->accountingEntry->entry_date->toDateString());
        $this->assertSame('2026-11-03', collect(app(VatReport::class)->make(2026, 4)['received'])->firstWhere('source_id', $invoice->id)['date']);
    }

    public function test_correction_keeps_the_stored_accounting_date(): void
    {
        $this->store(['accounting_date' => '2026-11-02'])->assertSessionHasNoErrors();
        $expense = Expense::firstOrFail();
        $this->patch(route('expenses.update', $expense), [...$this->invoice(['expense_date' => '2026-11-03']), 'revision' => ExpenseCorrection::revision($expense), 'correction_reason' => 'Fecha sintética'])
            ->assertSessionHasErrors('correction_reason');
        $this->assertSame('2026-11-02', $expense->refresh()->accounting_date->toDateString());
    }
}
