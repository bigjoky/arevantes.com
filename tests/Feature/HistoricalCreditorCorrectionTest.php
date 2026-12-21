<?php

namespace Tests\Feature;

use App\Models\AccountingPeriod;
use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\TaxReturn;
use App\Models\User;
use App\Services\Accounting\AccountingSynchronizer;
use App\Services\Accounting\ExpensePaymentCancellation;
use App\Services\Accounting\HistoricalCreditorCorrection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class HistoricalCreditorCorrectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_requires_reviewed_supplier_account_and_preserves_history(): void
    {
        [$expense, $supplier] = $this->fixture();
        $account = $supplier->service_payable_account_code;
        $supplier->update(['service_payable_account_code' => null]);
        $before = $expense->fresh()->getAttributes();
        $original = $expense->accountingEntry->load('lines')->toArray();
        $accounts = LedgerAccount::count();
        $args = ['expense' => $expense->id, 'supplier' => $supplier->id, 'account' => $account];

        $this->assertSame(0, Artisan::call('accounting:creditor-correction', $args));
        $blocked = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertContains('invalid_supplier_account', $blocked['blockers']);
        $this->assertFalse($blocked['eligible_for_reviewed_correction']);
        $actor = User::factory()->create(['role' => 'admin']);
        try {
            Artisan::call('accounting:creditor-correction', [...$args,
                '--apply' => true, '--admin' => $actor->id, '--revision' => $blocked['revision'], '--reason' => 'Synthetic blocked creditor correction',
            ]);
            $this->fail('An unreviewed creditor account was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('correction_reason', $exception->errors());
        }
        $this->assertSame($before, $expense->fresh()->getAttributes());
        $this->assertSame($original, $expense->accountingEntry->fresh()->load('lines')->toArray());
        $this->assertSame($accounts, LedgerAccount::count());
        $this->assertSame(1, JournalEntry::count());

        $supplier->update(['service_payable_account_code' => $account]);
        $this->assertSame(0, Artisan::call('accounting:creditor-correction', $args));
        $plan = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertTrue($plan['eligible_for_reviewed_correction']);
        $this->assertSame(0, Artisan::call('accounting:creditor-correction', [...$args,
            '--apply' => true, '--admin' => $actor->id, '--revision' => $plan['revision'], '--reason' => 'Synthetic reviewed creditor correction',
        ]));
        $this->assertSame($original, $expense->accountingEntry->fresh()->load('lines')->toArray());
        $this->assertSame($accounts, LedgerAccount::count());
        $this->assertSame(2, JournalEntry::count());
    }

    private function fixture(string $type = 'invoice', ?string $taxId = 'A12345678'): array
    {
        $expense = Expense::create(['expense_category_id' => ExpenseCategory::firstOrFail()->id,
            'number' => 'EXP-HISTORY', 'type' => $type, 'document_number' => 'HIST-001', 'currency_code' => 'EUR',
            'issuer_tax_id' => $taxId, 'issuer_legal_name' => 'Supplier SA', 'issuer_country' => 'ES',
            'expense_date' => '2026-09-15', 'subtotal' => 100, 'tax_amount' => 21, 'amount' => 121, 'status' => 'pending']);
        if ($taxId !== null) {
            app(AccountingSynchronizer::class)->syncExpense($expense);
        }
        $supplier = Supplier::create(['legal_name' => 'Supplier SA', 'tax_id' => 'A-12345678', 'country' => 'ES', 'is_active' => true]);

        LedgerAccount::create(['code' => '41000678', 'name' => 'Reviewed creditor', 'type' => 'liability', 'parent_code' => '410', 'level' => 12, 'is_active' => true, 'is_postable' => true, 'source' => 'custom']);
        $supplier->update(['service_payable_account_code' => '41000678']);

        return [$expense, $supplier, app(HistoricalCreditorCorrection::class)];
    }

    public function test_unreviewed_or_generic_supplier_account_cannot_be_used_for_reclassification(): void
    {
        [$expense, $supplier, $service] = $this->fixture();
        $supplier->update(['service_payable_account_code' => null]);
        $plan = $service->preview($expense->id, $supplier->id, '41000000');
        $this->assertContains('invalid_supplier_account', $plan['blockers']);
        $this->assertFalse($plan['eligible_for_reviewed_correction']);
        $this->assertNull($expense->fresh()->creditor_account_code);
        $this->assertSame(1, JournalEntry::count());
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
        $this->assertEquals(0, $ledger->where('account.code', '41000000')->sum(fn ($line) => (float) $line->credit - (float) $line->debit));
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

    public function test_exactly_reversed_payment_is_preserved_and_only_active_payment_is_reclassified(): void
    {
        [$expense, $supplier, $service] = $this->fixture();
        $actor = User::factory()->create(['role' => 'admin']);
        $cancelled = SupplierPayment::create(['expense_id' => $expense->id, 'amount' => 30, 'method' => 'cash', 'paid_at' => '2026-09-16']);
        app(AccountingSynchronizer::class)->syncSupplierPayment($cancelled);
        $expense->update(['paid_amount' => 30, 'status' => 'partial']);
        app(ExpensePaymentCancellation::class)->cancel($expense, $cancelled, $actor, 'Mistaken payment cancelled');
        $active = SupplierPayment::create(['expense_id' => $expense->id, 'amount' => 40, 'method' => 'cash', 'paid_at' => '2026-09-16']);
        app(AccountingSynchronizer::class)->syncSupplierPayment($active);
        $expense->update(['paid_amount' => 40, 'status' => 'partial']);
        $cancelledEntries = JournalEntry::whereMorphedTo('source', $cancelled)->with('lines')->orderBy('id')->get()->toArray();
        $plan = $service->preview($expense->id, $supplier->id, $supplier->service_payable_account_code);
        $this->assertTrue($plan['eligible_for_reviewed_correction']);
        $this->assertSame(4000, $plan['paid_cents']);
        $this->assertCount(1, $plan['payment_corrections']);
        $this->assertSame($active->id, $plan['payment_corrections'][0]['payment_id']);
        $service->apply($expense->id, $supplier->id, $supplier->service_payable_account_code, $plan['revision'], 'Reversal and active payment reviewed', $actor);
        $this->assertSame($cancelledEntries, JournalEntry::whereMorphedTo('source', $cancelled)->with('lines')->orderBy('id')->get()->toArray());
        $this->assertFalse(JournalEntry::whereMorphedTo('source', $cancelled)->where('event', 'creditor_reclassification')->exists());
        $lines = JournalEntry::with('lines.account')->get()->flatMap->lines;
        $this->assertEquals(81, $lines->where('account.code', $supplier->service_payable_account_code)->sum(fn ($line) => (float) $line->credit - (float) $line->debit));
    }

    public function test_paid_invoice_reclassifies_both_debt_and_payments_without_changing_treasury(): void
    {
        [$expense, $supplier, $service] = $this->fixture();
        $actor = User::factory()->create(['role' => 'admin']);
        $payment = SupplierPayment::create(['expense_id' => $expense->id, 'amount' => 121, 'method' => 'cash', 'paid_at' => '2026-09-16']);
        app(AccountingSynchronizer::class)->syncSupplierPayment($payment);
        $expense->update(['paid_amount' => 121, 'status' => 'paid']);
        $originalPayment = $payment->fresh()->getAttributes();
        $originalJournal = $payment->accountingEntry->load('lines')->toArray();
        $plan = $service->preview($expense->id, $supplier->id, $supplier->service_payable_account_code);
        $this->assertTrue($plan['eligible_for_reviewed_correction']);
        $this->assertSame(0, $plan['outstanding_cents']);
        $this->assertCount(1, $plan['payment_corrections']);
        $service->apply($expense->id, $supplier->id, $supplier->service_payable_account_code, $plan['revision'], 'Reviewed paid invoice identity', $actor);
        $this->assertSame($originalPayment, $payment->fresh()->getAttributes());
        $this->assertSame($originalJournal, $payment->accountingEntry()->first()->load('lines')->toArray());
        $this->assertSame('paid', $expense->fresh()->status);
        $lines = JournalEntry::with('lines.account')->get()->flatMap->lines;
        $this->assertEquals(121, $lines->where('account.code', '57000000')->sum('credit'));
        foreach (['41000000', $supplier->service_payable_account_code] as $code) {
            $this->assertEquals(0, $lines->where('account.code', $code)->sum(fn ($line) => (float) $line->credit - (float) $line->debit));
        }
        // A later cancellation must restore the debt on the individual account.
        app(ExpensePaymentCancellation::class)->cancel($expense, $payment, $actor, 'Wrong payment cancelled after review');
        $lines = JournalEntry::with('lines.account')->get()->flatMap->lines;
        $this->assertEquals(0, $lines->where('account.code', '57000000')->sum(fn ($line) => (float) $line->credit - (float) $line->debit));
        $this->assertEquals(0, $lines->where('account.code', '41000000')->sum(fn ($line) => (float) $line->credit - (float) $line->debit));
        $this->assertEquals(121, $lines->where('account.code', $supplier->service_payable_account_code)->sum(fn ($line) => (float) $line->credit - (float) $line->debit));
    }

    public function test_partial_payment_plan_preserves_outstanding_balance_and_closed_payment_period_blocks(): void
    {
        [$expense, $supplier, $service] = $this->fixture();
        $payment = SupplierPayment::create(['expense_id' => $expense->id, 'amount' => 30, 'method' => 'cash', 'paid_at' => '2026-10-01']);
        app(AccountingSynchronizer::class)->syncSupplierPayment($payment);
        $expense->update(['paid_amount' => 30, 'status' => 'partial']);
        $plan = $service->preview($expense->id, $supplier->id, $supplier->service_payable_account_code);
        $this->assertTrue($plan['eligible_for_reviewed_correction']);
        $this->assertSame(9100, $plan['outstanding_cents']);
        AccountingPeriod::create(['year' => 2026, 'month' => 10, 'status' => 'closed', 'fiscal_year_id' => $expense->accountingEntry->fiscal_year_id]);
        $this->assertContains('closed_or_missing_payment_period', $service->preview($expense->id, $supplier->id, $supplier->service_payable_account_code)['blockers']);
    }

    public function test_payment_document_discrepancies_and_missing_journal_block_correction(): void
    {
        [$expense, $supplier, $service] = $this->fixture();
        SupplierPayment::create(['expense_id' => $expense->id, 'amount' => 30, 'method' => 'cash', 'paid_at' => '2026-09-16']);
        $plan = $service->preview($expense->id, $supplier->id, $supplier->service_payable_account_code);
        $this->assertContains('payment_total_mismatch', $plan['blockers']);
        $this->assertContains('payment_ledger_mismatch', $plan['blockers']);
    }

    public function test_multiple_partial_payments_preserve_the_specific_funding_accounts(): void
    {
        [$expense, $supplier, $service] = $this->fixture();
        $bank = LedgerAccount::create(['code' => '57200999', 'name' => 'Specific bank', 'type' => 'asset', 'is_active' => true, 'is_postable' => true]);
        foreach ([[30, 'cash', null], [40, 'bank_transfer', $bank->id]] as [$amount, $method, $account]) {
            $payment = SupplierPayment::create(['expense_id' => $expense->id, 'amount' => $amount, 'method' => $method, 'ledger_account_id' => $account, 'paid_at' => '2026-09-16']);
            app(AccountingSynchronizer::class)->syncSupplierPayment($payment);
        }
        $expense->update(['paid_amount' => 70, 'status' => 'partial']);
        $plan = $service->preview($expense->id, $supplier->id, $supplier->service_payable_account_code);
        $this->assertTrue($plan['eligible_for_reviewed_correction']);
        $this->assertSame(5100, $plan['outstanding_cents']);
        $service->apply($expense->id, $supplier->id, $supplier->service_payable_account_code, $plan['revision'], 'Reviewed both payment accounts', User::factory()->create(['role' => 'admin']));
        $this->assertEquals(40, $bank->lines()->sum('credit'));
        $this->assertSame(1, $bank->lines()->count());
        $lines = JournalEntry::with('lines.account')->get()->flatMap->lines;
        $this->assertEquals(51, $lines->where('account.code', $supplier->service_payable_account_code)->sum(fn ($line) => (float) $line->credit - (float) $line->debit));
    }

    public function test_payment_evidence_changed_after_preview_prevents_all_writes(): void
    {
        [$expense, $supplier, $service] = $this->fixture();
        $payment = SupplierPayment::create(['expense_id' => $expense->id, 'amount' => 30, 'method' => 'cash', 'paid_at' => '2026-09-16']);
        app(AccountingSynchronizer::class)->syncSupplierPayment($payment);
        $expense->update(['paid_amount' => 30, 'status' => 'partial']);
        $plan = $service->preview($expense->id, $supplier->id, $supplier->service_payable_account_code);
        $payment->update(['reference' => 'Changed after preview']);
        try {
            $service->apply($expense->id, $supplier->id, $supplier->service_payable_account_code, $plan['revision'], 'Reviewed payment identity', User::factory()->create(['role' => 'admin']));
            $this->fail('Stale payment evidence accepted');
        } catch (ValidationException) {
            $this->assertSame(2, JournalEntry::count());
            $this->assertNull($expense->fresh()->supplier_id);
        }
    }

    public function test_audit_failure_rolls_back_debt_and_payment_corrections_together(): void
    {
        [$expense, $supplier, $service] = $this->fixture();
        $payment = SupplierPayment::create(['expense_id' => $expense->id, 'amount' => 30, 'method' => 'cash', 'paid_at' => '2026-09-16']);
        app(AccountingSynchronizer::class)->syncSupplierPayment($payment);
        $expense->update(['paid_amount' => 30, 'status' => 'partial']);
        $plan = $service->preview($expense->id, $supplier->id, $supplier->service_payable_account_code);
        AuditLog::creating(function ($log) {
            if ($log->event === 'historical_creditor_corrected') {
                throw new \RuntimeException('Simulated audit failure');
            }
        });
        try {
            $service->apply($expense->id, $supplier->id, $supplier->service_payable_account_code, $plan['revision'], 'Reviewed atomic correction', User::factory()->create(['role' => 'admin']));
            $this->fail('Audit failure ignored');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Simulated audit failure', $exception->getMessage());
            $this->assertSame(2, JournalEntry::count());
            $this->assertNull($expense->fresh()->supplier_id);
            $this->assertNull($expense->fresh()->creditor_account_code);
        } finally {
            AuditLog::getEventDispatcher()->forget('eloquent.creating: '.AuditLog::class);
        }
    }

    public function test_closed_period_wrong_identity_and_wrong_account_are_blocked(): void
    {
        [$expense, $supplier, $service] = $this->fixture();
        AccountingPeriod::create(['year' => 2026, 'month' => 9, 'status' => 'closed', 'fiscal_year_id' => $expense->accountingEntry->fiscal_year_id]);
        $supplier->update(['tax_id' => 'B99999999']);
        $plan = $service->preview($expense->id, $supplier->id, '41000000');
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

    public function test_identified_receipt_can_be_individualized_without_becoming_an_invoice(): void
    {
        [$expense, $supplier, $service] = $this->fixture('receipt');
        $plan = $service->preview($expense->id, $supplier->id, $supplier->service_payable_account_code);
        $this->assertTrue($plan['eligible_for_reviewed_correction']);
        $service->apply($expense->id, $supplier->id, $supplier->service_payable_account_code, $plan['revision'], 'Identified receipt creditor reviewed', User::factory()->create(['role' => 'admin']));
        $this->assertSame('receipt', $expense->fresh()->type);
        $this->assertEquals(21, $expense->fresh()->tax_amount);
    }

    public function test_receipt_without_fiscal_identity_still_requires_manual_review(): void
    {
        [$expense, $supplier, $service] = $this->fixture('receipt', null);
        $this->assertContains('supplier_identity_mismatch', $service->preview($expense->id, $supplier->id, $supplier->service_payable_account_code)['blockers']);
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
