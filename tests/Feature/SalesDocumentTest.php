<?php

namespace Tests\Feature;

use App\Http\Controllers\SalesDocumentController;
use App\Models\CompanyProfile;
use App\Models\Installation;
use App\Models\Permission;
use App\Models\PermissionProfile;
use App\Models\Person;
use App\Models\Quote;
use App\Models\SalesDocument;
use App\Models\User;
use App\Services\Accounting\AccountingSynchronizer;
use App\Services\Documents\SalesDocumentConversion;
use App\Services\Quotes\QuoteCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class SalesDocumentTest extends TestCase
{
    use RefreshDatabase;

    public function test_read_only_financial_profile_cannot_mutate_sales_documents(): void
    {
        $profile = PermissionProfile::create(['name' => 'Financial reader', 'slug' => 'financial-reader']);
        $profile->permissions()->attach(Permission::where('key', 'view-finance')->firstOrFail());
        $reader = User::factory()->create(['role' => 'commercial', 'permission_profile_id' => $profile->id]);
        $document = SalesDocument::create(['type' => 'invoice', 'number' => 'READ-ONLY', 'status' => 'draft', 'issue_date' => '2026-07-14', 'subtotal' => 0, 'tax_amount' => 0, 'amount' => 0, 'customer_snapshot' => []]);
        $before = $document->fresh()->getAttributes();
        $this->actingAs($reader);
        $this->post(route('sales-documents.store'), [])->assertForbidden();
        $this->put(route('sales-documents.update', $document), [])->assertForbidden();
        $this->post(route('sales-documents.issue', $document), [])->assertForbidden();
        $this->post(route('sales-documents.credit-note', $document), [])->assertForbidden();
        $this->delete(route('sales-documents.destroy', $document))->assertForbidden();
        $this->assertSame($before, $document->fresh()->getAttributes());
    }

    public function test_stale_edit_cannot_change_an_invoice_after_it_has_been_issued(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Concurrent']);
        $data = ['type' => 'invoice', 'person_id' => $customer->id, 'issue_date' => '2026-07-14',
            'lines' => [['description' => 'Original', 'quantity' => 1, 'unit_price' => 100, 'discount_percent' => 0, 'tax_percent' => 21]]];
        $this->actingAs($user)->post(route('sales-documents.store'), $data)->assertRedirect();
        $stale = SalesDocument::firstOrFail();
        $this->post(route('sales-documents.issue', $stale), ['issue_date' => '2026-07-14'])->assertRedirect();
        $before = $stale->fresh()->getAttributes();
        $lines = $stale->lines()->get()->toArray();
        $data['lines'][0]['unit_price'] = 999;
        $request = Request::create('/', 'PUT', $data);
        $request->setUserResolver(fn () => $user);

        try {
            app(SalesDocumentController::class)->update($request, $stale, app(QuoteCalculator::class));
            $this->fail('A stale edit must not change an issued invoice.');
        } catch (HttpException $exception) {
            $this->assertSame(422, $exception->getStatusCode());
        }
        $this->assertSame($before, $stale->fresh()->getAttributes());
        $this->assertSame($lines, $stale->lines()->get()->toArray());
    }

    public function test_stale_delete_rechecks_status_and_lock_even_without_accounting_links(): void
    {
        foreach (['issued', 'draft'] as $status) {
            $stale = SalesDocument::create(['type' => 'invoice', 'number' => 'LOCKED-'.$status, 'status' => 'draft', 'issue_date' => '2026-07-14', 'subtotal' => 0, 'tax_amount' => 0, 'amount' => 0, 'customer_snapshot' => []]);
            SalesDocument::whereKey($stale->id)->update(['status' => $status, 'locked_at' => now()]);
            try {
                app(SalesDocumentController::class)->destroy($stale, app(SalesDocumentConversion::class));
                $this->fail('A stale delete must preserve a locked document.');
            } catch (HttpException $exception) {
                $this->assertSame(422, $exception->getStatusCode());
            }
            $this->assertNotNull($stale->fresh());
        }
    }

    public function test_a_direct_invoice_can_be_created_edited_issued_and_accounted(): void
    {
        $user = User::factory()->create(['role' => 'commercial']);
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Direct', 'last_name' => 'Customer', 'tax_id' => '12345678Z']);
        $customer->forceFill(['owner_user_id' => $user->id])->save();
        $installation = Installation::create(['person_id' => $customer->id, 'service_type' => 'solar', 'status' => 'scheduled', 'site_address_line_1' => 'Calle Sol 1']);
        $this->actingAs($user);

        $this->get(route('sales-documents.create', ['installation' => $installation->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('sales/form')
                ->where('defaultCustomerId', $customer->id)
                ->where('defaultInstallationId', $installation->id));

        $this->post(route('sales-documents.store'), [
            'type' => 'invoice', 'person_id' => $customer->id, 'installation_id' => $installation->id,
            'issue_date' => '2026-07-13', 'due_date' => '2026-08-12', 'notes' => 'Direct billing',
            'lines' => [[
                'description' => 'Electrical work', 'quantity' => 2, 'unit_price' => 100,
                'discount_percent' => 10, 'tax_percent' => 21,
            ]],
        ])->assertRedirect();

        $invoice = SalesDocument::firstOrFail();
        $this->assertStringStartsWith('DRAFT-INV-', $invoice->number);
        $this->assertNull($invoice->quote_id);
        $this->assertSame('200.00', $invoice->subtotal);
        $this->assertSame('20.00', $invoice->discount_amount);
        $this->assertSame('37.80', $invoice->tax_amount);
        $this->assertSame('217.80', $invoice->amount);

        $this->get(route('sales-documents.edit', $invoice))->assertOk()->assertInertia(fn (Assert $page) => $page->component('sales/form')->where('document.id', $invoice->id));
        $this->put(route('sales-documents.update', $invoice), [
            'type' => 'invoice', 'person_id' => $customer->id, 'installation_id' => $installation->id,
            'issue_date' => '2026-07-14', 'due_date' => '2026-08-13', 'notes' => 'Updated direct billing',
            'lines' => [[
                'description' => 'Electrical work and certification', 'quantity' => 1, 'unit_price' => 500,
                'discount_percent' => 0, 'tax_percent' => 21,
            ]],
        ])->assertRedirect(route('sales-documents.show', $invoice));
        $this->assertSame('605.00', $invoice->refresh()->amount);
        $this->assertSame('Electrical work and certification', $invoice->lines()->firstOrFail()->description);

        $staleInvoice = SalesDocument::findOrFail($invoice->id);
        $this->post(route('sales-documents.issue', $invoice), ['issue_date' => '2026-07-14', 'due_date' => '2026-08-13'])->assertRedirect();
        $this->assertSame('issued', $invoice->refresh()->status);
        $this->assertNotNull($invoice->accountingEntry);
        $issuer = CompanyProfile::firstOrFail();
        $identity = $issuer->documentSnapshot();
        $this->assertSame(Arr::sortRecursive($identity), Arr::sortRecursive($invoice->issuer_snapshot));
        $issuer->update(['legal_name' => 'Changed issuer', 'tax_id' => 'B87654321', 'iban' => null]);
        $this->assertSame(Arr::sortRecursive($identity), Arr::sortRecursive($invoice->fresh()->issuerIdentity()));
        $this->assertArrayNotHasKey('issuer_snapshot', $invoice->toArray());
        $legacy = new SalesDocument;
        $this->assertSame('Changed issuer', $legacy->issuerIdentity()['legal_name']);
        $number = $invoice->number;
        $request = Request::create('/', 'POST', ['issue_date' => '2026-07-14']);
        $request->setUserResolver(fn () => $user);
        try {
            app(SalesDocumentController::class)->issue($request, $staleInvoice, app(AccountingSynchronizer::class));
            $this->fail('A stale draft must not issue an already issued invoice again.');
        } catch (HttpException $exception) {
            $this->assertSame(422, $exception->getStatusCode());
        }
        $this->assertSame($number, $invoice->refresh()->number);
        $this->put(route('sales-documents.update', $invoice), [])->assertUnprocessable();
        $this->delete(route('sales-documents.destroy', $invoice))->assertUnprocessable();
    }

    public function test_customer_payment_terms_default_direct_and_proposal_invoice_due_dates(): void
    {
        $user = User::factory()->create(['role' => 'commercial']);
        $customer = Person::create([
            'category' => 'customer',
            'first_name' => 'Terms',
            'payment_terms_days' => 45,
        ]);
        $customer->forceFill(['owner_user_id' => $user->id])->save();
        $this->actingAs($user)->post(route('sales-documents.store'), [
            'type' => 'invoice',
            'person_id' => $customer->id,
            'issue_date' => '2026-07-13',
            'lines' => [[
                'description' => 'Direct service',
                'quantity' => 1,
                'unit_price' => 100,
                'discount_percent' => 0,
                'tax_percent' => 21,
            ]],
        ])->assertRedirect();

        $directInvoice = SalesDocument::firstOrFail();
        $this->assertSame('2026-08-27', $directInvoice->due_date->toDateString());

        $quote = Quote::create([
            'person_id' => $customer->id,
            'created_by' => $user->id,
            'number' => 'PRE-TERMS-1',
            'status' => 'accepted',
            'issue_date' => today(),
            'subtotal' => 100,
            'discount_amount' => 0,
            'tax_amount' => 21,
            'amount' => 121,
            'customer_snapshot' => $customer->customerSnapshot(),
        ]);
        $quote->lines()->create([
            'position' => 1,
            'description' => 'Proposal service',
            'quantity' => 1,
            'unit_price' => 100,
            'discount_percent' => 0,
            'tax_percent' => 21,
            'subtotal' => 100,
            'discount_amount' => 0,
            'tax_amount' => 21,
            'total' => 121,
            'is_selected' => true,
        ]);
        $customer->update(['payment_terms_days' => 10]);

        $this->post(route('quotes.convert', $quote), ['type' => 'invoice'])->assertRedirect();

        $proposalInvoice = SalesDocument::where('quote_id', $quote->id)->sole();
        $this->assertSame(today()->addDays(45)->toDateString(), $proposalInvoice->due_date->toDateString());
    }

    public function test_issuing_a_proposal_invoice_uses_the_customer_fiscal_data_current_at_issue(): void
    {
        $user = User::factory()->create(['role' => 'commercial']);
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Sergio', 'last_name' => 'Fiscal', 'address_line_1' => 'Calle Vieja 5']);
        $quote = Quote::create([
            'person_id' => $customer->id, 'created_by' => $user->id, 'number' => 'PRE-FISCAL-1', 'status' => 'accepted', 'issue_date' => today(),
            'subtotal' => 100, 'discount_amount' => 0, 'tax_amount' => 21, 'amount' => 121, 'customer_snapshot' => $customer->customerSnapshot(),
        ]);
        $quote->lines()->create([
            'position' => 1, 'description' => 'Proposal service', 'quantity' => 1, 'unit_price' => 100, 'discount_percent' => 0,
            'tax_percent' => 21, 'subtotal' => 100, 'discount_amount' => 0, 'tax_amount' => 21, 'total' => 121, 'is_selected' => true,
        ]);
        $this->actingAs($user)->post(route('quotes.convert', $quote), ['type' => 'invoice'])->assertRedirect();
        $invoice = SalesDocument::where('quote_id', $quote->id)->sole();
        $this->assertNull($invoice->customer_snapshot['tax_id']);
        $invoice->update(['collect_before_invoice' => false]);

        $customer->update(['tax_id' => '41000400W', 'billing_address_line_1' => 'Calle Nueva 5']);
        $this->post(route('sales-documents.issue', $invoice), ['issue_date' => '2026-07-14', 'due_date' => '2026-08-13'])->assertRedirect()->assertSessionHasNoErrors();

        $invoice->refresh();
        $this->assertSame('issued', $invoice->status);
        $this->assertSame('41000400W', $invoice->customer_snapshot['tax_id']);
        $this->assertSame('Calle Nueva 5', $invoice->customer_snapshot['address_line_1']);
        $this->assertNull($quote->fresh()->customer_snapshot['tax_id']);
    }

    public function test_a_direct_draft_can_be_deleted_and_installation_must_match_customer(): void
    {
        $user = User::factory()->create(['role' => 'commercial']);
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Ana']);
        $customer->forceFill(['owner_user_id' => $user->id])->save();
        $other = Person::create(['category' => 'customer', 'first_name' => 'Other']);
        $other->forceFill(['owner_user_id' => $user->id])->save();
        $installation = Installation::create(['person_id' => $other->id, 'service_type' => 'hvac', 'status' => 'scheduled', 'site_address_line_1' => 'Calle Frio 2']);
        $payload = [
            'type' => 'delivery_note', 'person_id' => $customer->id, 'issue_date' => '2026-07-13',
            'lines' => [['description' => 'Material delivery', 'quantity' => 1, 'unit_price' => 50, 'discount_percent' => 0, 'tax_percent' => 21]],
        ];
        $this->actingAs($user);

        $this->post(route('sales-documents.store'), [...$payload, 'installation_id' => $installation->id])->assertUnprocessable();
        $this->post(route('sales-documents.store'), $payload)->assertRedirect();
        $document = SalesDocument::firstOrFail();
        $this->delete(route('sales-documents.destroy', $document))->assertRedirect(route('sales.index'));
        $this->assertDatabaseMissing('sales_documents', ['id' => $document->id]);
    }

    public function test_an_order_converts_partially_to_delivery_notes_and_invoices_with_line_traceability(): void
    {
        $user = User::factory()->create(['role' => 'commercial']);
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Chain']);
        $customer->forceFill(['owner_user_id' => $user->id])->save();
        $this->actingAs($user)->post(route('sales-documents.store'), [
            'type' => 'order', 'person_id' => $customer->id, 'issue_date' => '2026-07-13',
            'lines' => [['description' => 'Commissioning services', 'quantity' => 10, 'unit_price' => 100, 'discount_percent' => 0, 'tax_percent' => 21]],
        ])->assertRedirect();
        $order = SalesDocument::where('type', 'order')->firstOrFail();
        $line = $order->lines()->firstOrFail();

        $this->post(route('sales-documents.convert', $order), ['type' => 'delivery_note', 'quantities' => [$line->id => 4]])->assertRedirect();
        $delivery = SalesDocument::where('type', 'delivery_note')->firstOrFail();
        $this->assertSame($order->id, $delivery->source_document_id);
        $this->assertSame($line->id, $delivery->lines()->firstOrFail()->source_line_id);
        $this->assertSame('4.000', $delivery->lines()->firstOrFail()->quantity);
        $this->assertSame('484.00', $delivery->amount);
        $this->assertSame('pending', $order->refresh()->fulfillment_status);
        $this->get(route('sales-documents.edit', $delivery))->assertUnprocessable();

        $this->post(route('sales-documents.convert', $order), ['type' => 'invoice', 'quantities' => [$line->id => 3]])->assertRedirect();
        $invoice = SalesDocument::where('type', 'invoice')->firstOrFail();
        $this->assertSame('363.00', $invoice->amount);
        $this->assertSame('partial', $order->refresh()->billing_status);
        $this->post(route('sales-documents.convert', $order), ['type' => 'delivery_note', 'quantities' => [$line->id => 7]])->assertSessionHasErrors("quantities.{$line->id}");

        $this->post(route('sales-documents.convert', $order), ['type' => 'delivery_note', 'quantities' => [$line->id => 6]])->assertRedirect();
        $secondDelivery = SalesDocument::where('type', 'delivery_note')->latest('id')->firstOrFail();
        $this->assertSame('pending', $order->refresh()->fulfillment_status);
        $this->get(route('sales-documents.show', $order))->assertInertia(fn (Assert $page) => $page
            ->where('conversion.lines.0.allocated_delivery_quantity', 10)
            ->where('conversion.lines.0.delivered_quantity', 0)
            ->where('conversion.lines.0.invoiced_quantity', 3)
            ->where('conversion.lines.0.remaining_delivery_quantity', 0)
            ->where('conversion.lines.0.remaining_invoice_quantity', 7)
            ->has('conversion.children', 3));

        $this->delete(route('sales-documents.destroy', $secondDelivery))->assertRedirect();
        $this->assertSame('pending', $order->refresh()->fulfillment_status);
        $this->delete(route('sales-documents.destroy', $order))->assertUnprocessable();

        $this->post(route('sales-documents.convert', $delivery), ['type' => 'invoice', 'quantities' => [$delivery->lines()->firstOrFail()->id => 4]])->assertSessionHasErrors('type');
        $this->post(route('sales-documents.dispatch', $delivery), [])->assertRedirect();
        $this->assertSame('delivered', $delivery->refresh()->status);
        $this->assertSame('partial', $order->refresh()->fulfillment_status);
        $this->post(route('sales-documents.convert', $delivery), ['type' => 'invoice', 'quantities' => [$delivery->lines()->firstOrFail()->id => 4]])->assertRedirect();
        $deliveryInvoice = SalesDocument::where('type', 'invoice')->latest('id')->firstOrFail();
        $this->assertSame($delivery->id, $deliveryInvoice->source_document_id);
        $this->assertSame('complete', $delivery->refresh()->billing_status);
        $this->assertSame('partial', $order->refresh()->billing_status);
        $this->get(route('sales-documents.show', $order))->assertInertia(fn (Assert $page) => $page
            ->where('conversion.lines.0.invoiced_quantity', 7)
            ->where('conversion.lines.0.remaining_invoice_quantity', 3));

        $this->post(route('sales-documents.convert', $order), ['type' => 'delivery_note', 'quantities' => [$line->id => 6]])->assertRedirect();
        $remainingDelivery = SalesDocument::where('type', 'delivery_note')->latest('id')->firstOrFail();
        $remainingLine = $remainingDelivery->lines()->firstOrFail();
        $this->post(route('sales-documents.dispatch', $remainingDelivery), [])->assertRedirect();
        $this->assertSame('complete', $order->refresh()->fulfillment_status);
        $this->post(route('sales-documents.convert', $remainingDelivery), ['type' => 'invoice', 'quantities' => [$remainingLine->id => 4]])->assertSessionHasErrors('quantities');
        $this->post(route('sales-documents.convert', $remainingDelivery), ['type' => 'invoice', 'quantities' => [$remainingLine->id => 3]])->assertRedirect();
        $this->assertSame('partial', $remainingDelivery->refresh()->billing_status);
        $this->assertSame('complete', $order->refresh()->billing_status);
    }
}
