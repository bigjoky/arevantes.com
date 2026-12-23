<?php

namespace Tests\Feature;

use App\Models\AccountingPeriod;
use App\Models\AuditLog;
use App\Models\BankAccount;
use App\Models\BankReconciliation;
use App\Models\BankTransaction;
use App\Models\FiscalYear;
use App\Models\SalesDocument;
use App\Models\SupplierPayment;
use App\Models\TaxReturn;
use App\Models\User;
use App\Services\Banking\ReconciliationWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\EconomicFixture;
use Tests\TestCase;

class BankingIndexQueryCountTest extends TestCase
{
    use RefreshDatabase;

    private const MAX_QUERIES = 40;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-20 12:00:00'));
    }

    /**
     * Movements on different days covering matches (partial, corrected and without a stored amount), voided
     * operations, repeated movements, reviews beyond the shown limit and every kind of protected date.
     */
    protected function page(int $rows): array
    {
        $user = User::factory()->create(['role' => 'admin', 'name' => 'SYN Admin', 'email' => 'syn@example.test', 'workspace_shortcuts' => ['favorites' => [], 'recent' => []]]);
        $account = BankAccount::create(['name' => 'SYN Bank', 'currency' => 'EUR', 'is_active' => true, 'opening_balance' => 0]);
        $other = BankAccount::create(['name' => 'SYN Other', 'currency' => 'EUR', 'is_active' => true, 'opening_balance' => 0]);
        $year = FiscalYear::updateOrCreate(['year' => 2026], ['starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'status' => 'open']);
        FiscalYear::updateOrCreate(['year' => 2025], ['starts_on' => '2025-01-01', 'ends_on' => '2025-12-31', 'status' => 'closed']);
        AccountingPeriod::updateOrCreate(['year' => 2026, 'month' => 2], ['fiscal_year_id' => $year->id, 'status' => 'closed']);
        TaxReturn::create(['year' => 2026, 'quarter' => 1, 'period_from' => '2026-03-10', 'period_to' => '2026-03-20', 'status' => 'filed', 'result' => 1, 'output_vat' => 1, 'input_vat' => 0, 'snapshot' => [], 'prepared_at' => now()]);
        $supplier = EconomicFixture::supplier(['legal_name' => 'SYN supplier', 'country' => 'ES']);
        $banks = [];
        foreach (range(0, $rows - 1) as $i) {
            $date = CarbonImmutable::parse('2026-03-24')->subDays($i * 4)->toDateString();
            $incoming = $i % 3 !== 0;
            $amount = 100 + $i;
            $bank = $account->transactions()->create(['booked_on' => $date, 'amount' => $incoming ? $amount : -$amount, 'currency' => 'EUR', 'description' => 'SYN movement '.$i, 'reference' => $i % 4 === 0 ? null : 'SYN-REF-'.$i, 'import_hash' => hash('sha256', 'syn-'.$i), 'status' => 'pending']);
            $banks[] = $bank;
            if ($incoming) {
                $document = SalesDocument::create(['type' => 'invoice', 'number' => 'SYN-INV-'.$i, 'status' => 'partial', 'issue_date' => $date, 'amount' => $amount * 2, 'subtotal' => $amount * 2, 'tax_amount' => 0, 'paid_amount' => $amount, 'customer_snapshot' => []]);
                $payment = $document->payments()->create(['amount' => $amount, 'paid_at' => $date, 'method' => 'bank_transfer', 'reference' => 'SYN-REF-'.$i]);
                $field = 'sales_document_payment_id';
            } else {
                $invoice = EconomicFixture::purchase(['supplier_id' => $supplier->id, 'supplier_snapshot' => [], 'issue_date' => $date, 'subtotal' => $amount, 'tax_amount' => 0, 'type' => 'supplier_invoice', 'number' => 'SYN-PUR-'.$i, 'supplier_number' => 'SYN-SUP-'.$i, 'status' => 'paid', 'amount' => $amount, 'paid_amount' => $amount]);
                $payment = SupplierPayment::create(['purchase_document_id' => $invoice->id, 'paid_at' => $date, 'amount' => $amount, 'method' => 'bank_transfer', 'reference' => 'SYN-REF-'.$i]);
                $field = 'supplier_payment_id';
            }
            $match = ['bank_transaction_id' => $bank->id, $field => $payment->id, 'reconciled_by' => $user->id, 'reconciled_at' => now(), 'confirmed_at_utc' => now(), 'method' => 'manual', 'reason' => 'SYN match'];
            if ($i % 5 === 1) {
                BankReconciliation::create([...$match, 'allocated_amount' => 40]);
                $bank->update(['status' => 'partial']);
            } elseif ($i % 5 === 2) {
                BankReconciliation::create([...$match, 'allocated_amount' => null]);
                $bank->update(['status' => 'reconciled']);
            } elseif ($i % 5 === 3) {
                BankReconciliation::create([...$match, 'allocated_amount' => $amount, 'reversed_at' => now(), 'reversed_by' => $user->id, 'reversal_reason' => 'SYN correction']);
            }
            if ($i === 2) {
                $payment->forceFill(['voided_at' => now(), 'voided_by' => $user->id, 'void_reason' => 'SYN void'])->save();
            }
            if ($i % 6 === 0) {
                $account->transactions()->create(['booked_on' => $date, 'amount' => $bank->amount, 'currency' => 'EUR', 'description' => 'SYN repeated', 'reference' => $bank->reference, 'import_hash' => hash('sha256', 'syn-repeated-'.$i), 'status' => 'accounted']);
            }
            $other->transactions()->create(['booked_on' => $date, 'amount' => $bank->amount, 'currency' => 'EUR', 'description' => 'SYN same data, other account', 'reference' => $bank->reference, 'import_hash' => hash('sha256', 'syn-other-'.$i), 'status' => 'pending']);
            foreach (range(1, $i === 1 ? 23 : 2) as $review) {
                AuditLog::create(['user_id' => $user->id, 'auditable_type' => BankTransaction::class, 'auditable_id' => $bank->id, 'event' => 'bank_discrepancy_review', 'new_values' => ['reason' => 'SYN review '.$review]]);
            }
            AuditLog::create(['user_id' => $user->id, 'auditable_type' => BankTransaction::class, 'auditable_id' => $bank->id, 'event' => 'unrelated', 'new_values' => []]);
        }

        return [$user, $account, $banks];
    }

    private function queries(User $user, BankAccount $account, int $rows): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $response = $this->actingAs($user)->get(route('banking.index', ['account' => $account->id, 'search' => 'SYN movement']))->assertOk();
        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();
        $props = $response->viewData('page')['props'];
        $this->assertCount($rows, $props['transactions']['data']);
        if ($file = getenv('BANKING_DUMP')) {
            file_put_contents($file.'-'.$rows.'.json', json_encode($props, JSON_PRETTY_PRINT));
            file_put_contents($file.'-'.$rows.'.sql', implode("\n", $queries));
        }

        return $queries;
    }

    public function test_a_full_page_stays_within_the_query_limit(): void
    {
        [$user, $account] = $this->page(25);
        $queries = $this->queries($user, $account, 25);

        $this->assertLessThan(self::MAX_QUERIES, count($queries), implode("\n", $queries));
    }

    public function test_the_number_of_queries_does_not_depend_on_the_rows(): void
    {
        [$user, $account, $banks] = $this->page(25);
        $this->queries($user, $account, 25); // The first visit of a process also checks the permission tables.
        $full = $this->queries($user, $account, 25);
        BankTransaction::whereKey(collect($banks)->slice(6)->pluck('id')->all())->update(['description' => 'Outside the search']);
        $short = $this->queries($user, $account, 6);

        $this->assertCount(count($short), $full, implode("\n", $full));
    }

    public function test_rows_loaded_together_match_rows_loaded_one_by_one(): void
    {
        [, , $banks] = $this->page(25);
        $ids = collect($banks)->pluck('id')->all();
        $rows = BankTransaction::whereKey($ids)->orderBy('id')->get();
        $prepared = app(ReconciliationWorkspace::class);
        $prepared->prepare($rows);

        $flags = [];
        foreach ($rows as $row) {
            $alone = app(ReconciliationWorkspace::class)->transaction(BankTransaction::findOrFail($row->id));
            $this->assertSame(json_encode($alone), json_encode($prepared->transaction($row)), 'Movement '.$row->description);
            $flags = [...$flags, ...$alone['flags']];
        }
        foreach (['closed_period', 'possible_duplicate', 'voided_operation', 'already_reconciled', 'no_erp_operation'] as $flag) {
            $this->assertContains($flag, $flags);
        }
        $this->assertNotCount(25, array_keys($flags, 'closed_period', true));
        $this->assertCount(20, $prepared->transaction($rows[1])['reviews']);
    }
}
