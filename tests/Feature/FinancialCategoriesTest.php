<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\BankAccount;
use App\Models\BankFinancialProduct;
use App\Models\BankTransaction;
use App\Models\BankTransactionPosting;
use App\Models\BankTransfer;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FinancialCategory;
use App\Models\LedgerAccount;
use App\Models\SalesDocument;
use App\Models\SupplierPayment;
use App\Models\TaxReturn;
use App\Models\TaxReturnPayment;
use App\Models\User;
use App\Services\Finance\CashFlowActuals;
use App\Services\Finance\FinancialTaxonomyComparison;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FinancialCategoriesTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'migrations/2026_12_21_190000_refine_financial_categories.php';

    private function categoryOf(string $account): ?string
    {
        return LedgerAccount::where('code', $account)->firstOrFail()->financialCategory?->code;
    }

    private function bank(): BankAccount
    {
        return BankAccount::firstOrCreate(['name' => 'Principal'], ['currency' => 'EUR', 'opening_balance' => 0, 'is_active' => true]);
    }

    private function movement(string $amount, array $data = []): BankTransaction
    {
        return $this->bank()->transactions()->create([...['amount' => $amount, 'currency' => 'EUR', 'booked_on' => now()->startOfYear()->toDateString(), 'import_hash' => Str::random(64), 'description' => 'Movimiento', 'status' => 'pending'], ...$data]);
    }

    private function account(string $code): LedgerAccount
    {
        return LedgerAccount::firstOrCreate(['code' => $code], ['name' => 'Cuenta '.$code, 'type' => str_starts_with($code, '6') ? 'expense' : 'liability', 'level' => 8, 'is_postable' => true, 'is_active' => true, 'source' => 'custom']);
    }

    private function posted(string $amount, string $code, array $data = []): BankTransactionPosting
    {
        $account = $this->account($code);

        return BankTransactionPosting::create([
            'bank_transaction_id' => $this->movement($amount, ['status' => 'accounted'])->id, 'counterpart_account_id' => $account->id,
            'allocation_data' => [['account_id' => $account->id, 'code' => $code, 'name' => $account->name, 'amount' => abs((float) $amount)]], ...$data,
        ]);
    }

    private function totals(): array
    {
        $cash = app(CashFlowActuals::class);

        return $cash->totals($cash->forYear(now()->year), FinancialCategory::all())->sortKeys()->all();
    }

    public function test_the_eighteen_categories_split_the_accounts_and_the_expense_types(): void
    {
        $this->assertSame(['cash_in' => 3, 'cash_out' => 5, 'costs' => 8, 'revenue' => 2], FinancialCategory::all()->countBy('reporting_group')->sortKeys()->all());
        foreach (['600' => 'material_costs', '60000000' => 'material_costs', '607' => 'subcontract_costs', '60700000' => 'subcontract_costs', '624' => 'vehicle_costs', '62800001' => 'vehicle_costs', '62900001' => 'vehicle_costs',
            '621' => 'premises_costs', '62800000' => 'premises_costs', '62900000' => 'operating_costs', '640' => 'payroll_costs', '662' => 'financial_costs', '631' => 'tax_costs', '681' => 'tax_costs', '700' => 'sales_revenue'] as $account => $category) {
            $this->assertSame($category, $this->categoryOf((string) $account), (string) $account);
        }
        foreach (['fuel' => '62800001', 'travel' => '62900001', 'utilities' => '62800000', 'services' => '62300000', 'materials' => '60200000', 'other' => '62900000', 'tools' => '62900000'] as $type => $account) {
            $this->assertSame($account, ExpenseCategory::where('code', $type)->value('expense_account_code'), $type);
            $this->assertTrue(LedgerAccount::where('code', $account)->value('is_postable'), $account);
        }
    }

    public function test_the_migration_can_be_undone_and_respects_changes_made_by_hand(): void
    {
        (require database_path('migrations/2026_12_23_200000_number_vehicle_accounts_from_the_end.php'))->down();
        $migration = require database_path(self::MIGRATION);
        $migration->down();
        $this->assertSame(12, FinancialCategory::count());
        $this->assertSame('operating_costs', $this->categoryOf('62800000'));
        $this->assertSame('62900000', ExpenseCategory::where('code', 'fuel')->value('expense_account_code'));

        LedgerAccount::where('code', '62800000')->update(['financial_category_id' => FinancialCategory::where('code', 'payroll_costs')->value('id')]);
        ExpenseCategory::where('code', 'utilities')->update(['expense_account_code' => '62600000']);
        DB::table('financial_categories')->where('code', 'operating_costs')->update(['name' => 'Gastos generales']);
        $migration->up();

        $this->assertSame(18, FinancialCategory::count());
        $this->assertSame('payroll_costs', $this->categoryOf('62800000'));
        $this->assertSame('62600000', ExpenseCategory::where('code', 'utilities')->value('expense_account_code'));
        $this->assertSame('Gastos generales', FinancialCategory::where('code', 'operating_costs')->value('name'));
    }

    public function test_cash_comes_from_payments_and_posted_bank_movements_without_counting_twice(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $day = now()->startOfYear()->toDateString();
        $invoice = SalesDocument::create(['number' => 'F-1', 'type' => 'invoice', 'status' => 'issued', 'issue_date' => $day, 'amount' => '500.00', 'subtotal' => '500.00', 'tax_amount' => '0.00', 'paid_amount' => '0.00', 'customer_snapshot' => ['company_name' => 'Cliente'], 'locked_at' => now()]);
        $collection = $invoice->payments()->create(['paid_at' => $day, 'amount' => '300.00', 'method' => 'bank_transfer', 'created_by' => $user->id]);
        // The bank movement matched to that collection adds nothing.
        $matched = $this->movement('300.00', ['status' => 'reconciled']);
        $matched->reconciliation()->create(['sales_document_payment_id' => $collection->id, 'reconciled_by' => $user->id, 'reconciled_at' => now()]);

        $cardAccount = $this->account('52010001');
        BankFinancialProduct::create(['bank_account_id' => $this->bank()->id, 'name' => 'Visa', 'type' => 'credit_card', 'credit_limit' => 1000, 'currency' => 'EUR', 'ledger_account_id' => $cardAccount->id, 'is_active' => true]);
        foreach ([[80, 'bank_account', $this->account('57200001')], [40, 'card', $cardAccount], [25, 'employee', $this->account('46500001')]] as [$amount, $source, $account]) {
            $expense = Expense::create(['number' => 'EXP-'.$source, 'expense_category_id' => ExpenseCategory::firstOrFail()->id, 'type' => 'receipt', 'merchant_name' => 'Proveedor', 'expense_date' => $day, 'subtotal' => $amount, 'tax_amount' => 0, 'amount' => $amount, 'paid_amount' => $amount, 'status' => 'paid']);
            SupplierPayment::create(['expense_id' => $expense->id, 'paid_at' => $day, 'amount' => $amount, 'method' => 'other', 'funding_source_type' => $source, 'ledger_account_id' => $account->id, 'created_by' => $user->id]);
        }
        $return = TaxReturn::create(['tax_type' => 'vat', 'year' => now()->year, 'quarter' => 1, 'period_from' => $day, 'period_to' => $day, 'status' => 'filed', 'output_vat' => 60, 'input_vat' => 0, 'result' => 60, 'snapshot' => [], 'prepared_at' => now()]);
        TaxReturnPayment::create(['tax_return_id' => $return->id, 'created_by' => $user->id, 'paid_on' => $day, 'amount' => 60, 'method' => 'bank_transfer']);

        $this->posted('-1000.00', '64000000');
        $this->posted('-200.00', '47600000');
        $this->posted('-40.00', '52010001');
        $this->posted('10.00', '52010001');
        $this->posted('5000.00', '17000001');
        $this->posted('7.00', '76900000');
        $this->posted('-3.00', '62600000');
        $this->posted('-999.00', '64000000', ['reversed_at' => now()]);
        $this->movement('-777.00');
        BankTransfer::create(['outgoing_transaction_id' => $this->movement('-50.00')->id, 'incoming_transaction_id' => $this->movement('50.00')->id, 'created_by' => $user->id]);

        $this->assertEquals([
            'customer_collections' => 300.0, 'debt_service' => 30.0, 'financing_inflows' => 5000.0, 'other_cash_in' => 7.0,
            'other_cash_out' => 3.0, 'payroll_payments' => 1200.0, 'supplier_payments' => 80.0, 'tax_payments' => 60.0,
        ], $this->totals());

        // Every figure of the page comes from the same rows.
        $payroll = FinancialCategory::where('code', 'payroll_payments')->firstOrFail();
        $comparison = app(FinancialTaxonomyComparison::class)->build(now()->year, $payroll->id);
        $this->assertCount(2, $comparison['evidence']);
        $this->assertEquals(1200, collect($comparison['evidence'])->sum('amount'));
        $this->actingAs($user)->get('/finance?area=budget&year='.now()->year)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('budgetSummary.actualCashNet', 3934)
            ->missing('categoryAccounts'));
    }

    public function test_an_account_moves_with_its_subaccounts_from_the_screen_and_is_audited(): void
    {
        $target = FinancialCategory::where('code', 'premises_costs')->firstOrFail();
        $account = LedgerAccount::where('code', '629')->firstOrFail();
        $this->actingAs(User::factory()->create(['role' => 'technician']))->patch('/finance/categories/accounts/'.$account->id, ['financial_category_id' => $target->id])->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->patch('/finance/categories/accounts/'.$account->id, ['financial_category_id' => FinancialCategory::where('code', 'sales_revenue')->value('id')])->assertSessionHasErrors('financial_category_id');
        $this->patch('/finance/categories/accounts/'.LedgerAccount::where('type', 'asset')->value('id'), ['financial_category_id' => $target->id])->assertSessionHasErrors('financial_category_id');
        $this->assertSame('operating_costs', $this->categoryOf('629'));

        $this->patch('/finance/categories/accounts/'.$account->id, ['financial_category_id' => $target->id])->assertSessionHasNoErrors();
        $this->assertSame('premises_costs', $this->categoryOf('629'));
        $this->assertSame('premises_costs', $this->categoryOf('62900000'));
        // It already had its own category, so it keeps it.
        $this->assertSame('vehicle_costs', $this->categoryOf('62900001'));
        $this->assertSame(1, AuditLog::where('event', 'ledger_account_category_changed')->where('auditable_id', $account->id)->count());
        // A new subaccount takes the category of its parent.
        $this->assertSame('premises_costs', $this->account('62900077')->financialCategory?->code);
    }
}
