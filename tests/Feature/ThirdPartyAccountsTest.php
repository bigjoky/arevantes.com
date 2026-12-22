<?php

namespace Tests\Feature;

use App\Models\AccountingAccountAssignment;
use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use App\Models\Person;
use App\Models\SalesDocument;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Accounting\AccountingSynchronizer;
use App\Services\Accounting\JournalPoster;
use App\Services\Accounting\ThirdPartyAccountNormalizer;
use App\Services\Accounting\ThirdPartyAccounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ThirdPartyAccountsTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_number_gives_its_subaccount_and_invoices_post_there_automatically(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $this->actingAs($user)->get('/people/create')->assertOk()->assertInertia(fn (Assert $p) => $p->where('nextAccountNumber', 1));
        $this->post('/people', ['first_name' => 'Ana', 'last_name' => 'Solar', 'customer_type' => 'residential', 'country' => 'ES', 'account_number' => 718])->assertSessionHasNoErrors();
        $customer = Person::where('first_name', 'Ana')->sole();
        $this->assertSame(718, $customer->account_number);
        $this->assertSame('43000718', $customer->receivable_account_code);
        $account = LedgerAccount::where('code', '43000718')->sole();
        $this->assertSame(['4300', 'Ana Solar', true], [$account->parent_code, $account->name, $account->is_postable]);

        $this->post('/people', ['first_name' => 'Repetido', 'customer_type' => 'residential', 'country' => 'ES', 'account_number' => 718])->assertSessionHasErrors('account_number');
        $this->post('/people', ['first_name' => 'Fuera', 'customer_type' => 'residential', 'country' => 'ES', 'account_number' => 100000])->assertSessionHasErrors('account_number');

        $invoice = SalesDocument::create(['type' => 'invoice', 'person_id' => $customer->id, 'number' => 'FAC-TP-1', 'status' => 'issued', 'issue_date' => '2026-09-10', 'due_date' => '2026-10-10', 'issued_at' => now(), 'locked_at' => now(), 'subtotal' => 100, 'discount_amount' => 0, 'tax_amount' => 21, 'amount' => 121, 'paid_amount' => 0, 'customer_snapshot' => []]);
        app(AccountingSynchronizer::class)->syncSalesDocument($invoice, $user->id);
        $entry = JournalEntry::whereMorphedTo('source', $invoice)->with('lines.account')->sole();
        $this->assertSame('121.00', $entry->lines->firstWhere('account.code', '43000718')->debit);

        // Once it has postings the number can no longer change.
        $this->patch('/people/'.$customer->id, ['first_name' => 'Ana', 'customer_type' => 'residential', 'country' => 'ES', 'account_number' => 719])->assertSessionHasErrors('account_number');
        $this->patch('/people/'.$customer->id, ['first_name' => 'Ana', 'customer_type' => 'residential', 'country' => 'ES'])->assertSessionHasNoErrors();
        $this->assertSame(718, $customer->fresh()->account_number);
    }

    public function test_supplier_number_gives_goods_and_services_subaccounts(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->post('/catalog/suppliers', ['legal_name' => 'Paneles Sur SL', 'tax_id' => 'B11111111', 'country' => 'ES', 'payment_terms_days' => 30, 'account_number' => 52])->assertSessionHasNoErrors();
        $supplier = Supplier::where('legal_name', 'Paneles Sur SL')->sole();
        $this->assertSame(['40000052', '41000052'], [$supplier->payable_account_code, $supplier->service_payable_account_code]);
        $this->assertSame(['4000', '4100'], LedgerAccount::whereIn('code', ['40000052', '41000052'])->orderBy('code')->pluck('parent_code')->all());
        $this->assertSame('40000718', ThirdPartyAccounts::code('400', 718));
    }

    public function test_number_follows_accounts_changed_by_hand_and_the_former_account_is_not_reused(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $this->actingAs($user);
        $supplier = Supplier::create(['legal_name' => 'Software SL', 'tax_id' => 'B78603495', 'country' => 'ES', 'account_number' => 946]);
        app(JournalPoster::class)->post('2026-09-10', 'Factura', [['account_code' => '62900000', 'debit' => 10, 'credit' => 0], ['account_code' => '41000946', 'debit' => 0, 'credit' => 10]], $user->id);
        foreach (['40000495' => '4000', '41000495' => '4100'] as $code => $parent) {
            LedgerAccount::create(['code' => $code, 'name' => 'Software SL', 'type' => 'liability', 'parent_code' => $parent, 'is_active' => true, 'is_postable' => true, 'source' => 'custom']);
        }
        $supplier->update(['payable_account_code' => '40000495']);
        $this->assertSame(946, $supplier->fresh()->account_number);
        $supplier->update(['service_payable_account_code' => '41000495']);
        $this->assertSame(495, $supplier->fresh()->account_number);

        // 41000946 keeps its postings: it is neither proposed again nor deleted.
        $this->assertSame(['number' => 1946, 'from_tax_id' => true, 'taken' => 946], app(ThirdPartyAccounts::class)->suggest('supplier', 'B00001946'));
        $account = LedgerAccount::where('code', '41000946')->sole();
        $this->delete('/accounting/accounts/'.$account->id)->assertSessionHasErrors(['account' => __('The account :code has journal movements and cannot be deleted, because posted entries are kept. Once its balance is zero, deactivate it.', ['code' => '41000946'])]);
        $this->assertModelExists($account);
    }

    public function test_existing_third_parties_are_numbered_and_their_balances_moved_once(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Legacy']);
        // A customer from before the numbering: no number, posted on the generic 430 through its invoice.
        DB::table('people')->where('id', $customer->id)->update(['account_number' => null, 'receivable_account_code' => null]);
        $customer->refresh();
        $invoice = SalesDocument::create(['type' => 'invoice', 'person_id' => $customer->id, 'number' => 'FAC-LEG-1', 'status' => 'issued', 'issue_date' => '2026-09-10', 'due_date' => '2026-10-10', 'issued_at' => now(), 'locked_at' => now(), 'subtotal' => 100, 'discount_amount' => 0, 'tax_amount' => 21, 'amount' => 121, 'paid_amount' => 0, 'customer_snapshot' => []]);
        app(JournalPoster::class)->post('2026-09-10', 'Legacy invoice', [['account_code' => '430', 'debit' => 121, 'credit' => 0], ['account_code' => '70000000', 'debit' => 0, 'credit' => 100], ['account_code' => '47700000', 'debit' => 0, 'credit' => 21]], $user->id, 'automatic', $invoice, 'document');
        // A supplier with a 12-digit legacy subaccount.
        $supplier = Supplier::create(['legal_name' => 'Old Supplier', 'country' => 'ES']);
        LedgerAccount::create(['code' => '400000000711', 'name' => 'Old Supplier', 'type' => 'liability', 'parent_code' => '4000', 'is_active' => true, 'is_postable' => true, 'source' => 'custom']);
        DB::table('suppliers')->where('id', $supplier->id)->update(['account_number' => null, 'payable_account_code' => '400000000711', 'service_payable_account_code' => null]);
        // Its codes disagree: the former accounting number (539) wins over the generated one.
        $mixed = Supplier::create(['legal_name' => 'Mixed Supplier', 'country' => 'ES']);
        foreach (['40000001' => '4000', '410000000539' => '4100'] as $code => $parent) {
            LedgerAccount::firstOrCreate(['code' => (string) $code], ['name' => 'Mixed Supplier', 'type' => 'liability', 'parent_code' => $parent, 'is_active' => true, 'is_postable' => true, 'source' => 'custom']);
        }
        DB::table('suppliers')->where('id', $mixed->id)->update(['account_number' => null, 'payable_account_code' => '40000001', 'service_payable_account_code' => '410000000539']);
        app(JournalPoster::class)->post('2026-09-11', 'Legacy purchase', [['account_code' => '60000000', 'debit' => 50, 'credit' => 0], ['account_code' => '400000000711', 'debit' => 0, 'credit' => 50]], $user->id, 'adjustment');

        $preview = app(ThirdPartyAccountNormalizer::class)->run(false, '2026-12-01', $user->id);
        $this->assertNull($customer->fresh()->account_number);
        $this->assertCount(3, $preview['parties']);

        app(ThirdPartyAccountNormalizer::class)->run(true, '2026-12-01', $user->id);
        $customer->refresh();
        $supplier->refresh();
        $this->assertSame('43000001', $customer->receivable_account_code);
        $this->assertSame(711, $supplier->account_number);
        $this->assertSame(539, $mixed->fresh()->account_number);
        $this->assertSame(['40000711', '41000711'], [$supplier->payable_account_code, $supplier->service_payable_account_code]);
        $balance = fn ($code) => (string) DB::table('journal_lines')->join('ledger_accounts', 'ledger_accounts.id', '=', 'journal_lines.ledger_account_id')->where('code', $code)->sum(DB::raw('debit - credit'));
        $this->assertEquals(121, $balance('43000001'));
        $this->assertEquals(0, $balance('430'));
        $this->assertEquals(-50, $balance('40000711'));
        $this->assertEquals(0, $balance('400000000711'));
        $this->assertTrue(LedgerAccount::where('code', '400000000711')->value('is_active'));
        $this->assertLessThanOrEqual(26, strlen(ThirdPartyAccountNormalizer::EVENT));
        $this->assertSame(2, JournalEntry::where('event', ThirdPartyAccountNormalizer::EVENT)->count());

        // An assignment left on the former subaccount follows the third party to the new one.
        $assignment = AccountingAccountAssignment::create(['entity_type' => $supplier->getMorphClass(), 'entity_id' => $supplier->id, 'role' => 'supplier', 'ledger_account_id' => LedgerAccount::where('code', '400000000711')->value('id'), 'updated_by' => $user->id]);
        app(ThirdPartyAccountNormalizer::class)->run(true, '2026-12-01', $user->id);
        $this->assertSame('40000711', LedgerAccount::whereKey($assignment->fresh()->ledger_account_id)->value('code'));

        $again = app(ThirdPartyAccountNormalizer::class)->run(true, '2026-12-01', $user->id);
        $this->assertSame([], $again['parties']);
        $this->assertSame(2, JournalEntry::where('event', ThirdPartyAccountNormalizer::EVENT)->count());

        // Collecting the old invoice cancels the balance where it is now, not on the generic 430.
        $payment = $invoice->payments()->create(['paid_at' => '2026-12-02', 'amount' => 121, 'method' => 'bank_transfer']);
        app(AccountingSynchronizer::class)->syncCustomerPayment($payment, $user->id);
        $this->assertEquals(0, $balance('43000001'));
        $this->assertEquals(0, $balance('430'));

        // A balance that later appears on the former subaccount is moved by a second entry.
        app(JournalPoster::class)->post('2026-12-03', 'Late legacy purchase', [['account_code' => '60000000', 'debit' => 10, 'credit' => 0], ['account_code' => '400', 'debit' => 0, 'credit' => 10]], $user->id, 'automatic', $supplier->fresh(), 'late');
        app(ThirdPartyAccountNormalizer::class)->run(true, '2026-12-04', $user->id);
        $this->assertEquals(-60, $balance('40000711'));
        $this->assertEquals(0, $balance('400'));
        $this->assertSame(1, JournalEntry::where('event', ThirdPartyAccountNormalizer::EVENT.'_2')->count());
    }
}
