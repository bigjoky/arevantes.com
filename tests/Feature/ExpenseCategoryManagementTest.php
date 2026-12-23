<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ExpenseCategory;
use App\Models\LedgerAccount;
use App\Models\User;
use App\Services\Accounting\GroupingAccounts;
use App\Services\Accounting\JournalPoster;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ExpenseCategoryManagementTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/accounting/mappings/expense-categories';

    private function finance(): User
    {
        $user = User::factory()->withFinance()->create();
        $this->actingAs($user);

        return $user;
    }

    public function test_subaccounts_are_numbered_from_the_last_digit(): void
    {
        $this->assertSame('62800002', GroupingAccounts::nextSubaccount('628'));
        $this->assertSame('62900002', GroupingAccounts::nextSubaccount('629'));
        $this->assertSame('62300001', GroupingAccounts::nextSubaccount('623'));
        $this->assertSame('57200001', GroupingAccounts::nextSubaccount('572'));
        // Customers and suppliers keep their own number; an 8-digit account holds nothing.
        $this->assertNull(GroupingAccounts::nextSubaccount('430'));
        $this->assertNull(GroupingAccounts::nextSubaccount('4000'));
        $this->assertNull(GroupingAccounts::nextSubaccount('62800000'));
    }

    public function test_a_category_is_created_with_an_existing_account_or_its_own_subaccount(): void
    {
        $user = $this->finance();
        $this->post(self::URL, ['name' => 'Formación', 'expense_account_code' => '62900000'])->assertSessionHasNoErrors()->assertRedirect();
        $category = ExpenseCategory::where('name', 'Formación')->sole();
        $this->assertSame(['own_formacion', '62900000', true], [$category->code, $category->expense_account_code, $category->is_active]);

        $this->post(self::URL, ['name' => 'Peajes', 'parent_code' => '629', 'account_name' => 'Peajes y aparcamiento'])->assertSessionHasNoErrors();
        $this->assertSame('62900002', ExpenseCategory::where('name', 'Peajes')->value('expense_account_code'));
        $account = LedgerAccount::where('code', '62900002')->sole();
        $this->assertSame(['Peajes y aparcamiento', '629', 'expense', true, true], [$account->name, $account->parent_code, $account->type, $account->is_postable, $account->is_active]);
        $this->post(self::URL, ['name' => 'Hoteles', 'parent_code' => '629'])->assertSessionHasNoErrors();
        $this->assertSame('Hoteles', LedgerAccount::where('code', '62900003')->value('name'));
        $this->assertSame(3, AuditLog::where(['event' => 'expense_category_created', 'user_id' => $user->id])->count());

        $this->get('/accounting/control?tab=mappings')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('mappings.expenseParents', fn ($rows) => collect($rows)->firstWhere('code', '629')['next'] === '62900004'));
    }

    public function test_a_category_is_renamed_moved_and_deactivated(): void
    {
        $this->finance();
        $fuel = ExpenseCategory::where('code', 'fuel')->sole();
        $this->patch(self::URL.'/'.$fuel->id, ['name' => 'Combustible', 'expense_account_code' => '62400000', 'is_active' => '0'])->assertSessionHasNoErrors();
        $fuel->refresh();
        $this->assertSame(['fuel', 'Combustible', '62400000', false], [$fuel->code, $fuel->name, $fuel->expense_account_code, $fuel->is_active]);
        $this->assertSame('62800001', AuditLog::where('event', 'expense_category_updated')->sole()->old_values['expense_account_code']);
        // Saving the same again records nothing.
        $this->patch(self::URL.'/'.$fuel->id, ['name' => 'Combustible', 'expense_account_code' => '62400000', 'is_active' => '0'])->assertSessionHasNoErrors();
        $this->assertSame(1, AuditLog::where('event', 'expense_category_updated')->count());
        // A capitalized expense keeps its asset account when renamed.
        $asset = ExpenseCategory::create(['code' => 'asset_21700000', 'name' => 'Equipos', 'expense_account_code' => '21700000', 'is_active' => true]);
        $this->patch(self::URL.'/'.$asset->id, ['name' => 'Ordenadores', 'expense_account_code' => '21700000'])->assertSessionHasNoErrors();
        $this->assertSame('Ordenadores', $asset->fresh()->name);
    }

    public function test_wrong_data_and_users_without_permission_are_rejected(): void
    {
        $this->finance();
        $count = ExpenseCategory::count();
        $accounts = LedgerAccount::count();
        $this->post(self::URL, ['name' => 'Sin cuenta'])->assertSessionHasErrors('expense_account_code');
        $this->post(self::URL, ['name' => 'Grupo', 'expense_account_code' => '629'])->assertSessionHasErrors('expense_account_code');
        $this->post(self::URL, ['name' => 'Ingreso', 'expense_account_code' => '70000000'])->assertSessionHasErrors('expense_account_code');
        $this->post(self::URL, ['name' => 'Cliente', 'parent_code' => '430'])->assertSessionHasErrors('parent_code');
        $this->post(self::URL, ['name' => 'Ocho', 'parent_code' => '62900000'])->assertSessionHasErrors('parent_code');
        ExpenseCategory::create(['code' => 'x', 'name' => 'Peajes', 'expense_account_code' => '62900000', 'is_active' => true]);
        $this->post(self::URL, ['name' => 'PEAJES', 'expense_account_code' => '62900000'])->assertSessionHasErrors('name');
        $this->actingAs(User::factory()->create(['role' => 'technician']))->post(self::URL, ['name' => 'Nueva', 'expense_account_code' => '62900000'])->assertForbidden();
        $this->assertSame([$count + 1, $accounts], [ExpenseCategory::count(), LedgerAccount::count()]);
    }

    public function test_the_wrong_codes_are_corrected_keeping_the_posted_entries(): void
    {
        $user = $this->finance();
        $migration = require database_path('migrations/2026_12_23_200000_number_vehicle_accounts_from_the_end.php');
        $migration->down();
        $id = LedgerAccount::where('code', '62810000')->value('id');
        $entry = app(JournalPoster::class)->post(now()->toDateString(), 'Gasóleo', [['account_code' => '62810000', 'debit' => '10.00', 'credit' => '0.00'], ['account_code' => '57200000', 'debit' => '0.00', 'credit' => '10.00']], $user->id);
        $entries = DB::table('journal_entries')->count();
        $migration->up();
        $migration->up();

        $this->assertSame('62800001', LedgerAccount::whereKey($id)->value('code'));
        $this->assertSame(['62800001', '57200000'], $entry->lines()->orderBy('id')->get()->map(fn ($line) => $line->account->code)->all());
        $this->assertSame($entries, DB::table('journal_entries')->count());
        $this->assertSame(['62800001', '62900001'], ExpenseCategory::whereIn('code', ['fuel', 'travel'])->orderBy('code')->pluck('expense_account_code')->all());
        $this->assertFalse(LedgerAccount::whereIn('code', ['62810000', '62910000'])->exists());
    }
}
