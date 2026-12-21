<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\BankReconciliation;
use App\Models\BankTransaction;
use App\Models\BankTransfer;
use App\Models\ExpenseCategory;
use App\Models\FinancialCategory;
use App\Models\FinancialForecastItem;
use App\Models\LedgerAccount;
use App\Models\PurchaseDocument;
use App\Models\SalesDocument;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Finance\TreasuryForecast;
use App\Support\WorkspaceNavigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\EconomicFixture;
use Tests\TestCase;

class FinanceRedesignTest extends TestCase
{
    use RefreshDatabase;

    private function account(array $data = []): BankAccount
    {
        return BankAccount::create([...['name' => 'Cuenta real', 'currency' => 'EUR', 'opening_balance' => '1000.00', 'is_active' => true, 'iban' => 'ES1234567890123456789012'], ...$data]);
    }

    private function transaction(BankAccount $account, string $amount, array $data = []): BankTransaction
    {
        return $account->transactions()->create([...['amount' => $amount, 'currency' => $account->currency, 'booked_on' => today()->toDateString(), 'import_hash' => Str::random(64), 'description' => 'Movimiento real', 'status' => 'pending'], ...$data]);
    }

    private function invoice(array $data = []): SalesDocument
    {
        return SalesDocument::create([...['number' => 'INV-'.Str::random(8), 'type' => 'invoice', 'status' => 'issued', 'issue_date' => today()->toDateString(), 'due_date' => today()->addDays(5)->toDateString(), 'amount' => '121.00', 'subtotal' => '100.00', 'tax_amount' => '21.00', 'paid_amount' => '0.00', 'customer_snapshot' => ['company_name' => 'Cliente real'], 'locked_at' => now()], ...$data]);
    }

    public function test_dashboard_separates_recorded_balance_available_and_invoice_credit_balances(): void
    {
        $account = $this->account();
        $this->transaction($account, '200.01');
        $this->transaction($account, '-100.01');
        $this->transaction($account, '999.00', ['booked_on' => today()->addDay()->toDateString()]);
        $this->account(['name' => 'Dólares', 'iban' => null, 'currency' => 'USD', 'opening_balance' => '9999.00']);
        $invoice = $this->invoice(['paid_amount' => '20.00']);
        $this->invoice(['type' => 'credit_note', 'source_document_id' => $invoice->id, 'amount' => '-11.00']);
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get('/finance')->assertOk()->assertInertia(fn (Assert $p) => $p->component('finance/workspace')->where('metrics.registered', '1100.00')->where('metrics.available', null)->where('metrics.receivable', '90.00')->where('metrics.flow', '100.00')->where('accounts.0.iban_masked', '•••• 9012')->where('capabilities.multiCompany', false));
    }

    public function test_matched_payment_is_not_counted_twice_in_treasury(): void
    {
        $account = $this->account();
        $invoice = $this->invoice();
        $payment = $invoice->payments()->create(['paid_at' => today(), 'amount' => '121.00', 'method' => 'bank_transfer']);
        $tx = $this->transaction($account, '121.00', ['status' => 'reconciled']);
        BankReconciliation::create(['bank_transaction_id' => $tx->id, 'sales_document_payment_id' => $payment->id, 'method' => 'manual', 'reconciled_at' => now()]);
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get('/finance?area=treasury')->assertOk()->assertInertia(fn (Assert $p) => $p->where('movements.total', 1)->where('totals.in', '121.00'));
        $this->get('/finance?area=treasury&source=unmatched')->assertInertia(fn (Assert $p) => $p->where('movements.total', 0));
    }

    public function test_own_transfer_does_not_inflate_external_cash_flow(): void
    {
        $a = $this->account();
        $b = $this->account(['name' => 'Otra cuenta', 'iban' => null]);
        $out = $this->transaction($a, '-50');
        $in = $this->transaction($b, '50');
        BankTransfer::create(['outgoing_transaction_id' => $out->id, 'incoming_transaction_id' => $in->id, 'amount' => '50.00', 'transferred_on' => today(), 'matched_at' => now()]);
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get('/finance')->assertInertia(fn (Assert $p) => $p->where('totals.in', '0.00')->where('totals.out', '0.00')->where('metrics.registered', '2000.00'));
    }

    public function test_movement_search_sort_pagination_and_account_filter_are_backend(): void
    {
        $a = $this->account();
        for ($i = 0; $i < 12; $i++) {
            $this->transaction($a, (string) ($i + 1), ['description' => 'Registro '.$i]);
        }
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get('/finance?area=treasury')->assertInertia(fn (Assert $p) => $p->has('movements.data', 10)->where('movements.total', 12));
        $this->get('/finance?area=treasury&search=Registro%2011')->assertInertia(fn (Assert $p) => $p->where('movements.total', 1));
        $this->get('/finance?area=treasury&sort=amount&direction=asc')->assertInertia(fn (Assert $p) => $p->where('movements.data.0.amount', '1.00'));
    }

    public function test_forecast_uses_existing_obligations_exact_money_and_horizons(): void
    {
        $this->account();
        $invoice = $this->invoice();
        $this->invoice(['type' => 'credit_note', 'source_document_id' => $invoice->id, 'amount' => '-21.00']);
        FinancialForecastItem::create(['direction' => 'out', 'category' => 'other', 'description' => 'Previsión manual real', 'amount' => '0.10', 'due_on' => today()->addDays(7), 'probability' => 100, 'status' => 'planned']);
        EconomicFixture::expense(['expense_category_id' => ExpenseCategory::firstOrFail()->id, 'type' => 'invoice', 'number' => 'FX-1', 'amount' => '999', 'subtotal' => '999', 'tax_amount' => '0', 'paid_amount' => '0', 'currency_code' => 'USD', 'status' => 'pending', 'expense_date' => today(), 'due_date' => today()->addDay()]);
        $result = app(TreasuryForecast::class)->build(today()->year, 'optimistic', exact: true);
        $this->assertSame('1099.90', $result['days']->get(7)['closing']);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        foreach ([7, 30, 60, 90] as $n) {
            $this->get('/finance?area=forecasts&horizon='.$n.'&scenario=optimistic')->assertOk()->assertInertia(fn (Assert $p) => $p->where('forecast.horizon', $n)->where('forecast.closing', '1099.90'));
        }
    }

    public function test_no_bank_accounts_means_no_available_forecast_not_a_fake_zero_estimate(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get('/finance?area=forecasts')->assertInertia(fn (Assert $p) => $p->where('forecast.available', false)->where('forecast.closing', null)->where('metrics.available', null));
    }

    public function test_manual_forecast_retries_preserve_one_record_and_changed_payload_fails(): void
    {
        $data = ['operation_key' => (string) Str::uuid(), 'direction' => 'out', 'description' => 'Necesidad manual', 'amount' => '100.10', 'due_on' => today()->addDays(3)->toDateString(), 'probability' => 100];
        $this->actingAs(User::factory()->create(['role' => 'admin']))->post('/finance/forecast-items', $data)->assertSessionHasNoErrors();
        $this->post('/finance/forecast-items', $data)->assertSessionHasNoErrors();
        $this->assertSame(1, FinancialForecastItem::count());
        $this->post('/finance/forecast-items', [...$data, 'amount' => '101.10'])->assertSessionHasErrors('operation_key');
        $this->patch('/finance/forecast-items/'.FinancialForecastItem::firstOrFail()->id, ['status' => 'cancelled'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('financial_forecast_items', ['status' => 'cancelled']);
    }

    public function test_finance_navigation_has_parent_and_exactly_three_children(): void
    {
        $u = User::factory()->create(['role' => 'admin']);
        $m = collect(app(WorkspaceNavigation::class)->for($u))->firstWhere('id', 'finance');
        $this->assertSame('/finance', $m['href']);
        $this->assertTrue($m['navigable']);
        $this->assertSame(['Tesorería', 'Bancos y conciliación', 'Previsiones', 'Presupuesto'], array_column($m['children'], 'title'));
    }

    public function test_financial_viewer_cannot_write_and_sensitive_bank_data_is_masked(): void
    {
        $a = $this->account();
        Gate::define('manage-treasury', fn () => false);
        $this->actingAs(User::factory()->create(['role' => 'commercial']))->get('/banking')->assertOk()->assertInertia(fn (Assert $p) => $p->where('accounts.0.iban', '•••• 9012')->where('selectedAccount.iban', '•••• 9012')->where('capabilities.manage', false));
        $this->patch('/banking/accounts/'.$a->id, ['name' => 'Changed', 'is_active' => false])->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'technician']))->get('/finance')->assertForbidden();
    }

    public function test_bank_account_can_be_deactivated_without_deleting_its_history(): void
    {
        $a = $this->account();
        $this->transaction($a, '-1.00');
        $this->actingAs(User::factory()->create(['role' => 'admin']))->patch('/banking/accounts/'.$a->id, ['name' => 'Nombre revisado', 'is_active' => false])->assertSessionHasNoErrors();
        $this->assertSame(1, $a->transactions()->count());
        $this->assertFalse($a->fresh()->is_active);
    }

    public function test_bank_calendar_dates_and_month_scope_are_preserved(): void
    {
        $account = $this->account();
        $tx = $this->transaction($account, '10.10', ['booked_on' => '2026-08-31', 'value_on' => '2026-09-01']);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->get('/banking')->assertInertia(fn (Assert $p) => $p->where('transactions.data.0.booked_on', '2026-08-31')->where('transactions.data.0.value_on', '2026-09-01'));
        $this->get('/finance?area=treasury&month=2026-08')->assertInertia(fn (Assert $p) => $p->where('movements.total', 1)->where('movements.data.0.id', $tx->id)->where('cashCategories.0.name', 'Sin clasificar')->where('cashCategories.0.in', '10.10'));
        $this->get('/finance?area=treasury&month=2026-09')->assertInertia(fn (Assert $p) => $p->where('movements.total', 0));
    }

    public function test_opening_balance_aligns_with_first_statement_only_with_the_current_proposal_and_is_audited(): void
    {
        $account = $this->account(['opening_balance' => '0.00']);
        $this->transaction($account, '50.00', ['booked_on' => '2026-01-10']);
        $import = $account->statementImports()->create(['filename' => 'n43.txt', 'file_hash' => Str::random(64), 'format' => 'norma43', 'period_from' => '2026-01-01', 'period_to' => '2026-01-31', 'opening_balance' => '438.52', 'closing_balance' => '488.52', 'created_transactions' => 1, 'duplicate_transactions' => 0, 'control_valid' => true]);
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get('/banking')->assertInertia(fn (Assert $p) => $p->where('financeAccounts.0.opening_proposal.amount', '438.52')->where('financeAccounts.0.opening_proposal.import_id', $import->id)->where('financeAccounts.0.pending_count', 1));

        $this->post('/banking/accounts/'.$account->id.'/opening-balance', ['import_id' => $import->id, 'amount' => '400.00'])->assertSessionHasErrors('amount');
        $this->assertSame('0.00', $account->fresh()->opening_balance);

        $this->post('/banking/accounts/'.$account->id.'/opening-balance', ['import_id' => $import->id, 'amount' => '438.52'])->assertSessionHasNoErrors();
        $this->assertSame('438.52', $account->fresh()->opening_balance);
        $this->assertDatabaseHas('audit_logs', ['event' => 'bank_opening_balance_aligned', 'auditable_id' => $account->id, 'user_id' => $admin->id]);
        $this->get('/finance')->assertInertia(fn (Assert $p) => $p->where('metrics.registered', '488.52')->where('accounts.0.opening_proposal', null));

        Gate::define('manage-treasury', fn () => false);
        $this->post('/banking/accounts/'.$account->id.'/opening-balance', ['import_id' => $import->id, 'amount' => '438.52'])->assertForbidden();
    }

    public function test_undated_obligations_are_not_omitted_from_forecast_and_overdue_counts_as_due(): void
    {
        $this->account();
        $this->invoice(['due_date' => today()->subDays(3)->toDateString()]);
        EconomicFixture::expense(['expense_category_id' => ExpenseCategory::firstOrFail()->id, 'type' => 'invoice', 'number' => 'EXP-NODUE', 'amount' => '30.00', 'subtotal' => '30.00', 'tax_amount' => '0', 'paid_amount' => '0', 'currency_code' => 'EUR', 'status' => 'pending', 'expense_date' => today()->subDays(10), 'due_date' => null]);
        $result = app(TreasuryForecast::class)->build(today()->year, 'optimistic', exact: true);
        $this->assertSame(['count' => 1, 'in' => '0.00', 'out' => '30.00'], $result['undated']);
        $this->assertSame('30.00', $result['days']->first()['out']);
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get('/finance')->assertInertia(fn (Assert $p) => $p
            ->where('metrics.due7', '121.00')
            ->where('metrics.undated', '30.00')
            ->where('payments.0.number', 'EXP-NODUE')
            ->where('payments.0.due_date', null));
    }

    public function test_dashboard_opens_on_latest_month_with_bank_movements(): void
    {
        $this->travelTo('2026-12-19');
        $account = $this->account();
        $this->transaction($account, '-5.00', ['booked_on' => '2026-08-31']);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->get('/finance')->assertInertia(fn (Assert $p) => $p->where('filters.month', '2026-08')->where('metrics.flow', '-5.00'));
        $this->get('/finance?month=2026-12')->assertInertia(fn (Assert $p) => $p->where('filters.month', '2026-12')->where('metrics.flow', '0.00'));
    }

    public function test_movements_inbox_opens_on_open_movements_with_readable_norma43_concepts(): void
    {
        $account = $this->account();
        $record = str_pad('22', 22).'15321'.'1'.str_pad('8856', 14, '0', STR_PAD_LEFT).'0000000000'.'ADEUDO DE CU'.'OTA DE LA SEGURI';
        $open = $this->transaction($account, '-88.56', ['description' => 'Concept 15/321 ADEUDO DE CUOTA DE LA SEGURIDAD SOCIAL', 'reference' => '0000000000 ADEUDO DE CU OTA DE LA SEGURI', 'raw_data' => ['format' => 'norma43', 'record_22' => $record, 'records_23' => []]]);
        $transfer = $this->transaction($account, '-500.00', ['description' => 'Concept 04/007', 'reference' => '0000000000 TRANSFERENCI AS', 'raw_data' => ['format' => 'norma43', 'record_22' => str_pad('22', 22).'040071'.str_pad('50000', 14, '0', STR_PAD_LEFT).'0000000000'.'TRANSFERENCI'.'AS              ', 'records_23' => []]]);
        $this->transaction($account, '-5.00', ['status' => 'accounted']);
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        foreach (['movements', 'reconciliation'] as $tab) {
            $this->get('/banking?account='.$account->id.'&tab='.$tab)->assertInertia(fn (Assert $p) => $p
                ->where('bankTab', 'movements')
                ->where('filters.status', 'open')
                ->has('transactions.data', 2));
        }
        $this->get('/banking?account='.$account->id.'&tab=movements')->assertInertia(fn (Assert $p) => $p
            ->where('transactions.data', fn ($rows) => collect($rows)->firstWhere('id', $open->id)['concept'] === ['title' => 'ADEUDO DE CUOTA DE LA SEGURIDAD SOCIAL', 'category' => 'Nóminas y seguros sociales', 'detail' => null, 'pattern' => 'ADEUDO DE CUOTA DE LA SEGURIDAD SOCIAL']
                && collect($rows)->firstWhere('id', $transfer->id)['concept'] === ['title' => 'TRANSFERENCIAS', 'category' => 'Transferencias y traspasos', 'detail' => null, 'pattern' => 'Concept 04/007']));
        $this->get('/banking?account='.$account->id.'&tab=movements&status=')->assertInertia(fn (Assert $p) => $p->where('filters.status', '')->has('transactions.data', 3));
        $this->get('/banking?account='.$account->id)->assertInertia(fn (Assert $p) => $p->where('bankTab', 'accounts')->where('filters.status', ''));
    }

    public function test_rule_created_from_a_movement_uses_its_concept_and_only_proposes_the_account(): void
    {
        $ledger = LedgerAccount::where('is_postable', true)->where('is_active', true)->where('code', 'like', '6%')->firstOrFail();
        $account = $this->account();
        $movement = $this->transaction($account, '-20.00', ['description' => 'Concept 17/313 LIQUIDACION DE INTERESES-COMISIONES-GASTOS']);
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        // Same payload the «Resolver › Crear regla» form sends.
        $this->post('/banking/accounts/'.$account->id.'/rules', ['name' => 'Comisiones bancarias', 'pattern' => 'LIQUIDACION DE INTERESES-COMISIONES-GASTOS', 'direction' => 'out', 'ledger_account_id' => $ledger->id, 'match_field' => 'description', 'match_operator' => 'contains', 'priority' => '100', 'confidence' => '90', 'is_active' => '1'])->assertSessionHasNoErrors();

        $this->assertSame('pending', $movement->fresh()->status);
        $this->get('/banking?account='.$account->id.'&tab=movements')->assertInertia(fn (Assert $p) => $p
            ->where('transactions.data.0.rule_suggestion.rule_name', 'Comisiones bancarias')
            ->where('transactions.data.0.rule_suggestion.ledger_account.code', $ledger->code));
    }

    public function test_former_management_screens_redirect_to_their_new_destinations(): void
    {
        $account = $this->account();
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->get('/finance?view=manage')->assertRedirect('/finance?area=budget');
        $this->get('/finance?view=manage&year=2026')->assertRedirect('/finance?year=2026&area=budget');
        $this->get('/banking?view=manage&account='.$account->id)->assertRedirectContains('/banking?account='.$account->id);
        $this->get('/finance?area=budget')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('finance/budget')
            ->has('budgetPeriod')
            ->has('paymentBatches')
            ->has('budgetAlerts')
            ->has('financialTaxonomy'));
        // Cards and credit lines now live in Bancos › Cuentas, with the IBAN always masked.
        $this->get('/banking?account='.$account->id)->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('banking/index')
            ->has('products')
            ->has('productSummary')
            ->where('accounts.0.iban', '•••• 9012'));
    }

    public function test_issued_invoice_detail_carries_its_collection_follow_up(): void
    {
        $invoice = $this->invoice();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->put('/finance/collections/'.$invoice->id, ['status' => 'promised', 'promised_on' => today()->addDays(3)->toDateString(), 'promised_amount' => '121.00', 'assigned_to' => $admin->id, 'notes' => 'Pagará el viernes'])->assertSessionHasNoErrors();

        $this->get('/sales/'.$invoice->id)->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('billing/invoice')
            ->where('collection.action.status', 'promised')
            ->where('collection.action.promised_amount', 121)
            ->where('collection.action.assignee', $admin->name)
            ->where('collection.action.events.0.event_type', 'promise')
            ->where('collection.canManage', true)
            ->has('collection.users'));
    }

    public function test_budget_of_a_closed_year_returns_to_the_summary_instead_of_failing(): void
    {
        $year = now()->year - 1;
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get('/finance?area=budget&year='.$year)->assertRedirect('/finance?year='.$year);
        $this->get('/finance?year='.$year)->assertOk()->assertInertia(fn (Assert $p) => $p->component('finance/workspace'));
    }

    public function test_balance_aging_matches_the_pending_list_and_risk_flags_overdue_customers(): void
    {
        $old = $this->invoice(['due_date' => today()->subDays(100)->toDateString(), 'status' => 'overdue']);
        $this->invoice(['due_date' => today()->subDays(30)->toDateString(), 'status' => 'partial', 'paid_amount' => '21.00']);
        $this->invoice(['due_date' => null]);
        $this->invoice();
        $this->invoice(['type' => 'credit_note', 'source_document_id' => $old->id, 'amount' => '-21.00']);
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->get('/billing/payments?tab=analysis')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('billing/payments')
            ->where('analysis.receivable.buckets.current', '121.00')
            ->where('analysis.receivable.buckets.days_1_30', '100.00')
            ->where('analysis.receivable.buckets.days_31_60', '0.00')
            ->where('analysis.receivable.buckets.over_90', '100.00')
            ->where('analysis.receivable.buckets.undated', '121.00')
            ->where('analysis.receivable.total', '442.00')
            ->where('analysis.payable.total', '0.00')
            ->where('analysis.risk.summary.totalExposure', 442)
            ->where('analysis.risk.rows.0.riskLevel', 'critical')
            ->where('analysis.risk.rows.0.over90', 100));
        // A closed year keeps its aging at year end but offers no risk as of today.
        $this->get('/billing/payments?tab=analysis&year='.(now()->year - 1))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('analysis.asOf', (now()->year - 1).'-12-31')
            ->where('analysis.risk', null));
    }

    public function test_open_purchase_commitments_include_payments_expected_next_year(): void
    {
        $this->travelTo('2026-12-20 10:00:00');
        $supplier = Supplier::create(['legal_name' => 'Proveedor real', 'payment_terms_days' => 60, 'is_active' => true]);
        PurchaseDocument::create(['supplier_id' => $supplier->id, 'type' => 'purchase_order', 'number' => 'PC-ENERO', 'status' => 'ordered', 'issue_date' => '2026-12-10', 'expected_delivery_date' => '2026-12-18', 'subtotal' => '100.00', 'tax_amount' => '21.00', 'amount' => '121.00']);
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->get('/purchases?view=commitments')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('supply/commitments')
            ->where('summary.orders', 1)
            ->where('summary.remainingCash', 121)
            ->where('summary.dueWithin30Days', 0)
            ->where('rows.0.number', 'PC-ENERO')
            ->where('rows.0.expectedPaymentOn', '2027-02-16'));
        $this->actingAs(User::factory()->create(['role' => 'technician']))->get('/purchases?view=commitments')->assertForbidden();
    }

    public function test_forecasts_show_how_close_settled_items_came(): void
    {
        $item = FinancialForecastItem::create(['description' => 'Alquiler', 'category' => 'operating', 'direction' => 'out', 'amount' => '1000.00', 'due_on' => today()->subDays(5)->toDateString(), 'probability' => 100, 'status' => 'planned']);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->get('/finance?area=forecasts&tab=detail')->assertInertia(fn (Assert $p) => $p->where('forecastAccuracy.settledCount', 0));
        $this->patch('/finance/forecast-items/'.$item->id, ['status' => 'settled', 'actual_amount' => '1100.00', 'settled_on' => today()->toDateString()])->assertSessionHasNoErrors();

        $this->get('/finance?area=forecasts&tab=detail')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('forecastAccuracy.settledCount', 1)
            ->where('forecastAccuracy.amountVariance', 100)
            ->where('forecastAccuracy.meanAbsolutePercentageError', 10)
            ->where('forecastAccuracy.averageDaysVariance', 5));
    }

    public function test_unpaid_tickets_count_the_same_in_summary_pending_list_aging_and_forecast(): void
    {
        $this->account();
        $base = ['expense_category_id' => ExpenseCategory::firstOrFail()->id, 'subtotal' => '40.00', 'tax_amount' => '0', 'amount' => '40.00', 'paid_amount' => '0', 'currency_code' => 'EUR', 'status' => 'pending', 'expense_date' => today()->subDays(3), 'due_date' => today()->subDay()];
        $ticket = EconomicFixture::expense([...$base, 'type' => 'receipt', 'number' => 'EXP-TIQUE', 'merchant_name' => 'Ferretería', 'paid_amount' => '10.00', 'status' => 'partial']);
        EconomicFixture::expense([...$base, 'type' => 'receipt', 'number' => 'EXP-PAGADO', 'paid_amount' => '40.00', 'status' => 'paid']);
        EconomicFixture::expense([...$base, 'type' => 'invoice', 'number' => 'EXP-FACTURA']);
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->get('/finance')->assertInertia(fn (Assert $p) => $p->where('metrics.payable', '70.00')->where('metrics.due7', '70.00')->has('payments', 2));
        $this->get('/billing/payments?tab=pending&search=EXP-TIQUE')->assertInertia(fn (Assert $p) => $p
            ->has('pending.data', 1)
            ->where('pending.data.0.balance', '30.00')
            ->where('pending.data.0.href', '/expenses/'.$ticket->id));
        $this->get('/billing/payments?tab=analysis')->assertInertia(fn (Assert $p) => $p->where('analysis.payable.total', '70.00'));
        $this->get('/billing')->assertInertia(fn (Assert $p) => $p->where('metrics.payable', '70.00')->where('counts.payable', 2));
        $this->assertSame('70.00', app(TreasuryForecast::class)->build(today()->year, 'probable', exact: true)['days']->first()['out']);
        $this->get('/expenses/'.$ticket->id)->assertOk()->assertInertia(fn (Assert $p) => $p->component('expenses/show'));
        // A ticket is not a received invoice, so the invoice book does not list it.
        $this->get('/billing/suppliers')->assertInertia(fn (Assert $p) => $p->has('invoices.data', 1)->where('invoices.data.0.number', 'EXP-FACTURA'));
    }

    public function test_system_categories_are_in_spanish_and_new_ones_need_only_a_name(): void
    {
        $this->assertSame('Cobros de clientes', FinancialCategory::where('code', 'customer_collections')->value('name'));
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        foreach (['Vehículos y combustible', 'Vehículos y combustible', '4x4'] as $name) {
            $this->post('/finance/categories', ['name' => $name, 'reporting_group' => 'costs'])->assertSessionHasNoErrors();
        }
        $this->assertSame(['vehiculos_y_combustible', 'vehiculos_y_combustible_2', 'categoria_4x4'], FinancialCategory::where('is_system', false)->orderBy('id')->pluck('code')->all());
    }

    public function test_category_translation_keeps_names_edited_by_hand(): void
    {
        $migration = require database_path('migrations/2026_12_21_090000_translate_system_financial_categories.php');
        $migration->down();
        DB::table('financial_categories')->where('code', 'debt_service')->update(['name' => 'Préstamo ICO']);
        $migration->up();
        $this->assertSame('Préstamo ICO', FinancialCategory::where('code', 'debt_service')->value('name'));
        $this->assertSame('Cobros de clientes', FinancialCategory::where('code', 'customer_collections')->value('name'));
    }
}
