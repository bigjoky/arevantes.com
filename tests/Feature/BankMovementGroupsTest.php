<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\BankFinancialProduct;
use App\Models\BankReconciliationRule;
use App\Models\BankTransaction;
use App\Models\BankTransactionPosting;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\LedgerAccount;
use App\Models\SupplierPayment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class BankMovementGroupsTest extends TestCase
{
    use RefreshDatabase;

    private BankAccount $account;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->account = BankAccount::create(['name' => 'Principal', 'currency' => 'EUR', 'opening_balance' => 0, 'is_active' => true]);
        $this->user = User::factory()->create(['role' => 'admin']);
    }

    private function movement(string $description, float $amount, string $date = '2026-08-10'): BankTransaction
    {
        return $this->account->transactions()->create(['booked_on' => $date, 'amount' => $amount, 'currency' => 'EUR', 'description' => $description, 'import_hash' => hash('sha256', Str::random()), 'status' => 'pending']);
    }

    private function pendingGroups(): array
    {
        return $this->actingAs($this->user)->getJson('/banking/accounts/'.$this->account->id.'/movement-groups')->assertOk()->json('groups');
    }

    public function test_movements_the_bank_identifies_are_grouped_with_a_proposed_account(): void
    {
        foreach ([1, 2, 3] as $day) {
            $this->movement('Concept 15/321 ADEUDO DE CUOTA DE LA SEGURIDAD SOCIAL', -88.56, '2026-08-0'.$day);
        }
        $this->movement('Concept 15/317 PAGO DE NOMINAS POR SU CUENTA', -900);
        $this->movement('Concept 99/720 RECOBRO DEUDA VENCIDA DE TARJETA DE CREDITO', -30);
        $this->movement('Concept 98/203 ANULACION RECOBRO DE DEUDA VENCIDA', 30);
        // Each transfer and direct debit is different, and resolved movements are done.
        $this->movement('Concept 04/007', -500);
        $this->movement('Concept 03/136', -45);
        $this->movement('Concept 15/317 PAGO DE NOMINAS POR SU CUENTA', -1)->update(['status' => 'accounted']);
        $card = LedgerAccount::where('code', '52010000')->firstOrFail();
        BankFinancialProduct::create(['bank_account_id' => $this->account->id, 'name' => 'Visa', 'type' => 'credit_card', 'credit_limit' => 1000, 'currency' => 'EUR', 'ledger_account_id' => $card->id, 'is_active' => true]);

        $groups = collect($this->pendingGroups())->keyBy('key');
        $this->assertSame(['15/317-', '15/321-', '98/203+', '99/720-'], $groups->keys()->sort()->values()->all());
        $this->assertSame(['47600000', 3, -265.68], [$groups['15/321-']['account_code'], $groups['15/321-']['count'], $groups['15/321-']['total']]);
        $this->assertSame(['46500000', 1], [$groups['15/317-']['account_code'], $groups['15/317-']['count']]);
        $this->assertSame('52010000', $groups['99/720-']['account_code']);
        $this->assertSame('52010000', $groups['98/203+']['account_code']);

        // A second card on another account: the person has to choose.
        $other = LedgerAccount::create(['code' => '52010009', 'name' => 'Otra tarjeta', 'type' => 'liability', 'level' => 8, 'is_postable' => true, 'is_active' => true, 'source' => 'custom']);
        BankFinancialProduct::create(['bank_account_id' => $this->account->id, 'name' => 'Otra', 'type' => 'credit_card', 'credit_limit' => 1000, 'currency' => 'EUR', 'ledger_account_id' => $other->id, 'is_active' => true]);
        $this->assertNull(collect($this->pendingGroups())->firstWhere('key', '99/720-')['account_code']);
    }

    public function test_what_may_already_be_registered_is_flagged_and_rules_take_precedence(): void
    {
        $this->movement('Concept 17/313 LIQUIDACION DE INTERESES-COMISIONES-GASTOS', -20.54);
        $this->movement('Concept 17/313 LIQUIDACION DE INTERESES-COMISIONES-GASTOS', -71.23);
        // Already paid, so only its payment can match the movement.
        $expense = Expense::create(['number' => 'EXP-GROUPS-1', 'expense_category_id' => ExpenseCategory::firstOrFail()->id, 'type' => 'receipt', 'merchant_name' => 'Banco', 'expense_date' => '2026-08-12', 'subtotal' => 20.54, 'tax_amount' => 0, 'amount' => 20.54, 'paid_amount' => 20.54, 'status' => 'paid']);
        SupplierPayment::create(['expense_id' => $expense->id, 'paid_at' => '2026-08-12', 'amount' => 20.54, 'method' => 'bank_transfer', 'created_by' => $this->user->id]);
        $this->assertSame([true, false], array_column($this->pendingGroups()[0]['movements'], 'registered'));

        BankReconciliationRule::create(['bank_account_id' => $this->account->id, 'name' => 'Comisiones', 'priority' => 1, 'field' => 'description', 'operator' => 'contains', 'pattern' => 'LIQUIDACION DE INTERESES', 'direction' => 'any', 'ledger_account_id' => LedgerAccount::where('code', '62600000')->value('id'), 'confidence' => 100, 'is_active' => true, 'current_version' => 1, 'created_by' => $this->user->id]);
        $this->assertSame([], $this->pendingGroups());
    }

    public function test_a_group_is_posted_together_and_leaves_the_list(): void
    {
        $ids = [$this->movement('Concept 15/321 CUOTA', -88.56)->id, $this->movement('Concept 15/321 CUOTA', -299.57)->id];
        $group = $this->pendingGroups()[0];
        $this->assertSame($ids, array_column($group['movements'], 'id'));
        $this->post('/banking/accounts/'.$this->account->id.'/transactions/bulk-post', ['transaction_ids' => $ids, 'account_code' => $group['account_code']])->assertSessionHasNoErrors();
        $this->assertSame(2, BankTransactionPosting::count());
        $this->assertSame([], $this->pendingGroups());

        $this->actingAs(User::factory()->create(['role' => 'technician']))->getJson('/banking/accounts/'.$this->account->id.'/movement-groups')->assertForbidden();
    }
}
