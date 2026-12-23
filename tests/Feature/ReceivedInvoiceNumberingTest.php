<?php

namespace Tests\Feature;

use App\Models\AccountingPeriod;
use App\Models\DocumentSeries;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FiscalYear;
use App\Models\PurchaseDocument;
use App\Models\TaxReturn;
use App\Models\User;
use App\Services\Accounting\AccountingSynchronizer;
use App\Services\Accounting\FiscalYearClosing;
use App\Services\Billing\BillingWorkspace;
use App\Services\Finance\ReceivedInvoiceNumbering;
use App\Services\Tax\VatDraftComparison;
use App\Services\Tax\VatReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\EconomicFixture;
use Tests\TestCase;

/** FIN-NUM-01: received invoices are numbered by date when the quarter is filed or the year is closed. */
class ReceivedInvoiceNumberingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private FiscalYear $year;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['filesystems.private' => 'local']);
        $this->travelTo('2027-01-10');
        $this->year = FiscalYear::updateOrCreate(['year' => 2026], ['starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'status' => 'open']);
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($this->admin);
    }

    private function expense(string $date, ?string $registered = null, array $extra = []): Expense
    {
        return EconomicFixture::expense(['expense_category_id' => ExpenseCategory::firstOrFail()->id, 'type' => 'invoice', 'document_number' => 'PROV-'.$date, 'expense_date' => $date,
            'registered_on' => $registered, 'subtotal' => 0, 'tax_amount' => 0, 'amount' => 0, 'status' => 'pending', ...$extra]);
    }

    private function file(int $quarter): void
    {
        $this->post('/tax/declarations/filings', ['model' => '303', 'fiscal_year' => 2026, 'period' => "{$quarter}T", 'filing_kind' => 'original', 'receipt_number' => '3030000000000'.$quarter,
            'csv' => 'CSV'.$quarter, 'filed_on' => '2027-01-08', 'reason' => 'Presentado en la Sede', 'boxes' => ['46' => '0.00', '71' => '0.00'],
            ...($quarter === 4 ? ['negative_result_option' => 'compensate'] : []),
            'receipt' => UploadedFile::fake()->createWithContent('justificante.pdf', "%PDF-1.4\n%%EOF\n")])->assertSessionHasNoErrors();
    }

    public function test_registering_gives_no_number_and_consumes_none(): void
    {
        $this->travelTo('2026-12-23');
        $this->post('/expenses', ['expense_category_id' => ExpenseCategory::firstOrFail()->id, 'type' => 'invoice', 'document_number' => 'A-77', 'issuer_legal_name' => 'Proveedor, S.L.',
            'issuer_tax_id' => 'B12345674', 'expense_date' => '2026-12-01', 'subtotal' => 100, 'tax_amount' => 21])->assertSessionHasNoErrors();
        $expense = Expense::sole();
        $this->assertNull($expense->registrationNumber());
        $this->assertNull(DB::table('expenses')->value('number'));
        $this->assertSame('S/ fra. A-77', $expense->number);
        $this->assertSame(1, (int) DocumentSeries::where(['document_type' => 'expense', 'fiscal_year_id' => $this->year->id])->value('next_number'));
        $this->assertSame('S/ fra. A-77', app(BillingWorkspace::class)->invoices('supplier')->sole()->number);
        $this->get('/billing/suppliers?search=A-77')->assertOk()->assertSee('S\/ fra. A-77', false);
        $this->get('/billing/suppliers/expense/'.$expense->id)->assertInertia(fn (Assert $p) => $p->where('registrationNumber', null)->where('invoice.number', 'S/ fra. A-77'));
    }

    public function test_filing_a_quarter_numbers_its_documents_by_date_whatever_the_order_of_entry(): void
    {
        $march = $this->expense('2026-03-20');
        $january = $this->expense('2026-01-05');
        $april = $this->expense('2026-04-02');
        $february = $this->expense('2026-02-11');
        // Issued in March but registered in April: it belongs to the second quarter's book.
        $late = $this->expense('2026-03-30', '2026-04-15');

        $this->file(1);
        $this->assertSame(['EXP-2026-00001', 'EXP-2026-00002', 'EXP-2026-00003'], [$january->fresh()->number, $february->fresh()->number, $march->fresh()->number]);
        $this->assertNull($april->fresh()->registrationNumber());

        $this->file(2);
        $this->assertSame(['EXP-2026-00004', 'EXP-2026-00005'], [$late->fresh()->number, $april->fresh()->number]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'invoice_number_assigned', 'auditable_id' => $january->id]);
    }

    public function test_a_later_quarter_waits_for_the_earlier_ones_that_still_have_documents(): void
    {
        $second = $this->expense('2026-05-02');
        $first = $this->expense('2026-02-02');
        $this->file(2);
        $this->assertNull($second->fresh()->registrationNumber());
        $this->file(1);
        $this->assertSame(['EXP-2026-00001', 'EXP-2026-00002'], [$first->fresh()->number, $second->fresh()->number]);
    }

    public function test_closing_the_year_numbers_the_rest_and_reopening_keeps_the_numbers(): void
    {
        $december = $this->expense('2026-12-30');
        $cancelled = $this->expense('2026-06-01', null, ['status' => 'cancelled']);
        $supplier = EconomicFixture::supplier(['legal_name' => 'Proveedor, S.L.']);
        $purchase = EconomicFixture::purchase(['type' => 'supplier_invoice', 'supplier_id' => $supplier->id, 'status' => 'registered', 'issue_date' => '2026-07-01', 'subtotal' => 0, 'tax_amount' => 0, 'amount' => 0]);
        $july = $this->expense('2026-07-15');
        foreach (range(1, 12) as $month) {
            AccountingPeriod::create(['year' => 2026, 'month' => $month, 'fiscal_year_id' => $this->year->id, 'status' => 'closed']);
        }
        $numbering = app(ReceivedInvoiceNumbering::class);
        $this->assertSame(3, DB::transaction(fn () => $numbering->numberYear($this->year)));
        $this->assertSame(['EXP-2026-00001', 'EXP-2026-00002', 'FR-2026-00001'], [$july->fresh()->number, $december->fresh()->number, $purchase->fresh()->number]);
        $this->assertNotNull($purchase->fresh()->document_series_id);
        $this->assertNull($cancelled->fresh()->registrationNumber());
        $this->assertSame(0, $numbering->numberYear($this->year));
    }

    public function test_the_year_closing_itself_assigns_the_numbers(): void
    {
        $expense = $this->expense('2026-12-30', null, ['type' => 'receipt', 'document_number' => null]);
        $this->assertSame('Pendiente de numerar #'.$expense->id, $expense->fresh()->number);
        $closing = $this->app->make(FiscalYearClosing::class);
        // The months are closed once the expense is posted; a zero expense posts nothing.
        DB::table('expenses')->where('id', $expense->id)->update(['subtotal' => 10, 'amount' => 10]);
        app(AccountingSynchronizer::class)->sync($this->admin->id);
        foreach (range(1, 12) as $month) {
            AccountingPeriod::create(['year' => 2026, 'month' => $month, 'fiscal_year_id' => $this->year->id, 'status' => 'closed']);
        }
        $closing->close($this->year, $this->admin->id);
        $this->assertSame('closed', $this->year->fresh()->status);
        $this->assertSame('EXP-2026-00001', $expense->fresh()->number);
        $closing->reopen($this->year->fresh(), $this->admin->id, 'Falta una factura');
        $this->assertSame('EXP-2026-00001', $expense->fresh()->number);
    }

    public function test_numbers_given_before_are_released_only_in_open_quarters_and_without_gaps(): void
    {
        $filed = $this->expense('2026-01-10', null, ['number' => 'EXP-2026-00001']);
        $december = $this->expense('2026-12-10', null, ['number' => 'EXP-2026-00002']);
        $may = $this->expense('2026-05-10', null, ['number' => 'EXP-2026-00003']);
        DocumentSeries::where(['document_type' => 'expense', 'fiscal_year_id' => $this->year->id])->update(['next_number' => 4]);
        TaxReturn::create(['tax_type' => 'vat', 'year' => 2026, 'quarter' => 1, 'period_from' => '2026-01-01', 'period_to' => '2026-03-31', 'status' => 'filed', 'output_vat' => 0, 'input_vat' => 0, 'result' => 0, 'snapshot' => [], 'prepared_at' => now()]);

        $this->artisan('invoices:release-numbers')->assertSuccessful();
        $this->assertSame('EXP-2026-00003', $may->fresh()->registrationNumber());

        $this->artisan('invoices:release-numbers', ['--apply' => true])->assertSuccessful();
        $this->assertSame(['EXP-2026-00001', null, null], [$filed->fresh()->registrationNumber(), $may->fresh()->registrationNumber(), $december->fresh()->registrationNumber()]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'invoice_number_released', 'auditable_id' => $may->id]);

        app(ReceivedInvoiceNumbering::class)->numberYear($this->year);
        $this->assertSame(['EXP-2026-00002', 'EXP-2026-00003'], [$may->fresh()->number, $december->fresh()->number]);
    }

    public function test_taking_the_number_is_not_a_change_of_the_vat_books(): void
    {
        $ticket = $this->expense('2026-02-10', null, ['type' => 'receipt', 'document_number' => null]);
        $before = app(VatReport::class)->make(2026, 1);
        app(ReceivedInvoiceNumbering::class)->numberYear($this->year);
        $after = app(VatReport::class)->make(2026, 1);
        $this->assertSame('EXP-2026-00001', $after['received'][0]['number']);
        $this->assertSame(0, app(VatDraftComparison::class)->make($before, $after)['counts']['modified']);
        $this->assertSame('EXP-2026-00001', $ticket->fresh()->number);
        $this->assertSame(0, PurchaseDocument::count());
    }
}
