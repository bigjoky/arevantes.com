<?php

namespace Tests\Feature;

use App\Models\AccountingTemplate;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use App\Models\User;
use App\Services\Accounting\AccountingAccountPolicy;
use App\Services\Accounting\GroupingAccounts;
use App\Services\Accounting\JournalPoster;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class GroupingAccountsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-21');
        FiscalYear::firstOrCreate(['year' => 2026], ['starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'status' => 'open']);
    }

    private function entry(string $debit, string $credit, float $amount, string $kind = 'manual', ?JournalEntry $reverses = null): JournalEntry
    {
        return app(JournalPoster::class)->post('2026-12-10', 'Synthetic grouping entry', [
            ['account_code' => $debit, 'debit' => $amount, 'credit' => 0], ['account_code' => $credit, 'debit' => 0, 'credit' => $amount],
        ], null, $kind, null, $kind, $reverses);
    }

    private function codes(JournalEntry $entry): array
    {
        return $entry->lines()->with('account')->orderBy('id')->get()->map(fn ($line) => $line->account->code)->all();
    }

    public function test_no_account_with_subaccounts_accepts_postings(): void
    {
        $parents = LedgerAccount::whereNotNull('parent_code')->select('parent_code');
        $this->assertSame(0, LedgerAccount::whereIn('code', $parents)->where('is_postable', true)->count());
        $this->assertFalse(LedgerAccount::where('code', '430')->value('is_postable'));
        $this->assertTrue(LedgerAccount::where('code', '629')->value('is_postable'));
        $this->assertSame(['40000000' => 'Proveedores varios', '41000000' => 'Acreedores varios', '43000000' => 'Clientes varios'],
            LedgerAccount::whereIn('code', ['43000000', '40000000', '41000000'])->orderBy('code')->pluck('name', 'code')->all());

        $this->expectException(ValidationException::class);
        $this->entry('430', '700', 10);
    }

    public function test_operations_without_third_party_use_the_general_subaccount(): void
    {
        $this->assertSame('43000000', app(AccountingAccountPolicy::class)->code('receivable', fallback: '430'));
        $this->assertSame(['629', '41000000'], $this->codes($this->entry('629', '410', 10, 'automatic')));
    }

    public function test_an_account_groups_from_its_first_subaccount(): void
    {
        $template = AccountingTemplate::create(['name' => 'Synthetic', 'is_active' => true]);
        $template->lines()->createMany([['account_code' => '627', 'side' => 'debit', 'percentage' => 100, 'position' => 0], ['account_code' => '570', 'side' => 'credit', 'percentage' => 100, 'position' => 1]]);
        $old = $this->entry('627', '570', 25);

        $child = LedgerAccount::create(['code' => '62700001', 'name' => 'Synthetic fees', 'type' => 'expense', 'parent_code' => '627', 'level' => 8, 'is_postable' => true, 'is_active' => true, 'source' => 'custom']);
        $this->assertFalse(LedgerAccount::where('code', '627')->value('is_postable'));
        $this->assertSame('62700000', $template->lines()->where('side', 'debit')->value('account_code'));

        // What was already posted can still be undone on the same account.
        $reversal = $this->entry('570', '627', 25, 'reversal', $old);
        $this->assertSame(['570', '627'], $this->codes($reversal));
        $this->assertTrue(app(GroupingAccounts::class)->balance(LedgerAccount::where('code', '627')->first())->isZero());

        $template->lines()->delete();
        DB::table('expense_categories')->where('expense_account_code', '62700000')->update(['expense_account_code' => '629']);
        LedgerAccount::where('code', '62700000')->first()->delete();
        $child->delete();
        $this->assertTrue(LedgerAccount::where('code', '627')->value('is_postable'));
    }

    public function test_an_account_created_without_parent_hangs_from_the_chart(): void
    {
        LedgerAccount::create(['code' => '5720001', 'name' => 'Synthetic bank', 'type' => 'asset', 'is_postable' => true, 'is_active' => true, 'source' => 'custom']);

        $this->assertSame('572', LedgerAccount::where('code', '5720001')->value('parent_code'));
        $this->assertFalse(LedgerAccount::where('code', '572')->value('is_postable'));
        $this->assertSame(['629', '57200000'], $this->codes($this->entry('629', '572', 10, 'automatic')));
    }

    public function test_the_remaining_balance_moves_to_the_general_subaccount_once(): void
    {
        $this->entry('627', '570', 40);
        LedgerAccount::create(['code' => '62700001', 'name' => 'Synthetic fees', 'type' => 'expense', 'parent_code' => '627', 'level' => 8, 'is_postable' => true, 'is_active' => true, 'source' => 'custom']);
        $grouping = app(GroupingAccounts::class);

        $this->assertSame([['from' => '627', 'to' => '62700000', 'amount' => '40.00']], $grouping->sweep(false, '2026-12-20')['moves']);
        $this->assertSame(1, JournalEntry::count());
        $grouping->sweep(true, '2026-12-20');
        $this->assertSame([], $grouping->sweep(false, '2026-12-20')['moves']);
        $this->assertEquals(40, DB::table('journal_lines as l')->join('ledger_accounts as a', 'a.id', '=', 'l.ledger_account_id')->where('a.code', '62700000')->sum(DB::raw('debit - credit')));
    }

    public function test_collecting_what_is_still_on_a_grouping_account_empties_it_before_using_the_general_one(): void
    {
        LedgerAccount::where('code', '430')->update(['is_postable' => true]);
        $this->entry('430', '700', 30);
        LedgerAccount::where('code', '430')->update(['is_postable' => false]);

        $this->assertSame(['570', '430'], $this->codes($this->entry('570', '430', 30, 'automatic')));
        $this->assertSame(['570', '43000000'], $this->codes($this->entry('570', '430', 30, 'automatic')));
    }

    public function test_the_chart_does_not_let_a_grouping_account_accept_postings(): void
    {
        $account = LedgerAccount::where('code', '430')->first();
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->patch(route('accounting.accounts.update', $account), ['name' => $account->name, 'type' => $account->type, 'parent_code' => $account->parent_code, 'is_postable' => true, 'is_active' => true])
            ->assertSessionHasErrors('is_postable');
    }
}
