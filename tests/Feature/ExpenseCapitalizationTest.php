<?php

namespace Tests\Feature;

use App\Models\AccountingFixedAsset;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Services\Accounting\AccountingSynchronizer;
use App\Services\Accounting\ExpenseCapitalization;
use App\Services\Accounting\ExpenseCorrection;
use App\Services\Accounting\ExpensePaymentCancellation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ExpenseCapitalizationTest extends TestCase
{
    use RefreshDatabase;

    /** Individual creditor accounts are assigned explicitly; the ledger never provisions them. */
    private function assignAccounts(Supplier $supplier): Supplier
    {
        foreach (['payable_account_code' => '4000', 'service_payable_account_code' => '4100', 'fixed_asset_payable_account_code' => '523'] as $field => $parent) {
            $code = str_pad($parent, 5, '0').'678';
            LedgerAccount::create(['code' => $code, 'name' => $supplier->legal_name, 'type' => 'liability', 'parent_code' => $parent,
                'level' => strlen($code), 'is_active' => true, 'is_postable' => true, 'source' => 'custom']);
            $supplier->forceFill([$field => $code])->save();
        }

        return $supplier->fresh();
    }

    private function fixture(int $deductiblePercent = 100): array
    {
        $expense = Expense::create(['expense_category_id' => ExpenseCategory::firstOrFail()->id, 'number' => 'EXP-ASSET', 'document_number' => 'F-ASSET-1',
            'type' => 'invoice', 'issuer_legal_name' => 'Phone vendor', 'issuer_tax_id' => 'A12345678', 'issuer_country' => 'ES',
            'expense_date' => '2026-09-15', 'currency_code' => 'EUR', 'subtotal' => 100, 'tax_amount' => 21, 'amount' => 121, 'status' => 'pending']);
        if ($deductiblePercent !== 100) {
            $expense->taxLines()->create(['position' => 1, 'kind' => 'vat', 'taxable_base' => 100, 'tax_rate' => 21, 'tax_amount' => 21,
                'deductible_percent' => $deductiblePercent, 'deductible_amount' => 21 * $deductiblePercent / 100]);
        }
        app(AccountingSynchronizer::class)->syncExpense($expense);
        $supplier = Supplier::create(['legal_name' => 'Phone vendor', 'tax_id' => 'A12345678', 'country' => 'ES', 'is_active' => true]);

        $supplier = $this->assignAccounts($supplier);

        return [$expense, $supplier, app(ExpenseCapitalization::class), User::factory()->create(['role' => 'admin'])];
    }

    public function test_paid_expense_capitalizes_without_changing_vat_payment_or_original_entries(): void
    {
        [$expense, $supplier, $service, $actor] = $this->fixture();
        $originalCostCode = $expense->category->expense_account_code;
        $payment = SupplierPayment::create(['expense_id' => $expense->id, 'amount' => 121, 'paid_at' => '2026-09-16', 'method' => 'cash']);
        app(AccountingSynchronizer::class)->syncSupplierPayment($payment);
        $expense->update(['paid_amount' => 121, 'status' => 'paid']);
        $originals = JournalEntry::with('lines')->orderBy('id')->get()->toArray();
        $paymentBefore = $payment->fresh()->getAttributes();
        $plan = $service->preview($expense->id, $supplier->id, '21700000');
        $this->assertTrue($plan['eligible']);
        $this->assertSame(10000, $plan['acquisition_cost_cents']);
        $asset = $service->apply($expense->id, $supplier->id, '21700000', $plan['revision'], 'Company phone', 'Confirmed acquisition as fixed asset', $actor);
        $this->assertSame('depreciation_policy_pending', $asset->status);
        $this->assertEquals(100, $asset->acquisition_cost);
        $this->assertSame($originals, JournalEntry::whereIn('id', array_column($originals, 'id'))->with('lines')->orderBy('id')->get()->toArray());
        $this->assertSame($paymentBefore, $payment->fresh()->getAttributes());
        $this->assertEquals(21, $expense->fresh()->tax_amount);
        $this->assertSame($supplier->fixed_asset_payable_account_code, $expense->fresh()->creditor_account_code);
        $this->assertStringStartsWith('523', $expense->fresh()->creditor_account_code);
        $this->assertStringEndsWith('678', $expense->fresh()->creditor_account_code);
        $this->assertSame('21700000', $expense->fresh()->category->expense_account_code);
        $lines = JournalEntry::with('lines.account')->get()->flatMap->lines;
        $this->assertEquals(100, $lines->where('account.code', '21700000')->sum('debit'));
        $this->assertEquals(0, $lines->where('account.code', $originalCostCode)->sum(fn ($line) => (float) $line->debit - (float) $line->credit));
        app(ExpensePaymentCancellation::class)->cancel($expense, $payment, $actor, 'Mistaken payment cancelled');
        $lines = JournalEntry::with('lines.account')->get()->flatMap->lines;
        $this->assertEquals(121, $lines->where('account.code', $supplier->fixed_asset_payable_account_code)->sum(fn ($line) => (float) $line->credit - (float) $line->debit));
    }

    public function test_invalid_or_stale_plan_and_duplicate_asset_are_blocked(): void
    {
        [$expense, $supplier, $service, $actor] = $this->fixture();
        $this->assertContains('invalid_asset_account', $service->preview($expense->id, $supplier->id, '62900000')['blockers']);
        $plan = $service->preview($expense->id, $supplier->id, '21700000');
        $service->apply($expense->id, $supplier->id, '21700000', $plan['revision'], 'Company phone', 'Confirmed as fixed asset', $actor);
        $this->assertContains('asset_already_registered', $service->preview($expense->id, $supplier->id, '21700000')['blockers']);
        $this->assertSame(1, AccountingFixedAsset::count());
        try {
            $service->apply($expense->id, $supplier->id, '21700000', $plan['revision'], 'Duplicate', 'Duplicate registration refused', $actor);
            $this->fail('Duplicate asset accepted');
        } catch (ValidationException) {
            $this->assertSame(1, AccountingFixedAsset::count());
        }
    }

    public function test_non_deductible_vat_is_included_in_the_asset_without_changing_tax_lines(): void
    {
        [$expense, $supplier, $service, $actor] = $this->fixture(50);
        $taxLines = $expense->taxLines()->get()->toArray();
        $plan = $service->preview($expense->id, $supplier->id, '21700000');
        $this->assertSame(11050, $plan['acquisition_cost_cents']);
        $asset = $service->apply($expense->id, $supplier->id, '21700000', $plan['revision'], 'Company phone', 'Confirmed as fixed asset', $actor);
        $this->assertEquals(110.5, $asset->acquisition_cost);
        $this->assertSame($taxLines, $expense->taxLines()->get()->toArray());
    }

    public function test_stale_evidence_does_not_create_an_asset_or_new_entries(): void
    {
        [$expense, $supplier, $service, $actor] = $this->fixture();
        $plan = $service->preview($expense->id, $supplier->id, '21700000');
        $expense->update(['notes' => 'Changed after preview']);
        try {
            $service->apply($expense->id, $supplier->id, '21700000', $plan['revision'], 'Company phone', 'Confirmed as fixed asset', $actor);
            $this->fail('Stale evidence accepted');
        } catch (ValidationException) {
            $this->assertSame(0, AccountingFixedAsset::count());
            $this->assertSame(1, JournalEntry::count());
            $this->assertNull($expense->fresh()->creditor_account_code);
        }
    }

    public function test_supplier_with_registered_asset_cannot_be_deleted(): void
    {
        [$expense, $supplier, $service, $actor] = $this->fixture();
        $plan = $service->preview($expense->id, $supplier->id, '21700000');
        $service->apply($expense->id, $supplier->id, '21700000', $plan['revision'], 'Company phone', 'Confirmed as fixed asset', $actor);
        $this->actingAs($actor)->delete(route('catalog.suppliers.destroy', $supplier))->assertStatus(302)->assertSessionHasErrors('supplier');
        $this->assertDatabaseHas('suppliers', ['id' => $supplier->id]);
        $this->assertSame(1, AccountingFixedAsset::count());
    }

    public function test_standard_expense_editor_cannot_change_a_capitalized_document(): void
    {
        [$expense, $supplier, $service, $actor] = $this->fixture();
        $plan = $service->preview($expense->id, $supplier->id, '21700000');
        $service->apply($expense->id, $supplier->id, '21700000', $plan['revision'], 'Company phone', 'Confirmed as fixed asset', $actor);
        $request = Request::create('/expenses', 'PATCH');
        $request->setUserResolver(fn () => $actor);
        $before = $expense->fresh()->getAttributes();
        try {
            app(ExpenseCorrection::class)->correct($expense, [], [], $request);
            $this->fail('Capitalized document accepted by standard editor');
        } catch (ValidationException $exception) {
            $this->assertSame(__('Capitalized expenses require the fixed asset correction workflow.'), $exception->getMessage());
            $this->assertSame($before, $expense->fresh()->getAttributes());
        }
    }

    public function test_register_shows_source_links_and_search_without_posting_entries(): void
    {
        [$expense, $supplier, $service, $actor] = $this->fixture();
        $plan = $service->preview($expense->id, $supplier->id, '21700000');
        $asset = $service->apply($expense->id, $supplier->id, '21700000', $plan['revision'], 'Company phone', 'Confirmed as fixed asset', $actor);
        $entries = JournalEntry::count();
        $this->actingAs($actor)->get(route('accounting.fixed-assets.index', ['search' => 'phone']))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->component('accounting/fixed-assets')
            ->has('assets.data', 1)->where('assets.data.0.id', $asset->id)
            ->where('assets.data.0.expense.number', $expense->number)
            ->where('assets.data.0.account.code', '21700000')
            ->where('assets.data.0.creator.name', $actor->name));
        $this->get(route('accounting.fixed-assets.index', ['search' => 'missing']))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->has('assets.data', 0));
        $this->assertSame($entries, JournalEntry::count());
    }

    public function test_register_is_denied_to_users_without_financial_access(): void
    {
        $user = User::factory()->create(['role' => 'technician']);
        $this->actingAs($user)->get(route('accounting.fixed-assets.index'))->assertForbidden();
    }
}
