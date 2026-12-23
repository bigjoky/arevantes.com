<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\PurchaseDocument;
use App\Models\PurchaseInboxDocument;
use App\Models\TaxRate;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\EconomicFixture;
use Tests\TestCase;

class PurchasePickingChargeTest extends TestCase
{
    use RefreshDatabase;

    public function test_picking_is_posted_to_the_purchase_account_of_the_main_goods(): void
    {
        $invoice = $this->invoice('picking');

        $this->assertSame('picking', $invoice->shipping_concept);
        $this->assertSame('314.60', $invoice->amount);
        $this->assertSame(['60000000' => 50.0, '60700000' => 210.0], $this->costs($invoice));
        $this->assertBalanced($invoice);
    }

    public function test_transport_keeps_its_own_account_and_is_the_default(): void
    {
        foreach (['transport', null] as $index => $concept) {
            $invoice = $this->invoice($concept, (string) $index);
            $this->assertSame('transport', $invoice->shipping_concept);
            $this->assertSame(['60000000' => 50.0, '60700000' => 200.0, '62400000' => 10.0], $this->costs($invoice));
        }
    }

    public function test_crediting_only_the_picking_returns_it_to_the_same_account(): void
    {
        $invoice = $this->invoice('picking');
        $this->post(route('supplier-invoices.credit-note', $invoice), [
            'supplier_number' => 'PICK-CREDIT', 'issue_date' => '2026-07-15', 'shipping_cost' => 10, 'lines' => [],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $credit = PurchaseDocument::where('type', 'supplier_credit_note')->firstOrFail();
        $this->assertSame('picking', $credit->shipping_concept);
        $this->assertSame(['60700000' => -10.0], $this->costs($credit));
        $this->assertBalanced($credit);
    }

    public function test_crediting_only_the_transport_of_an_invoice_with_several_accounts_is_posted(): void
    {
        $invoice = $this->invoice('transport');
        $this->post(route('supplier-invoices.credit-note', $invoice), [
            'supplier_number' => 'FREIGHT-CREDIT', 'issue_date' => '2026-07-15', 'shipping_cost' => 10, 'lines' => [],
        ])->assertSessionHasNoErrors();

        $credit = PurchaseDocument::where('type', 'supplier_credit_note')->firstOrFail();
        $this->assertSame(['62400000' => -10.0], $this->costs($credit));
        $this->assertBalanced($credit);
    }

    public function test_an_inbox_invoice_without_order_posts_picking_with_the_purchase(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create(['role' => 'commercial']));
        $supplier = EconomicFixture::supplier(['legal_name' => 'Picking Inbox SL', 'country' => 'ES']);
        $this->post(route('purchase-inbox.store'), ['documents' => [UploadedFile::fake()->image('picking.png')]])->assertRedirect();
        $payload = ['classification' => 'supplier_invoice', 'supplier_id' => $supplier->id, 'supplier_number' => 'PICK-INBOX', 'issue_date' => '2026-07-13', 'subtotal' => 110, 'shipping_cost' => 10, 'tax_amount' => 23.10, 'total' => 133.10];
        $inbox = PurchaseInboxDocument::firstOrFail();
        $this->post(route('purchase-inbox.convert', $inbox), [...$payload, 'shipping_concept' => 'other'])->assertSessionHasErrors('shipping_concept');
        $this->post(route('purchase-inbox.convert', $inbox), [...$payload, 'shipping_concept' => 'picking'])->assertSessionHasNoErrors();

        $invoice = PurchaseDocument::where('type', 'supplier_invoice')->firstOrFail();
        $this->assertSame(['60000000' => 110.0], $this->costs($invoice));
        $this->assertBalanced($invoice);
    }

    private function invoice(?string $concept, string $suffix = ''): PurchaseDocument
    {
        $this->actingAs(User::factory()->create(['role' => 'commercial']));
        $supplier = EconomicFixture::supplier(['legal_name' => 'Picking Supplier SL', 'country' => 'ES']);
        $lines = [];
        foreach ([['60000000', 50], ['60700000', 200]] as [$account, $price]) {
            $product = Product::create(['type' => 'service', 'sku' => "PICK-$account-$suffix", 'name' => "Item $account", 'unit_id' => Unit::firstOrFail()->id, 'tax_rate_id' => TaxRate::firstOrFail()->id, 'sale_price' => 300, 'cost_price' => $price, 'purchase_account_code' => $account, 'track_stock' => false, 'is_active' => true]);
            $lines[] = ['product_id' => $product->id, 'description' => $product->name, 'quantity' => 1, 'unit_price' => $price, 'discount_percent' => 0, 'tax_percent' => 21];
        }
        $this->post(route('purchases.store'), ['type' => 'purchase_order', 'supplier_id' => $supplier->id, 'issue_date' => '2026-07-13', 'shipping_cost' => 10, 'lines' => $lines])->assertSessionHasNoErrors();
        $order = PurchaseDocument::where('type', 'purchase_order')->latest('id')->firstOrFail();
        $this->post(route('purchases.invoice', $order), array_filter(['supplier_number' => "PICK-$suffix", 'issue_date' => '2026-07-13', 'shipping_cost' => 10, 'shipping_concept' => $concept]))->assertSessionHasNoErrors();

        return PurchaseDocument::where('type', 'supplier_invoice')->latest('id')->firstOrFail();
    }

    private function costs(PurchaseDocument $document): array
    {
        return $document->accountingEntry()->firstOrFail()->lines()->with('account')->get()
            ->filter(fn ($line) => str_starts_with($line->account->code, '6'))
            ->groupBy(fn ($line) => $line->account->code)
            ->map(fn ($lines) => round((float) $lines->sum('debit') - (float) $lines->sum('credit'), 2))
            ->sortKeys()->all();
    }

    private function assertBalanced(PurchaseDocument $document): void
    {
        $lines = $document->accountingEntry()->firstOrFail()->lines;
        $this->assertEqualsWithDelta((float) $lines->sum('debit'), (float) $lines->sum('credit'), 0.001);
    }
}
