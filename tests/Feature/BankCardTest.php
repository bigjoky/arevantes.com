<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\BankCardImport;
use App\Models\BankCardMovement;
use App\Models\BankFinancialProduct;
use App\Models\BankTransaction;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use App\Models\PermissionProfile;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Services\Accounting\SupplierPaymentSourceResolver;
use App\Services\Banking\CardIdentifier;
use App\Services\Banking\ControlledReconciliation;
use App\Services\Finance\FinanceWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class BankCardTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private BankAccount $bank;

    private BankAccount $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-08-20 10:00:00');
        $this->user = User::factory()->create(['role' => 'admin']);
        $this->bank = $this->account('Principal', '57200001');
        $this->other = $this->account('Secundaria', '57200002');
        $this->actingAs($this->user);
    }

    private function account(string $name, string $code): BankAccount
    {
        $ledger = LedgerAccount::firstOrCreate(['code' => $code], ['name' => $name, 'type' => 'asset', 'level' => 8, 'is_postable' => true, 'is_active' => true, 'source' => 'custom']);

        return BankAccount::create(['name' => $name, 'currency' => 'EUR', 'opening_balance' => 0, 'is_active' => true, 'ledger_account_id' => $ledger->id]);
    }

    private function debit(string $digits = '1234', ?BankAccount $bank = null): BankFinancialProduct
    {
        $this->post('/banking/products', ['type' => 'debit_card', 'name' => 'Débito '.$digits, 'bank_account_id' => ($bank ?? $this->bank)->id, 'identifier_last_four' => $digits, 'is_active' => 1])->assertSessionHasNoErrors()->assertRedirect();

        return BankFinancialProduct::where('name', 'Débito '.$digits)->firstOrFail();
    }

    private function credit(string $name = 'Visa'): BankFinancialProduct
    {
        return BankFinancialProduct::create(['bank_account_id' => $this->bank->id, 'name' => $name, 'type' => 'credit_card', 'credit_limit' => 1000, 'used_amount' => 0, 'currency' => 'EUR', 'identifier_last_four' => '9876', 'ledger_account_id' => LedgerAccount::where('code', '52010000')->value('id'), 'is_active' => true]);
    }

    private function expense(float $amount = 40, string $date = '2026-08-10'): Expense
    {
        $this->post('/expenses', ['expense_category_id' => ExpenseCategory::firstOrFail()->id, 'supplier_id' => 'none', 'type' => 'receipt', 'merchant_name' => 'Ferretería SYN', 'expense_date' => $date, 'subtotal' => $amount, 'tax_amount' => 0])->assertSessionHasNoErrors();

        return Expense::latest('id')->firstOrFail();
    }

    private function pay(BankFinancialProduct $card, float $amount = 40, string $date = '2026-08-10'): SupplierPayment
    {
        $expense = $this->expense($amount, $date);
        $this->post("/expenses/{$expense->id}/payments", ['paid_at' => $date, 'amount' => $amount, 'method' => 'card', 'funding_source_type' => 'card', 'funding_source_id' => $card->id])->assertSessionHasNoErrors();

        return $expense->payments()->firstOrFail();
    }

    private function movement(string $description, float $amount = -40, ?BankAccount $bank = null, string $date = '2026-08-11'): BankTransaction
    {
        return ($bank ?? $this->bank)->transactions()->create(['booked_on' => $date, 'amount' => $amount, 'currency' => 'EUR', 'description' => $description, 'import_hash' => hash('sha256', Str::random()), 'status' => 'pending']);
    }

    private function import(BankFinancialProduct $card, string $rows, string $sign = 'negative', string $suffix = ''): TestResponse
    {
        return $this->post("/banking/cards/{$card->id}/import".$suffix, ['statement' => UploadedFile::fake()->createWithContent('tarjeta.csv', "Fecha;Comercio;Importe\n".$rows), 'purchase_sign' => $sign]);
    }

    private function statement(BankFinancialProduct $card, string $month = '2026-08'): array
    {
        return $this->get("/banking?tab=cards&card={$card->id}&month={$month}")->assertOk()->viewData('page')['props']['cardStatement'];
    }

    private function link(BankTransaction $bank, SupplierPayment $payment): TestResponse
    {
        return $this->post("/banking/transactions/{$bank->id}/reconcile", ['payment' => 'supplier:'.$payment->id, 'allocated_amount' => $payment->amount, 'account_id' => $bank->bank_account_id, 'revision' => app(ControlledReconciliation::class)->revision($bank->fresh()), 'operation_key' => (string) Str::uuid(), 'reason' => 'Compra con tarjeta', 'confirmed' => 1]);
    }

    public function test_a_debit_card_pays_from_its_bank_account_and_is_reconciled_there(): void
    {
        $card = $this->debit();
        $this->assertNull($card->ledger_account_id);
        $this->assertStringContainsString('Débito', collect(app(SupplierPaymentSourceResolver::class)->options()['cards'])->firstWhere('id', $card->id)['label']);

        $payment = $this->pay($card);
        $this->assertSame($this->bank->ledger_account_id, $payment->ledger_account_id);
        $this->assertSame('40.00', $payment->accountingEntry->lines->firstWhere('ledger_account_id', $this->bank->ledger_account_id)->credit);
        $pending = app(FinanceWorkspace::class)->unmatchedPayments()->get()->firstWhere('id', $payment->id);
        $this->assertEquals([$this->bank->id, 'Principal'], [$pending->bank_account_id, $pending->account]);

        $named = $this->movement('COMPRA TARJ. 5402XXXXXXXX1234 FERRETERIA');
        $row = collect($this->get('/banking?tab=movements&account='.$this->bank->id)->assertOk()->viewData('page')['props']['transactions']['data'])->firstWhere('id', $named->id);
        $this->assertSame($card->id, $row['card']['id']);
        $this->assertContains('same_card', $row['reconciliation_details']['suggestions'][0]['signals']);
        $this->assertContains('same_account', $row['reconciliation_details']['suggestions'][0]['signals']);

        // The same purchase cannot be linked to another bank account.
        $this->link($this->movement('COMPRA', -40, $this->other), $payment)->assertSessionHasErrors('reconciliation');
        $entries = JournalEntry::count();
        $this->link($named, $payment)->assertSessionHasNoErrors();
        $this->assertSame('reconciled', $named->fresh()->status);
        $this->assertSame($entries, JournalEntry::count());

        $statement = $this->statement($card);
        $this->assertSame([['bank-'.$named->id, 'matched']], array_map(fn ($line) => [$line['key'], $line['status']], $statement['rows']));
    }

    public function test_a_card_with_payments_keeps_its_type_and_debit_account(): void
    {
        $card = $this->debit();
        $data = ['name' => 'Nombre nuevo', 'identifier_last_four' => '1234', 'is_active' => 1];
        $this->patch("/banking/products/{$card->id}", [...$data, 'type' => 'debit_card', 'bank_account_id' => $this->other->id])->assertSessionHasNoErrors();
        $this->pay($card->fresh());
        $this->patch("/banking/products/{$card->id}", [...$data, 'type' => 'debit_card', 'bank_account_id' => $this->bank->id])->assertSessionHasErrors('bank_account_id');
        $this->patch("/banking/products/{$card->id}", [...$data, 'type' => 'credit_card', 'bank_account_id' => $this->other->id, 'ledger_account_id' => LedgerAccount::where('code', '52010000')->value('id'), 'currency' => 'EUR', 'credit_limit' => 100, 'used_amount' => 0])->assertSessionHasErrors('type');
        $this->patch("/banking/products/{$card->id}", [...$data, 'type' => 'debit_card', 'bank_account_id' => $this->other->id, 'is_active' => 0])->assertSessionHasNoErrors();
        $this->assertFalse($card->fresh()->is_active);
    }

    public function test_the_card_is_only_identified_when_the_bank_names_it(): void
    {
        $cards = collect([$this->debit(), $this->debit('5678')]);
        $identify = fn (string $text) => app(CardIdentifier::class)->identify($this->movement($text), $cards)?->identifier_last_four;
        $this->assertSame('1234', $identify('Concept 12/040 COMPRA TARJ. 5402XXXXXXXX1234 BAR'));
        $this->assertSame('5678', $identify('PAGO CON TARJETA 5678 GASOLINERA'));
        $this->assertSame('5678', $identify('TARJETA 5402 1111 2222 5678 PEAJE'));
        $this->assertNull($identify('TRANSFERENCIA FACTURA 1234'));
        $this->assertNull($identify('RECIBO TARJETA 91234'));
        $this->assertNull($identify('RECOBRO DEUDA VENCIDA DE TARJETA DE CREDITO'));
        $this->assertNull(app(CardIdentifier::class)->identify($this->movement('TARJETA 1234', -1, $this->other), $cards));
        $this->assertNull(app(CardIdentifier::class)->identify($this->movement('TARJETA 1234'), $cards->push($this->debit()->forceFill(['id' => 999]))));
    }

    public function test_a_credit_card_statement_is_imported_once_and_can_be_undone(): void
    {
        $card = $this->credit();
        // Two equal purchases on one day are two purchases.
        $rows = "10/08/2026;PEAJE;3,50\n10/08/2026;PEAJE;3,50\n12/08/2026;DEVOLUCION;-5,00\n";
        $this->import($card, $rows, 'positive', '/preview')->assertOk()->assertJson(['created' => 3, 'duplicates' => 0])->assertJsonPath('rows.0.amount', '-3.50')->assertJsonPath('rows.2.amount', '5.00');
        $this->assertSame(0, BankCardMovement::count());
        $this->import($card, $rows, 'positive')->assertSessionHasNoErrors();
        $this->import($card, $rows."13/08/2026;HOTEL;80,00\n", 'positive')->assertSessionHasNoErrors();
        $this->import($card, $rows, 'positive')->assertSessionHasErrors('statement');
        $this->assertSame([3, 1], BankCardImport::orderBy('id')->pluck('created_movements')->all());

        $statement = $this->statement($card);
        $this->assertEquals(['purchases' => 87, 'refunds' => 5, 'pending' => 4, 'missing' => 0], $statement['totals']);
        $this->assertSame([], $this->statement($card, '2026-07')['rows']);

        [$first, $second] = BankCardImport::orderBy('id')->get()->all();
        $this->post('/banking/card-movements/'.$second->movements()->value('id').'/dismiss', ['reason' => 'Prueba de descarte'])->assertSessionHasNoErrors();
        $this->delete("/banking/card-imports/{$second->id}", ['reason' => 'Tarjeta equivocada'])->assertSessionHasErrors('reason');
        $this->delete("/banking/card-imports/{$first->id}", ['reason' => 'Tarjeta equivocada'])->assertSessionHasNoErrors();
        $this->assertSame(1, BankCardMovement::count());
        $this->import($card, $rows, 'positive')->assertSessionHasNoErrors();
        $this->assertSame(4, BankCardMovement::count());

        $this->import($this->debit(), $rows)->assertSessionHasErrors('statement');
    }

    public function test_a_credit_purchase_is_linked_to_its_payment_and_never_to_the_bank_account(): void
    {
        $card = $this->credit();
        $payment = $this->pay($card);
        $this->assertNull(app(FinanceWorkspace::class)->unmatchedPayments()->get()->firstWhere('id', $payment->id));
        $this->assertSame('missing', $this->statement($card)['rows'][0]['status']);
        $bank = $this->movement('COMPRA');
        $this->assertSame([], $this->get('/banking?tab=movements&account='.$this->bank->id)->viewData('page')['props']['transactions']['data'][0]['candidates']);
        $this->link($bank, $payment)->assertSessionHasErrors('reconciliation');

        $this->import($card, "11/08/2026;FERRETERIA;-40,00\n12/08/2026;OTRA;-41,00\n")->assertSessionHasNoErrors();
        [$movement, $different] = BankCardMovement::orderBy('booked_on')->get()->all();
        $rows = collect($this->statement($card)['rows'])->keyBy('movement_id');
        $this->assertSame($payment->id, $rows[$movement->id]['payments'][0]['id']);
        $this->assertSame([], $rows[$different->id]['payments']);

        $this->post("/banking/card-movements/{$different->id}/match", ['payment' => $payment->id])->assertSessionHasErrors('payment');
        $entries = JournalEntry::count();
        $this->post("/banking/card-movements/{$movement->id}/match", ['payment' => $payment->id])->assertSessionHasNoErrors();
        $this->post("/banking/card-movements/{$movement->id}/match", ['payment' => $payment->id])->assertSessionHasErrors('movement');
        $this->assertSame($entries, JournalEntry::count());
        $this->assertSame(0, $this->statement($card)['totals']['missing']);

        $expense = $payment->expense;
        $this->post("/expenses/{$expense->id}/payments/{$payment->id}/cancel", ['reason' => 'Pago duplicado por error'])->assertSessionHasErrors('reason');
        $this->post("/banking/card-movements/{$movement->id}/undo", ['reason' => 'Vínculo equivocado'])->assertSessionHasNoErrors();
        $this->assertSame(['pending', null], [$movement->fresh()->status, $movement->fresh()->supplier_payment_id]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'card_movement_reopened', 'auditable_id' => $movement->id]);
    }

    public function test_a_purchase_without_document_is_posted_against_the_card_debt_and_can_be_repeated_after_undoing(): void
    {
        $card = $this->credit();
        $this->import($card, "11/08/2026;PEAJE;-12,30\n12/08/2026;ABONO;2,30\n")->assertSessionHasNoErrors();
        [$movement, $refund] = BankCardMovement::orderBy('booked_on')->get()->all();
        // The bill is posted from the bank account.
        $this->post("/banking/card-movements/{$movement->id}/post", ['account_code' => '57200001'])->assertSessionHasErrors('account_code');
        $this->post("/banking/card-movements/{$movement->id}/post", ['account_code' => '52010000'])->assertSessionHasErrors('account_code');

        $debt = fn () => round((float) $card->ledgerAccount->lines()->sum('credit') - (float) $card->ledgerAccount->lines()->sum('debit'), 2);
        $this->post("/banking/card-movements/{$movement->id}/post", ['account_code' => '62900000'])->assertSessionHasNoErrors();
        $this->assertSame(12.3, $debt());
        $this->post("/banking/card-movements/{$refund->id}/post", ['account_code' => '62900000'])->assertSessionHasNoErrors();
        $this->assertSame(10.0, $debt());
        $this->post("/banking/card-movements/{$movement->id}/undo", ['reason' => 'Cuenta equivocada'])->assertSessionHasNoErrors();
        $this->assertSame(-2.3, $debt());
        $this->post("/banking/card-movements/{$movement->id}/post", ['account_code' => '62900000'])->assertSessionHasNoErrors();
        $this->assertSame(10.0, $debt());
        $this->assertSame('accounted', $movement->fresh()->status);

        $bill = $this->movement('ADEUDO MENSUAL DE TARJETA', -10);
        $this->post("/banking/transactions/{$bill->id}/post", ['counterpart_account' => '52010000'])->assertSessionHasNoErrors();
        $this->assertSame(0.0, $debt());
        $this->assertEquals([-10], array_column($this->statement($card)['bills'], 'amount'));
    }

    public function test_unpaid_documents_are_offered_and_permissions_are_kept(): void
    {
        $card = $this->credit();
        $expense = $this->expense(55);
        $this->import($card, "11/08/2026;FERRETERIA;-55,00\n")->assertSessionHasNoErrors();
        $movement = BankCardMovement::firstOrFail();
        $this->assertSame('/expenses/'.$expense->id, $this->statement($card)['rows'][0]['documents'][0]['href']);

        $finance = User::factory()->create(['role' => 'commercial', 'permission_profile_id' => PermissionProfile::where('slug', 'finance')->firstOrFail()->id]);
        $this->actingAs($finance)->post("/banking/card-movements/{$movement->id}/match", ['payment' => $this->paymentId($expense, $card)])->assertForbidden();
        $commercial = User::factory()->create(['role' => 'commercial']);
        foreach (['match', 'post', 'dismiss', 'undo'] as $action) {
            $this->actingAs($commercial)->post("/banking/card-movements/{$movement->id}/{$action}", ['payment' => 1, 'account_code' => '62900000', 'reason' => 'Sin permiso'])->assertForbidden();
        }
        $this->actingAs($commercial)->post("/banking/cards/{$card->id}/import")->assertForbidden();
        $this->assertSame('pending', $movement->fresh()->status);
    }

    private function paymentId(Expense $expense, BankFinancialProduct $card): int
    {
        return $expense->payments()->create(['created_by' => $this->user->id, 'paid_at' => '2026-08-11', 'amount' => 55, 'method' => 'card', 'funding_source_type' => 'card', 'funding_source_id' => $card->id, 'ledger_account_id' => $card->ledger_account_id])->id;
    }
}
