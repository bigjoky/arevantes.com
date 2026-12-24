<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\BankCardImport;
use App\Models\BankCardMovement;
use App\Models\BankFinancialProduct;
use App\Models\BankTransaction;
use App\Models\BankTransactionPosting;
use App\Models\LedgerAccount;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Services\Banking\CardSettlementSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\EconomicFixture;
use Tests\TestCase;

class CardBillSplitTest extends TestCase
{
    use RefreshDatabase;

    private BankAccount $bank;

    private BankFinancialProduct $facility;

    private BankFinancialProduct $first;

    private BankFinancialProduct $second;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-08-20 10:00:00');
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->bank = BankAccount::create(['name' => 'Principal', 'currency' => 'EUR', 'opening_balance' => 0, 'is_active' => true, 'ledger_account_id' => $this->ledger('57200001', 'asset')->id]);
        $this->facility = $this->product('credit_facility', 'Límite común', null, ['billing_day' => 31, 'payment_day' => 5]);
        $this->first = $this->product('credit_card', 'Visa A', '52010556', ['shared_credit_facility_id' => $this->facility->id, 'identifier_last_four' => '1556']);
        $this->second = $this->product('credit_card', 'Visa B', '52010598', ['shared_credit_facility_id' => $this->facility->id, 'identifier_last_four' => '1598']);
    }

    private function ledger(string $code, string $type = 'liability'): LedgerAccount
    {
        return LedgerAccount::firstOrCreate(['code' => $code], ['name' => 'Cuenta '.$code, 'type' => $type, 'level' => 8, 'is_postable' => true, 'is_active' => true, 'source' => 'custom']);
    }

    private function product(string $type, string $name, ?string $code, array $data = []): BankFinancialProduct
    {
        return BankFinancialProduct::create(['bank_account_id' => $this->bank->id, 'type' => $type, 'name' => $name, 'currency' => 'EUR', 'credit_limit' => 4800, 'used_amount' => 0, 'is_active' => true, 'ledger_account_id' => $code ? $this->ledger($code)->id : null, ...$data]);
    }

    private function purchase(BankFinancialProduct $card, float $amount, string $date, string $status = 'pending'): void
    {
        $import = BankCardImport::firstOrCreate(['bank_financial_product_id' => $card->id], ['filename' => 'tarjeta.csv', 'file_hash' => hash('sha256', (string) $card->id), 'created_movements' => 1, 'duplicate_movements' => 0]);
        BankCardMovement::create(['bank_financial_product_id' => $card->id, 'bank_card_import_id' => $import->id, 'booked_on' => $date, 'amount' => -$amount, 'currency' => 'EUR', 'description' => 'Compra', 'import_hash' => hash('sha256', Str::random()), 'status' => $status]);
    }

    private function payment(BankFinancialProduct $card, float $amount, string $date): void
    {
        $invoice = EconomicFixture::purchase(['supplier_id' => EconomicFixture::supplier(['legal_name' => 'SYN '.Str::random(6), 'country' => 'ES'])->id, 'supplier_snapshot' => [], 'issue_date' => $date, 'subtotal' => $amount, 'tax_amount' => 0, 'type' => 'supplier_invoice', 'number' => 'SYN-'.Str::random(8), 'supplier_number' => Str::random(8), 'status' => 'paid', 'amount' => $amount, 'paid_amount' => $amount]);
        SupplierPayment::create(['purchase_document_id' => $invoice->id, 'paid_at' => $date, 'amount' => $amount, 'method' => 'card', 'funding_source_type' => 'card', 'funding_source_id' => $card->id]);
    }

    private function bill(float $amount, string $date = '2026-08-05', string $description = 'Concept 03/120', string $reference = '0000000000 ADEUDO MENSU AL DE TARJETA'): BankTransaction
    {
        return $this->bank->transactions()->create(['booked_on' => $date, 'amount' => $amount, 'currency' => 'EUR', 'description' => $description, 'reference' => $reference, 'import_hash' => hash('sha256', Str::random()), 'status' => 'pending']);
    }

    private function proposal(BankTransaction $bill): ?array
    {
        return $this->getJson("/banking/transactions/{$bill->id}/card-bill")->assertOk()->json('proposal');
    }

    /** @return list<array{string, string}> */
    private function lines(array $proposal): array
    {
        return array_map(fn (array $line) => [$line['code'], $line['amount']], $proposal['allocations']);
    }

    public function test_the_bill_is_split_by_the_purchases_of_its_period_and_posted_only_when_confirmed(): void
    {
        $this->purchase($this->first, 73.74, '2026-07-01');
        $this->purchase($this->second, 60, '2026-07-31');
        $this->purchase($this->first, 500, '2026-06-30');
        $this->purchase($this->second, 500, '2026-08-01');
        $this->purchase($this->first, 500, '2026-07-10', 'dismissed');
        // With a statement, a registered payment is one of its lines and must not count twice.
        $this->payment($this->first, 73.74, '2026-07-01');
        $bill = $this->bill(-133.74);

        $proposal = $this->proposal($bill);
        $this->assertSame(['2026-07-01', '2026-07-31', true], [$proposal['from'], $proposal['to'], $proposal['exact']]);
        $this->assertSame([['52010556', '73.74'], ['52010598', '60.00']], $this->lines($proposal));
        $this->assertSame(['statement', 'statement'], array_column($proposal['cards'], 'source'));
        $this->assertSame(0, BankTransactionPosting::count());
        $this->assertSame('pending', $bill->fresh()->status);

        $this->post("/banking/transactions/{$bill->id}/post", ['allocations' => array_map(fn (array $line) => ['account_code' => $line['code'], 'amount' => $line['amount']], $proposal['allocations'])])->assertSessionHasNoErrors();
        $debits = BankTransactionPosting::firstOrFail()->journalEntry->lines()->with('account')->get()->where('debit', '>', 0)->mapWithKeys(fn ($line) => [$line->account->code => $line->debit])->all();
        $this->assertSame(['52010556' => '73.74', '52010598' => '60.00'], $debits);

        // The shared limit shows the whole bill, and each card its own part.
        $bills = fn (BankFinancialProduct $card) => array_column($this->get("/banking?tab=cards&card={$card->id}&month=2026-08")->assertOk()->viewData('page')['props']['cardStatement']['bills'], 'amount');
        $this->assertEquals([-133.74], $bills($this->facility));
        $this->assertEquals([-73.74], $bills($this->first));
    }

    public function test_registered_payments_stand_in_for_a_missing_statement_and_the_difference_is_not_invented(): void
    {
        $this->payment($this->first, 100, '2026-07-15');
        $proposal = $this->proposal($this->bill(-150));

        $this->assertFalse($proposal['exact']);
        $this->assertEquals([100, 50], [$proposal['explained'], $proposal['difference']]);
        $this->assertSame(['payments', 'none'], array_column($proposal['cards'], 'source'));
        $this->assertSame([['52010556', '100.00'], ['52010598', '']], $this->lines($proposal));

        // Once it is exact, a card without purchases gets no line.
        $this->assertSame([['52010556', '100.00']], $this->lines($this->proposal($this->bill(-100))));
        $this->assertEquals(-20, $this->proposal($this->bill(-80))['difference']);
    }

    public function test_refunds_reduce_the_part_of_a_card_but_never_become_a_negative_line(): void
    {
        $this->purchase($this->first, 100, '2026-07-10');
        $this->purchase($this->first, -30, '2026-07-12');
        $this->purchase($this->second, 20, '2026-07-12');
        $this->assertSame([['52010556', '70.00'], ['52010598', '20.00']], $this->lines($this->proposal($this->bill(-90))));

        $this->purchase($this->second, -30, '2026-07-13');
        $proposal = $this->proposal($this->bill(-60));
        $this->assertEquals(0, $proposal['difference']);
        $this->assertFalse($proposal['exact']);
        $this->assertSame([['52010556', '70.00'], ['52010598', '']], $this->lines($proposal));
    }

    public function test_an_unpaid_bill_collected_in_parts_discounts_what_was_already_charged(): void
    {
        $this->purchase($this->first, 100, '2026-07-10');
        $this->purchase($this->second, 50, '2026-07-12');
        $part = $this->bill(-100);
        $this->post("/banking/transactions/{$part->id}/post", ['allocations' => [['account_code' => '52010556', 'amount' => 60], ['account_code' => '52010598', 'amount' => 40]]])->assertSessionHasNoErrors();

        $rest = $this->proposal($this->bill(-50, '2026-08-12', 'Concept 99/720 RECOBRO DEUDA VENCIDA DE TARJETA DE CREDITO', ''));
        $this->assertTrue($rest['exact']);
        $this->assertEquals(100, $rest['already_charged']);
        $this->assertSame([['52010556', '40.00'], ['52010598', '10.00']], $this->lines($rest));

        // Undoing the first charge makes its purchases pending again.
        $this->post('/banking/postings/'.BankTransactionPosting::firstOrFail()->id.'/reverse')->assertSessionHasNoErrors();
        $this->assertSame([['52010556', '100.00'], ['52010598', '50.00']], $this->lines($this->proposal($part)));
    }

    public function test_cards_on_the_same_account_share_one_line(): void
    {
        $this->second->update(['ledger_account_id' => $this->first->ledger_account_id]);
        $this->purchase($this->first, 100, '2026-07-10');
        $this->purchase($this->second, 50, '2026-07-12');
        $this->assertSame([['52010556', '150.00']], $this->lines($this->proposal($this->bill(-150))));
    }

    public function test_it_is_only_offered_for_card_bills_and_to_who_can_post_them(): void
    {
        $offered = [
            $this->bill(-10)->id => true,
            $this->bill(-10, '2026-08-05', 'RECIBO TARJETA VISA JULIO', '')->id => true,
            $this->bill(-10, '2026-08-05', 'Concept 12/040 COM. POR EMISIÓN Y MANT.DE UNA TARJETA DE CREDITO', '')->id => false,
            $this->bill(-10, '2026-08-05', 'COMPRA TARJ. 5402XXXXXXXX1234', '')->id => false,
            $this->bill(10)->id => false,
        ];
        $rows = collect($this->get('/banking?tab=movements&account='.$this->bank->id)->assertOk()->viewData('page')['props']['transactions']['data']);
        $this->assertEquals($offered, $rows->pluck('card_bill', 'id')->all());

        $bill = $this->bill(-10);
        $this->first->update(['shared_credit_facility_id' => null]);
        $this->second->update(['shared_credit_facility_id' => null]);
        $this->assertNull($this->proposal($bill));

        $this->actingAs(User::factory()->create(['role' => 'technician']))->getJson("/banking/transactions/{$bill->id}/card-bill")->assertForbidden();
    }

    #[DataProvider('charges')]
    public function test_the_period_is_the_closing_before_the_payment_day(string $booked, int $closing, int $payment, string $from, string $to): void
    {
        $period = app(CardSettlementSchedule::class)->charged(new BankFinancialProduct(['billing_day' => $closing, 'payment_day' => $payment]), CarbonImmutable::parse($booked));
        $this->assertSame([$from, $to], [$period['from']->toDateString(), $period['closingOn']->toDateString()]);
    }

    public static function charges(): array
    {
        return [
            'on its day' => ['2026-05-05', 31, 5, '2026-04-01', '2026-04-30'],
            'a little early' => ['2026-07-03', 31, 5, '2026-06-01', '2026-06-30'],
            'late' => ['2026-04-16', 31, 5, '2026-03-01', '2026-03-31'],
            'across the year' => ['2026-01-07', 31, 5, '2025-12-01', '2025-12-31'],
            'early in the previous month' => ['2026-02-27', 31, 1, '2026-02-01', '2026-02-28'],
            'closing in mid month' => ['2026-08-05', 20, 5, '2026-06-21', '2026-07-20'],
        ];
    }
}
