<?php

namespace Tests\Feature;

use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use App\Models\Product;
use App\Models\SalesDocument;
use App\Models\TaxRate;
use App\Models\Unit;
use App\Services\Accounting\AccountingSynchronizer;
use App\Services\Billing\SalesDocumentIssuer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** An invoice posted on one revenue account and later split by hand into the accounts of its lines. */
class CreditNoteRevenueAccountsTest extends TestCase
{
    use RefreshDatabase;

    public function test_credit_note_uses_the_linked_service_account_when_it_explains_the_posted_entry(): void
    {
        $credit = $this->creditOf($this->splitInvoice(100));

        $this->assertSame(1, app(AccountingSynchronizer::class)->syncSalesDocument($credit));

        $lines = $credit->accountingEntry()->with('lines.account')->firstOrFail()->lines;
        $this->assertEqualsWithDelta(2000, $lines->where('account.code', '70000000')->sum('debit'), 0.001);
        $this->assertEqualsWithDelta(100, $lines->where('account.code', '70500000')->sum('debit'), 0.001);
        $this->assertEqualsWithDelta(441, $lines->where('account.code', '47700000')->sum('debit'), 0.001);
        $this->assertEqualsWithDelta(2541, $lines->sum('credit'), 0.001);
        $this->assertCount(4, $lines);
    }

    public function test_credit_note_is_still_refused_when_the_lines_do_not_explain_the_posted_entry(): void
    {
        $credit = $this->creditOf($this->splitInvoice(90));
        $entries = JournalEntry::count();

        try {
            app(AccountingSynchronizer::class)->syncSalesDocument($credit);
            $this->fail('An unexplained split must be reviewed.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('accounting', $exception->errors());
        }
        $this->assertSame($entries, JournalEntry::count());
    }

    public function test_credit_note_is_still_refused_when_the_service_is_not_linked(): void
    {
        $invoice = $this->splitInvoice(100);
        $invoice->lines()->update(['product_id' => null]);

        $this->expectException(ValidationException::class);
        app(AccountingSynchronizer::class)->syncSalesDocument($this->creditOf($invoice->fresh()));
    }

    public function test_credit_note_of_a_final_invoice_that_deducts_an_advance(): void
    {
        $advance = $this->splitInvoice(100);
        $service = Product::where('sku', 'SRV-TEST-1')->firstOrFail();
        $final = SalesDocument::create(['type' => 'invoice', 'number' => 'FAC-TEST-2', 'status' => 'issued', 'issue_date' => now()->toDateString(),
            'issued_at' => now(), 'locked_at' => now(), 'subtotal' => 3200, 'discount_amount' => 0, 'tax_amount' => 672, 'amount' => 3872,
            'paid_amount' => 0, 'customer_snapshot' => ['company_name' => 'Cliente SL']]);
        foreach ([['Instalación', 5000, 1050, null, null], ['Tramitación', 300, 63, $service->id, null], ['Anticipo', -2100, -441, null, $advance->id]] as $position => [$description, $net, $tax, $product, $deducted]) {
            $final->lines()->create(['position' => $position + 1, 'description' => $description, 'quantity' => 1, 'unit_price' => $net, 'discount_percent' => 0,
                'tax_percent' => 21, 'subtotal' => $net, 'discount_amount' => 0, 'tax_amount' => $tax, 'total' => $net + $tax,
                'product_id' => $product, 'deducted_document_id' => $deducted]);
        }
        app(AccountingSynchronizer::class)->syncSalesDocument($final);
        DB::table('audit_logs')->where('event', 'journal_accounts_resolved')->delete();
        $credit = $this->creditOf($final->fresh());

        app(AccountingSynchronizer::class)->syncSalesDocument($credit);

        $lines = $credit->accountingEntry()->with('lines.account')->firstOrFail()->lines;
        $this->assertEqualsWithDelta(3000, $lines->where('account.code', '70000000')->sum('debit'), 0.001);
        $this->assertEqualsWithDelta(200, $lines->where('account.code', '70500000')->sum('debit'), 0.001);
        $this->assertEqualsWithDelta(3872, $lines->sum('credit'), 0.001);
    }

    private function creditOf(SalesDocument $invoice): SalesDocument
    {
        $credit = app(SalesDocumentIssuer::class)->creditNoteDraft($invoice, null);
        $credit->forceFill(['number' => 'REC-TEST-1', 'status' => 'issued', 'locked_at' => now()])->save();

        return $credit->fresh();
    }

    private function splitInvoice(float $moved): SalesDocument
    {
        $invoice = SalesDocument::create(['type' => 'invoice', 'number' => 'FAC-TEST-1', 'status' => 'issued', 'issue_date' => now()->toDateString(),
            'issued_at' => now(), 'locked_at' => now(), 'subtotal' => 2100, 'discount_amount' => 0, 'tax_amount' => 441, 'amount' => 2541,
            'paid_amount' => 0, 'customer_snapshot' => ['company_name' => 'Cliente SL']]);
        foreach ([['Instalación', 2000, 420], ['Tramitación', 100, 21]] as $position => [$description, $net, $tax]) {
            $invoice->lines()->create(['position' => $position + 1, 'description' => $description, 'quantity' => 1, 'unit_price' => $net, 'discount_percent' => 0,
                'tax_percent' => 21, 'subtotal' => $net, 'discount_amount' => 0, 'tax_amount' => $tax, 'total' => $net + $tax]);
        }
        app(AccountingSynchronizer::class)->syncSalesDocument($invoice);

        $parent = LedgerAccount::where('code', '705')->firstOrFail();
        $services = LedgerAccount::where('code', '70500000')->first() ?? LedgerAccount::create(['code' => '70500000', 'name' => $parent->name, 'type' => 'income',
            'parent_code' => '705', 'level' => 8, 'is_postable' => true, 'is_active' => true, 'source' => 'custom']);
        $line = $invoice->accountingEntry()->firstOrFail()->lines()->whereHas('account', fn ($query) => $query->where('code', '70000000'))->firstOrFail();
        DB::table('journal_lines')->where('id', $line->id)->update(['credit' => 2100 - $moved]);
        DB::table('journal_lines')->insert(['journal_entry_id' => $line->journal_entry_id, 'ledger_account_id' => $services->id, 'debit' => 0, 'credit' => $moved]);

        // The oldest invoices have no usable record of the account chosen for each line.
        DB::table('audit_logs')->where('event', 'journal_accounts_resolved')->delete();

        $service = Product::create(['type' => 'service', 'sku' => 'SRV-TEST-1', 'name' => 'Tramitación', 'unit_id' => Unit::firstOrFail()->id,
            'tax_rate_id' => TaxRate::where('rate', 21)->firstOrFail()->id, 'sale_price' => 0, 'cost_price' => 0, 'sale_account_code' => '70500000', 'is_active' => true]);
        $invoice->lines()->where('description', 'Tramitación')->update(['product_id' => $service->id]);

        return $invoice->fresh();
    }
}
