<?php

namespace Tests\Feature;

use App\Models\PurchaseDocument;
use App\Models\User;
use App\Services\Documents\PurchaseOrderEditor;
use App\Services\Tax\PurchaseFiscalEvidence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\EconomicFixture;
use Tests\TestCase;

class PurchaseDocumentaryVatTest extends TestCase
{
    use RefreshDatabase;

    private function line(array $data = []): array
    {
        return ['description' => 'Inversor', 'quantity' => 1, 'unit_price' => 657.02, 'discount_percent' => 0, 'tax_percent' => 21, ...$data];
    }

    private function payload(array $line): array
    {
        $supplier = EconomicFixture::supplier(['legal_name' => 'Rounding supplier', 'country' => 'ES']);

        return ['type' => 'purchase_order', 'supplier_id' => $supplier->id, 'issue_date' => now()->toDateString(), 'lines' => [$line]];
    }

    private function order(array $line = []): PurchaseDocument
    {
        $this->withoutVite();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->post(route('purchases.store'), $this->payload($this->line($line)))->assertSessionHasNoErrors();

        return PurchaseDocument::where('type', 'purchase_order')->latest('id')->firstOrFail();
    }

    private function invoice(PurchaseDocument $order, ?array $line = null): PurchaseDocument
    {
        $this->post(route('purchases.invoice', $order), ['supplier_number' => 'LM-1', 'issue_date' => now()->toDateString(),
            ...($line === null ? [] : ['lines' => [['line_id' => $order->lines()->first()->id, 'quantity' => 1, 'unit_price' => 657.02, ...$line]]])])->assertSessionHasNoErrors();

        return PurchaseDocument::where('type', 'supplier_invoice')->latest('id')->firstOrFail();
    }

    private function assertTotals(PurchaseDocument $document, string $vat, string $total): void
    {
        $line = $document->lines()->first();
        $this->assertSame([$vat, $total, $vat, $total], [$document->tax_amount, $document->amount, $line->tax_amount, $line->total]);
    }

    public function test_an_order_keeps_the_calculated_vat_unless_the_invoice_rounds_it(): void
    {
        $this->assertTotals($this->order(), '137.97', '794.99');
        $this->assertTotals($this->order(['tax_amount' => '']), '137.97', '794.99');
        $this->assertTotals($this->order(['tax_amount' => '137.98']), '137.98', '795.00');
    }

    public function test_only_supplier_rounding_is_accepted(): void
    {
        $order = $this->order();
        foreach ([['tax_amount' => '138.00'], ['tax_amount' => '137.94'], ['tax_amount' => '-1'], ['tax_percent' => 0, 'tax_amount' => '0.01']] as $line) {
            $this->post(route('purchases.store'), $this->payload($this->line($line)))->assertSessionHasErrors('lines.0.tax_amount');
        }
        $this->post(route('purchases.invoice', $order), ['supplier_number' => 'LM-X', 'issue_date' => now()->toDateString(),
            'lines' => [['line_id' => $order->lines()->first()->id, 'quantity' => 1, 'unit_price' => 657.02, 'tax_amount' => '140']]])->assertSessionHasErrors('lines.0.tax_amount');
        $this->assertSame(1, PurchaseDocument::count());
    }

    public function test_an_existing_order_can_be_corrected_and_its_invoice_inherits_the_vat(): void
    {
        $order = $this->order();
        $this->put(route('purchases.update', $order), [...$this->payload($this->line(['tax_amount' => '137.98'])),
            'revision' => app(PurchaseOrderEditor::class)->revision($order->fresh()), 'reason' => 'Redondeo del proveedor', 'shipping_cost' => 0])->assertSessionHasNoErrors();
        $this->assertTotals($order->refresh(), '137.98', '795.00');
        $invoice = $this->invoice($order);
        $this->assertTotals($invoice, '137.98', '795.00');
        $this->assertSame('matched', $invoice->matching_status);
    }

    public function test_the_invoice_vat_reaches_accounting_and_fiscal_evidence_without_approval(): void
    {
        $invoice = $this->invoice($this->order(), ['tax_amount' => '137.98']);
        $this->assertTotals($invoice, '137.98', '795.00');
        $this->assertSame('matched', $invoice->matching_status);
        $this->assertSame('0.01', $invoice->match_variance_amount);
        $lines = $invoice->accountingEntry->lines()->with('account')->get();
        $this->assertEqualsWithDelta(137.98, $lines->filter(fn ($line) => str_starts_with($line->account->code, '472'))->sum('debit'), 0.001);
        $this->assertEqualsWithDelta(795, $lines->sum('credit'), 0.001);
        $this->assertNotContains('purchase_totals_mismatch', app(PurchaseFiscalEvidence::class)->issues($invoice->fresh()));
        $this->assertNotContains('purchase_lines_pending', app(PurchaseFiscalEvidence::class)->issues($invoice->fresh()));

        $this->post(route('supplier-invoices.credit-note', $invoice), ['supplier_number' => 'LM-AB-1', 'issue_date' => now()->toDateString(),
            'lines' => [['line_id' => $invoice->lines()->first()->id, 'quantity' => 1]]])->assertSessionHasNoErrors();
        $this->assertSame('-795.00', PurchaseDocument::where('type', 'supplier_credit_note')->firstOrFail()->amount);
    }

    public function test_a_price_difference_still_requires_approval(): void
    {
        $this->assertSame('review_required', $this->invoice($this->order(), ['unit_price' => 657.05])->matching_status);
    }
}
