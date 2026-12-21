<?php

namespace Tests\Feature;

use App\Models\AccountingTemplate;
use App\Models\BankAccount;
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
use Inertia\Testing\AssertableInertia as Assert;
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

    private function account(string $code, string $name = 'Synthetic', string $type = 'expense'): LedgerAccount
    {
        return LedgerAccount::create(['code' => $code, 'name' => $name, 'type' => $type, 'is_postable' => true, 'is_active' => true, 'source' => 'custom']);
    }

    /** A balance posted before the 8-digit rule. */
    private function legacy(string $debit, string $credit, float $amount): JournalEntry
    {
        return $this->entry($debit, $credit, $amount, 'adjustment');
    }

    public function test_only_eight_digit_accounts_accept_postings(): void
    {
        $this->assertSame(0, LedgerAccount::whereRaw('length(code) <> 8')->where('is_postable', true)->count());
        $this->assertSame(['40000000' => 'Proveedores varios', '41000000' => 'Acreedores varios', '43000000' => 'Clientes varios'],
            LedgerAccount::whereIn('code', ['43000000', '40000000', '41000000'])->orderBy('code')->pluck('name', 'code')->all());
        // Every lowest-level account of the chart has its 8-digit account, with its name and nature.
        $parents = LedgerAccount::whereNotNull('parent_code')->whereRaw('length(code) <> 8')->pluck('parent_code');
        foreach (LedgerAccount::where('source', 'pgc')->whereRaw('length(code) between 3 and 5')->whereNotIn('code', $parents)->get() as $leaf) {
            $detail = LedgerAccount::where('code', GroupingAccounts::generalCode($leaf->code))->first();
            $this->assertTrue($detail?->is_postable, $leaf->code);
            $this->assertSame($leaf->type, $detail->type);
        }
        $this->assertSame(LedgerAccount::where('code', '629')->value('name'), LedgerAccount::where('code', '62900000')->value('name'));
    }

    public function test_former_codes_have_one_eight_digit_equivalent(): void
    {
        foreach (['629' => '62900000', '4751' => '47510000', '5720001' => '57200001', '465000000718' => '46500718', '43000718' => '43000718', '41009999001' => '41099001'] as $code => $expected) {
            $this->assertSame($expected, GroupingAccounts::generalCode((string) $code));
        }
    }

    public function test_short_codes_are_posted_on_their_eight_digit_account(): void
    {
        $this->assertSame('43000000', app(AccountingAccountPolicy::class)->code('receivable', fallback: '430'));
        $this->assertSame(['62900000', '41000000'], $this->codes($this->entry('629', '410', 10, 'automatic')));
        $this->assertSame(['62900000', '57000000'], $this->codes($this->entry('629', '570', 10)));
        // A person must choose when the account has several.
        $this->account('62900001');
        $this->expectException(ValidationException::class);
        $this->entry('629', '570', 10);
    }

    public function test_what_was_posted_before_can_be_undone_on_the_same_account(): void
    {
        $old = $this->legacy('627', '570', 25);
        $this->assertSame(['627', '570'], $this->codes($old));
        $this->assertSame(['570', '627'], $this->codes($this->entry('570', '627', 25, 'reversal', $old)));
        $this->assertTrue(app(GroupingAccounts::class)->balance(LedgerAccount::where('code', '627')->first())->isZero());
    }

    public function test_closing_an_account_repoints_what_used_it(): void
    {
        $bank = $this->account('5720001', 'Synthetic bank', 'asset');
        $this->assertSame(['572', false], [$bank->parent_code, $bank->fresh()->is_postable]);
        $account = BankAccount::create(['name' => 'Synthetic bank', 'currency' => 'EUR', 'opening_balance' => 0, 'is_active' => true, 'ledger_account_id' => $bank->id]);
        $template = AccountingTemplate::create(['name' => 'Synthetic', 'is_active' => true]);
        $template->lines()->createMany([['account_code' => '627', 'side' => 'debit', 'percentage' => 100, 'position' => 0], ['account_code' => '5720001', 'side' => 'credit', 'percentage' => 100, 'position' => 1]]);
        $this->legacy('627', '5720001', 15);
        $draft = JournalEntry::create(['fiscal_year_id' => FiscalYear::where('year', 2026)->value('id'), 'entry_date' => '2026-12-10', 'number' => 'D-SYN', 'description' => 'Synthetic draft', 'status' => 'draft', 'entry_kind' => 'manual', 'event' => 'manual']);
        $draft->lines()->create(['ledger_account_id' => LedgerAccount::where('code', '627')->value('id'), 'debit' => 3, 'credit' => 0]);

        foreach (['627', '5720001'] as $code) {
            app(GroupingAccounts::class)->close(LedgerAccount::where('code', $code)->first());
        }
        $this->assertSame(['62700000', '57200001'], $template->lines()->orderBy('position')->pluck('account_code')->all());
        $this->assertSame(['62700000'], $this->codes($draft));
        $new = $account->fresh()->ledgerAccount;
        $this->assertSame(['57200001', 'Synthetic bank'], [$new->code, $new->name]);
        $this->assertEqualsCanonicalizing([$bank->id, $new->id], GroupingAccounts::history($new)->all());
    }

    public function test_closing_every_account_keeps_what_is_in_use_and_needs_few_queries(): void
    {
        $bank = $this->account('5720001', 'Synthetic bank', 'asset');
        $account = BankAccount::create(['name' => 'Synthetic bank', 'currency' => 'EUR', 'opening_balance' => 0, 'is_active' => true, 'ledger_account_id' => $bank->id]);
        $template = AccountingTemplate::create(['name' => 'Synthetic', 'is_active' => true]);
        $template->lines()->create(['account_code' => '627', 'side' => 'debit', 'percentage' => 100, 'position' => 0]);
        LedgerAccount::whereRaw('length(code) >= 3')->update(['is_postable' => true]);
        DB::enableQueryLog();

        app(GroupingAccounts::class)->closeAll();

        // Production needs 68 ms per query: closing the chart one account at a time exceeds the deployment limit.
        $this->assertLessThan(1000, count(DB::getQueryLog()));
        $this->assertSame(0, LedgerAccount::whereRaw('length(code) <> 8')->where('is_postable', true)->count());
        $this->assertSame('62700000', $template->lines()->value('account_code'));
        $this->assertSame('57200001', $account->fresh()->ledgerAccount->code);
    }

    public function test_remaining_balances_move_once_and_conflicts_are_only_reported(): void
    {
        $this->account('5720001', 'Synthetic bank', 'asset');
        $this->account('523000000577', 'Synthetic creditor', 'liability');
        $this->account('52300577', 'Someone else', 'liability');
        $this->legacy('627', '5720001', 40);
        $this->legacy('627', '523000000577', 5);
        $grouping = app(GroupingAccounts::class);

        $preview = $grouping->sweep(false, '2026-12-20');
        $this->assertSame([['from' => '5720001', 'to' => '57200001', 'amount' => '-40.00'], ['from' => '627', 'to' => '62700000', 'amount' => '45.00']], $preview['moves']);
        $this->assertSame([['from' => '523000000577', 'to' => '52300577', 'amount' => '-5.00']], $preview['conflicts']);
        $this->assertSame(2, JournalEntry::count());

        // The unresolved account keeps its balance; the rest moves with one balanced entry.
        $grouping->sweep(true, '2026-12-20');
        $this->assertSame([], $grouping->sweep(false, '2026-12-20')['moves']);
        $this->assertSame(3, JournalEntry::count());
        $this->assertSame('45.00', (string) $grouping->balance(LedgerAccount::where('code', '62700000')->first()));
        $this->assertSame('-40.00', (string) $grouping->balance(LedgerAccount::where('code', '57200001')->first()));
        $this->assertSame('-5.00', (string) $grouping->balance(LedgerAccount::where('code', '523000000577')->first()));
    }

    public function test_collecting_what_is_still_on_the_former_account_empties_it_first(): void
    {
        $this->legacy('430', '700', 30);

        $this->assertSame(['57000000', '430'], $this->codes($this->entry('570', '430', 30, 'automatic')));
        $this->assertSame(['57000000', '43000000'], $this->codes($this->entry('570', '430', 30, 'automatic')));
    }

    public function test_the_chart_only_opens_eight_digit_accounts_and_adds_up_their_groups(): void
    {
        $account = LedgerAccount::where('code', '629')->first();
        $data = ['name' => $account->name, 'type' => 'expense', 'is_postable' => true, 'is_active' => true];
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->patch(route('accounting.accounts.update', $account), [...$data, 'parent_code' => $account->parent_code])->assertSessionHasErrors('is_postable');
        $this->post(route('accounting.accounts.store'), [...$data, 'code' => '6290001', 'parent_code' => '629'])->assertSessionHasErrors('code');
        $this->post(route('accounting.accounts.store'), [...$data, 'code' => '62900001', 'parent_code' => '629'])->assertSessionHasNoErrors();

        $this->entry('62900000', '570', 10);
        $this->entry('62900001', '570', 5);
        $this->get('/accounting/accounts?year=2026&search=629')->assertInertia(fn (Assert $page) => $page
            ->where('accounts.data.0.code', '629')->where('accounts.data.0.balance', '15.00')
            ->where('accounts.data.1.code', '62900000')->where('accounts.data.1.balance', '10.00'));
    }

    public function test_the_result_is_closed_on_an_eight_digit_account(): void
    {
        $this->assertSame('12900000', app(GroupingAccounts::class)->detail('129'));
        $this->assertTrue(LedgerAccount::where('code', '12900000')->value('is_postable'));
    }
}
