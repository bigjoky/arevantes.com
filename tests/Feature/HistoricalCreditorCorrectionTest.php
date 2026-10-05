<?php

namespace Tests\Feature;

use App\Models\AccountingPeriod;
use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\JournalEntry;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\TaxReturn;
use App\Models\User;
use App\Services\Accounting\AccountingSynchronizer;
use App\Services\Accounting\HistoricalCreditorCorrection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class HistoricalCreditorCorrectionTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $expense = Expense::create(['expense_category_id' => ExpenseCategory::firstOrFail()->id,
            'number' => 'EXP-HISTORY', 'type' => 'invoice', 'currency_code' => 'EUR',
            'issuer_tax_id' => 'A12345678', 'issuer_legal_name' => 'Supplier SA', 'issuer_country' => 'ES',
            'expense_date' => '2026-09-15', 'subtotal' => 100, 'tax_amount' => 21, 'amount' => 121, 'status' => 'pending']);
        app(AccountingSynchronizer::class)->syncExpense($expense);
        $supplier = Supplier::create(['legal_name' => 'Supplier SA', 'tax_id' => 'A-12345678', 'country' => 'ES', 'is_active' => true]);

        return [$expense, $supplier, app(HistoricalCreditorCorrection::class)];
    }

    public function test_preview_is_read_only_and_apply_preserves_original_entry_and_tax_lines(): void
    {
        [$expense, $supplier, $service] = $this->fixture();
        $before = $expense->fresh()->getAttributes();
        $original = $expense->accountingEntry->load('lines')->toArray();
        $taxes = $expense->taxLines()->get()->toArray();
        $plan = $service->preview($expense->id, $supplier->id, $supplier->service_payable_account_code);
        $this->assertTrue($plan['eligible_for_reviewed_correction']);
        $this->assertSame($before, $expense->fresh()->getAttributes());
        $this->assertSame(1, JournalEntry::count());
        $actor = User::factory()->create(['role' => 'admin']);
        $entry = $service->apply($expense->id, $supplier->id, $supplier->service_payable_account_code, $plan['revision'], 'Historic creditor reviewed', $actor);
        $this->assertSame('creditor_correction', $entry->entry_kind);
        $this->assertSame($original, $expense->accountingEntry()->first()->load('lines')->toArray());
        $this->assertSame($taxes, $expense->taxLines()->get()->toArray());
        $this->assertSame($supplier->id, $expense->fresh()->supplier_id);
        $this->assertSame(121.0, (float) $expense->fresh()->amount);
        $this->assertSame(1, AuditLog::where('event', 'historical_creditor_corrected')->count());
        $this->assertFalse($service->preview($expense->id, $supplier->id, $supplier->service_payable_account_code)['eligible_for_reviewed_correction']);
        // Existing correction calculations remain compatible with original + adjustment.
        $ledger = JournalEntry::whereMorphedTo('source', $expense)->with('lines.account')->get()->flatMap->lines;
        $this->assertEquals(0, $ledger->where('account.code', '410')->sum(fn ($line) => (float) $line->credit - (float) $line->debit));
        $this->assertEquals(121, $ledger->where('account.code', $supplier->service_payable_account_code)->sum(fn ($line) => (float) $line->credit - (float) $line->debit));
    }

    public function test_any_payment_history_blocks_the_correction(): void
    {
        [$expense, $supplier, $service] = $this->fixture();
        $payment = SupplierPayment::create(['expense_id' => $expense->id, 'amount' => 1, 'method' => 'cash', 'paid_at' => '2026-09-15']);
        $payment->forceFill(['voided_at' => now()])->save();
        $plan = $service->preview($expense->id, $supplier->id, $supplier->service_payable_account_code);
        $this->assertContains('payment_history_requires_separate_review', $plan['blockers']);
        $this->assertSame([], $plan['proposed_lines']);
    }

    public function test_closed_period_wrong_identity_and_wrong_account_are_blocked(): void
    {
        [$expense, $supplier, $service] = $this->fixture();
        AccountingPeriod::create(['year' => 2026, 'month' => 9, 'status' => 'closed', 'fiscal_year_id' => $expense->accountingEntry->fiscal_year_id]);
        $supplier->update(['tax_id' => 'B99999999']);
        $plan = $service->preview($expense->id, $supplier->id, '410');
        foreach (['closed_or_missing_period', 'supplier_identity_mismatch', 'invalid_supplier_account'] as $blocker) {
            $this->assertContains($blocker, $plan['blockers']);
        }
    }

    public function test_stale_preview_cannot_write(): void
    {
        [$expense, $supplier, $service] = $this->fixture();
        $plan = $service->preview($expense->id, $supplier->id, $supplier->service_payable_account_code);
        $expense->update(['notes' => 'Changed since review']);
        try {
            $service->apply($expense->id, $supplier->id, $supplier->service_payable_account_code, $plan['revision'], 'Historic creditor reviewed', User::factory()->create(['role' => 'admin']));
            $this->fail('Stale preview accepted');
        } catch (ValidationException) {
            $this->assertNull($expense->fresh()->supplier_id);
            $this->assertSame(1, JournalEntry::count());
        }
    }

    public function test_modified_ledger_is_not_reclassified(): void
    {
        [$expense, $supplier, $service] = $this->fixture();
        $expense->accountingEntry->lines()->where('credit', '>', 0)->update(['credit' => 120]);
        $plan = $service->preview($expense->id, $supplier->id, $supplier->service_payable_account_code);
        $this->assertContains('document_ledger_mismatch', $plan['blockers']);
    }

    public function test_prepared_return_and_ambiguous_supplier_identity_block_the_plan(): void
    {
        [$expense, $supplier, $service] = $this->fixture();
        TaxReturn::create(['tax_type' => 'vat', 'year' => 2026, 'quarter' => 3, 'period_from' => '2026-07-01',
            'period_to' => '2026-09-30', 'status' => 'prepared', 'output_vat' => 0, 'input_vat' => 21, 'result' => -21, 'snapshot' => [], 'prepared_at' => now()]);
        Supplier::create(['legal_name' => 'Duplicate identity', 'tax_id' => 'A12345678', 'country' => 'ES', 'is_active' => true]);
        $plan = $service->preview($expense->id, $supplier->id, $supplier->service_payable_account_code);
        $this->assertContains('protected_tax_return', $plan['blockers']);
        $this->assertContains('ambiguous_supplier_identity', $plan['blockers']);
    }

    public function test_non_admin_cannot_apply_a_reviewed_plan(): void
    {
        [$expense, $supplier, $service] = $this->fixture();
        $plan = $service->preview($expense->id, $supplier->id, $supplier->service_payable_account_code);
        try {
            $service->apply($expense->id, $supplier->id, $supplier->service_payable_account_code, $plan['revision'], 'Historic creditor reviewed', User::factory()->create(['role' => 'technician']));
            $this->fail('Non-admin correction allowed');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
            $this->assertSame(1, JournalEntry::count());
            $this->assertNull($expense->fresh()->supplier_id);
        }
    }
}
