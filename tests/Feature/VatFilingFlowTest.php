<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\CompanyProfile;
use App\Models\DocumentSeries;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FiledTaxDeclaration;
use App\Models\FiscalObligation;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use App\Models\SalesDocument;
use App\Models\TaxReturn;
use App\Models\User;
use App\Services\Accounting\AccountingSynchronizer;
use App\Services\Accounting\ExpenseCorrection;
use App\Services\Finance\FiscalCashEvents;
use App\Services\Tax\CompanyCensus;
use App\Services\Tax\VatCarryForward;
use App\Services\Tax\VatReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\EconomicFixture;
use Tests\TestCase;

/** FISCAL-SIMPLE-06, -07 and -13: one filing record, the VAT carried between quarters and expenses in another currency. */
class VatFilingFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private int $receipts = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['filesystems.private' => 'local']);
        $this->travelTo('2026-12-22');
        foreach ([2026, 2027] as $year) {
            FiscalYear::updateOrCreate(['year' => $year], ['starts_on' => "{$year}-01-01", 'ends_on' => "{$year}-12-31", 'status' => 'open']);
        }
        $next = FiscalYear::where('year', 2027)->sole();
        DocumentSeries::where('document_type', 'journal_entry')->where('fiscal_year_id', FiscalYear::where('year', 2026)->value('id'))->sole()
            ->replicate()->fill(['fiscal_year_id' => $next->id, 'fiscal_year' => 2027, 'next_number' => 1])->save();
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($this->admin);
    }

    private function expense(string $date, float $vat): Expense
    {
        $expense = EconomicFixture::expense(['expense_category_id' => ExpenseCategory::firstOrFail()->id, 'created_by' => $this->admin->id, 'number' => 'EXP-'.uniqid(),
            'type' => 'invoice', 'document_number' => uniqid(), 'issuer_legal_name' => 'Proveedor, S.L.', 'expense_date' => $date, 'subtotal' => round($vat / 0.21, 2),
            'tax_amount' => $vat, 'amount' => round($vat / 0.21, 2) + $vat, 'status' => 'pending']);
        app(AccountingSynchronizer::class)->syncExpense($expense, $this->admin->id);

        return $expense;
    }

    private function invoice(string $date, float $vat): void
    {
        $base = round($vat / 0.21, 2);
        SalesDocument::create(['type' => 'invoice', 'number' => 'F-'.uniqid(), 'status' => 'issued', 'issue_date' => $date, 'issued_at' => now(), 'locked_at' => now(),
            'subtotal' => $base, 'discount_amount' => 0, 'tax_amount' => $vat, 'amount' => $base + $vat, 'paid_amount' => 0,
            'customer_snapshot' => ['company_name' => 'Cliente, S.L.', 'tax_id' => 'B12345674']]);
        app(AccountingSynchronizer::class)->sync($this->admin->id);
    }

    private function file(string $period, array $boxes, array $extra = [])
    {
        $this->receipts++;

        return $this->post('/tax/declarations/filings', ['model' => '303', 'fiscal_year' => 2026, 'period' => $period, 'filing_kind' => 'original',
            'receipt_number' => '303000000000'.$this->receipts, 'csv' => 'CSV'.$this->receipts, 'filed_on' => ['1T' => '2026-04-20', '2T' => '2026-07-20', '3T' => '2026-10-20', '4T' => '2027-01-20'][$period],
            'reason' => 'Presentado en la Sede', 'boxes' => $boxes, 'receipt' => UploadedFile::fake()->createWithContent('justificante.pdf', "%PDF-1.4\n%%EOF\n"), ...$extra]);
    }

    /** @return array<string, float> Debit less credit of each account of the settlement. */
    private function entry(TaxReturn $return): array
    {
        $net = [];
        foreach ($return->fresh()->journalEntry->lines()->with('account')->get() as $line) {
            $code = substr($line->account->code, 0, 4);
            $net[$code] = round(($net[$code] ?? 0) + (float) $line->debit - (float) $line->credit, 2);
        }
        ksort($net);

        return $net;
    }

    public function test_a_negative_first_quarter_reduces_the_second_in_settlement_entry_payment_and_box_71(): void
    {
        $this->expense('2026-02-10', 100);
        $this->invoice('2026-05-12', 210);
        $this->file('1T', ['46' => '-100.00', '71' => '-100.00'])->assertSessionHasNoErrors();
        $first = TaxReturn::where('quarter', 1)->sole();
        $this->assertSame(['filed', 'compensate', 'carried_forward', '-100.00', '100.00'], [$first->status, $first->result_option, $first->settlement_status, $first->due(), $first->carried_out]);
        $this->assertSame(['4700' => 100.0, '4720' => -100.0], $this->entry($first));

        $this->get('/tax?year=2026&quarter=2')->assertInertia(fn (Assert $p) => $p->where('summary.result', 210)
            ->where('settlementPreview.due', '110.00')->where('settlementPreview.carry.applied', '100.00')->where('settlementPreview.ready', true));
        $this->get('/fiscal?year=2026&quarter=2')->assertInertia(fn (Assert $p) => $p->where('quarters.1.result', '110.00')->where('quarters.1.carried', '100.00'));
        $carried = collect($this->get('/tax/declarations?model=303&year=2026&period=2T')->inertiaProps('rows'))->firstWhere('box', '110');
        $this->assertSame(['100.00', 'previous_filing'], [$carried['value'], $carried['origin']]);

        $this->file('2T', ['46' => '210.00', '110' => '100.00', '78' => '100.00', '87' => '0.00', '71' => '110.00'])->assertSessionHasNoErrors();
        $second = TaxReturn::where('quarter', 2)->sole();
        $this->assertSame(['210.00', '110.00', 'payable', 'pending', '0.00'], [$second->result, $second->due(), $second->result_option, $second->settlement_status, $second->carried_out]);
        $this->assertSame(['4700' => -100.0, '4750' => -110.0, '4770' => 210.0], $this->entry($second));
        $this->assertSame('0.00', app(VatCarryForward::class)->into(2026, 3)['amount']);
        $this->get('/fiscal?year=2026&quarter=2')->assertInertia(fn (Assert $p) => $p->where('quarters.1.result', '110.00')
            ->where('filing', ['settlement' => true, 'entry' => true, 'receipt' => true]));

        // The payment leaves the chosen bank account, never more than what is due.
        $bank = BankAccount::create(['name' => 'Banco', 'currency' => 'EUR', 'opening_balance' => 0, 'is_active' => true,
            'ledger_account_id' => LedgerAccount::create(['code' => '57200009', 'name' => 'Banco', 'type' => 'asset', 'parent_code' => '572', 'is_active' => true, 'is_postable' => true])->id]);
        $pay = ['paid_on' => '2026-07-20', 'amount' => '110.00', 'method' => 'direct_debit'];
        $this->post("/tax/returns/{$second->id}/payments", $pay)->assertSessionHasErrors('bank_account_id');
        $this->post("/tax/returns/{$second->id}/payments", [...$pay, 'bank_account_id' => $bank->id, 'amount' => '110.01'])->assertSessionHasErrors('amount');
        $this->post("/tax/returns/{$second->id}/payments", [...$pay, 'bank_account_id' => $bank->id])->assertSessionHasNoErrors();
        $this->assertSame(['settled', $bank->id], [$second->fresh()->settlement_status, $second->payments()->sole()->bank_account_id]);
        $this->assertTrue($second->payments()->sole()->journalEntry->lines()->where('ledger_account_id', $bank->ledger_account_id)->where('credit', 110)->exists());
    }

    public function test_a_receipt_the_books_do_not_explain_protects_the_period_and_leaves_the_entry_pending(): void
    {
        $this->invoice('2026-05-12', 210);
        $this->file('2T', ['46' => '200.00', '71' => '200.00'])->assertSessionHasNoErrors()->assertSessionHas('toast.type', 'warning');
        $return = TaxReturn::sole();
        $this->assertSame(['filed', '200.00', '200.00', null], [$return->status, $return->result, $return->due(), $return->journal_entry_id]);
        $this->get('/tax?year=2026&quarter=2')->assertInertia(fn (Assert $p) => $p->has('settlementIssues', 1));
        $this->post("/tax/returns/{$return->id}/post")->assertSessionHasErrors('settlement');
        $this->assertSame(0, JournalEntry::where('entry_kind', 'tax_settlement')->count());
        $this->assertSame(1, FiledTaxDeclaration::count());
        // The same receipt cannot be recorded twice, and a failure leaves nothing behind.
        $files = count(Storage::disk('local')->allFiles());
        $this->file('2T', ['71' => '200.00'])->assertSessionHasErrors('filing_kind');
        $this->file('3T', ['46' => '1.00'])->assertSessionHasErrors('boxes');
        $this->assertCount($files, Storage::disk('local')->allFiles());
    }

    public function test_the_last_quarter_asks_for_compensation_or_refund_and_only_the_first_passes_to_next_year(): void
    {
        $this->travelTo('2027-01-25');
        $this->expense('2026-11-10', 100);
        $this->file('4T', ['46' => '-100.00', '71' => '-100.00'])->assertSessionHasErrors('negative_result_option');
        $this->file('4T', ['46' => '-100.00', '71' => '-100.00'], ['negative_result_option' => 'refund'])->assertSessionHasNoErrors();
        $return = TaxReturn::sole();
        $this->assertSame(['refund', 'pending_refund', '0.00'], [$return->result_option, $return->settlement_status, $return->carried_out]);
        $this->assertSame(['amount' => '0.00', 'known' => true, 'year' => 2026, 'quarter' => 4], app(VatCarryForward::class)->into(2027, 1));
        $this->assertFalse(app(VatCarryForward::class)->into(2026, 1)['known']);
        $this->post("/tax/returns/{$return->id}/payments", ['paid_on' => '2027-01-25', 'amount' => '100.00', 'method' => 'bank_transfer'])->assertSessionHasNoErrors();
        $this->assertSame('settled', $return->fresh()->settlement_status);
    }

    public function test_an_expense_in_dollars_waits_for_its_rate_and_then_counts_in_euros_everywhere(): void
    {
        $payload = ['expense_category_id' => ExpenseCategory::firstOrFail()->id, 'type' => 'invoice', 'document_number' => 'US-1', 'issuer_legal_name' => 'Vendor Inc', 'issuer_tax_id' => 'B12345674',
            'expense_date' => '2026-11-10', 'currency_code' => 'USD', 'tax_lines' => [['kind' => 'vat', 'taxable_base' => '100.00', 'tax_rate' => 21, 'tax_amount' => '21.00', 'deductible_percent' => 100]]];
        $this->post('/expenses', $payload)->assertSessionHasNoErrors();
        $expense = Expense::sole();
        $this->assertSame(['USD', '121.00'], [$expense->currency_code, $expense->amount]);
        $this->assertSame(0, JournalEntry::count());
        $books = app(VatReport::class)->make(2026, 4);
        $this->assertSame([0, 0.0, true], [$books['received']->count(), $books['summary']['deductibleVat'], $books['accountingCheck']['matches']]);
        $this->get('/fiscal?year=2026&quarter=4')->assertInertia(fn (Assert $p) => $p->where('warnings.foreignExpenses', 1)
            ->where('pending.steps', fn ($steps) => collect($steps)->firstWhere('code', 'received')['count'] === 1));
        $this->post("/expenses/{$expense->id}/payments", ['paid_at' => '2026-11-11', 'amount' => '10', 'method' => 'cash', 'funding_source_type' => 'ledger_account',
            'funding_source_id' => LedgerAccount::where('code', '57000000')->value('id') ?? 1])->assertSessionHasErrors();

        $this->patch("/expenses/{$expense->id}", [...$payload, 'exchange_rate' => '1.25', 'correction_reason' => 'Tipo del día', 'revision' => ExpenseCorrection::revision($expense->fresh())])->assertSessionHasNoErrors();
        $expense->refresh();
        $this->assertSame(['EUR', 'USD', '1.250000', '121.00', '80.00', '16.80', '96.80'], [$expense->currency_code, $expense->original_currency_code, $expense->exchange_rate,
            $expense->original_amount, $expense->subtotal, $expense->tax_amount, $expense->amount]);
        $books = app(VatReport::class)->make(2026, 4);
        $this->assertSame([16.8, true], [$books['summary']['deductibleVat'], $books['accountingCheck']['matches']]);
        $this->assertSame([80.0, 16.8], [$books['received'][0]['base'], $books['received'][0]['vat']]);

        // Entered with its rate from the start, and rounded line by line so the document always adds up.
        $this->post('/expenses', [...$payload, 'document_number' => 'US-2', 'exchange_rate' => '1.0837', 'tax_lines' => [['kind' => 'vat', 'taxable_base' => '33.33', 'tax_rate' => 21, 'tax_amount' => '7.00', 'deductible_percent' => 50],
            ['kind' => 'vat', 'taxable_base' => '10.01', 'tax_rate' => 10, 'tax_amount' => '1.00', 'deductible_percent' => 100]]])->assertSessionHasNoErrors();
        $second = Expense::latest('id')->first()->load('taxLines');
        $this->assertEqualsWithDelta((float) $second->amount, (float) $second->subtotal + (float) $second->tax_amount, 0.001);
        $this->assertEqualsWithDelta((float) $second->subtotal, (float) $second->taxLines->sum('taxable_base'), 0.001);
        $this->assertTrue(app(VatReport::class)->make(2026, 4)['accountingCheck']['matches']);
        $this->assertNotNull(CompanyProfile::first());
    }

    private function census(): void
    {
        $company = CompanyProfile::firstOrFail();
        $company->update(['tax_id' => 'A12345674', 'legal_name' => 'Empresa, S.A.', 'address' => 'Calle 1', 'postal_code' => '28001', 'city' => 'Madrid', 'province' => 'Madrid', 'country' => 'ES']);
        $this->post('/company-fiscal/census', ['year' => 2026, 'revision' => app(CompanyCensus::class)->revision($company->fresh(), 2026), 'action' => 'review',
            'reason' => 'Revisado con la asesoría', 'source_reference' => 'Certificado censal', 'confirmed' => true,
            'settings' => ['model303' => 'yes', 'vat_regime' => 'general', 'periodicity' => 'quarterly', 'territory' => 'common', 'cash_accounting' => 'no',
                'cash_recipient' => 'no', 'prorrata' => 'none', 'redeme' => 'no', 'sii' => 'no']])->assertSessionHasNoErrors();
    }

    public function test_treasury_shows_what_is_left_to_pay_once_the_official_calendar_is_loaded(): void
    {
        $cash = fn () => app(FiscalCashEvents::class)->current()['events'];
        $this->invoice('2026-05-12', 210);
        $this->invoice('2026-08-12', 21);
        $this->file('2T', ['46' => '210.00', '71' => '210.00'])->assertSessionHasNoErrors();
        $this->assertSame([], $cash());
        $this->post('/fiscal/calendario', ['year' => 2026])->assertSessionHasNoErrors();
        // Without a reviewed census nobody has said that the company files the 303.
        $this->assertSame(0, FiscalObligation::count());
        $this->census();
        $this->post('/fiscal/calendario', ['year' => 2026])->assertSessionHasNoErrors();
        $this->post('/fiscal/calendario', ['year' => 2026])->assertSessionHasNoErrors();
        $this->assertSame([['210.00', '2026-07-20', '2T']], array_map(fn ($event) => [$event['amount'], $event['date'], $event['period']], $cash()));

        // From then on each filing is joined to its deadline by itself, and a payment reduces the amount.
        $this->file('3T', ['46' => '21.00', '71' => '21.00'])->assertSessionHasNoErrors();
        $this->assertSame([2, 2], [FiscalObligation::count(), count($cash())]);
        $second = TaxReturn::where('quarter', 2)->sole();
        $this->post("/tax/returns/{$second->id}/payments", ['paid_on' => '2026-07-20', 'amount' => '200.00', 'method' => 'cash'])->assertSessionHasNoErrors();
        $this->assertSame(['10.00', '21.00'], array_column($cash(), 'amount'));

        $this->post('/fiscal/calendario', ['year' => 2031])->assertSessionHasErrors('year');
        $this->get('/fiscal/ajustes?year=2026')->assertInertia(fn (Assert $p) => $p->where('calendar.loaded', true)->where('calendar.available', true));
        $this->actingAs(User::factory()->create(['role' => 'finance']))->post('/fiscal/calendario', ['year' => 2026])->assertForbidden();
    }

    public function test_annual_models_show_their_deadline_or_say_it_is_not_available(): void
    {
        $this->post('/fiscal/calendario', ['year' => 2026]);
        $this->get('/fiscal/modelos?year=2025')->assertInertia(fn (Assert $p) => $p->where('models.0.deadline', '2026-01-30')->where('models.0.check', null)
            ->where('models.1.deadline', null)->where('models.2.deadline', '2026-07-27')->where('models.2.deadlineCondition', 'tax_period_matches_calendar_year'));
        $this->get('/fiscal/modelos?year=2026')->assertInertia(fn (Assert $p) => $p->where('models.0.deadline', null));
    }
}
