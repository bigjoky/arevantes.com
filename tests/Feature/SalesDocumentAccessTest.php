<?php

namespace Tests\Feature;

use App\Models\DocumentDelivery;
use App\Models\Installation;
use App\Models\Person;
use App\Models\Quote;
use App\Models\SalesDocument;
use App\Models\User;
use App\Services\Ai\BusinessContextBuilder;
use App\Services\Ai\RelevantBusinessContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** SEC-ASSIGN-SALES: a commercial sees and uses only the sales documents they created or those of their customers and installations. */
class SalesDocumentAccessTest extends TestCase
{
    use RefreshDatabase;

    private const TABLES = ['sales_documents', 'sales_document_lines', 'sales_document_payments', 'document_deliveries', 'stock_reservations', 'stock_movements', 'purchase_documents', 'collection_actions', 'journal_entries'];

    private User $commercial;

    private User $colleague;

    private Person $own;

    private Person $foreign;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('filesystems.private'));
        Mail::fake();
        $this->commercial = User::factory()->create(['role' => 'commercial']);
        $this->colleague = User::factory()->create(['role' => 'commercial']);
        $this->own = $this->customer('CLIENTE-PROPIO', $this->commercial);
        $this->foreign = $this->customer('CLIENTE-AJENO', $this->colleague);
    }

    private function customer(string $name, ?User $owner): Person
    {
        $person = Person::create(['category' => 'customer', 'first_name' => $name]);
        $person->forceFill(['owner_user_id' => $owner?->id])->save();

        return $person;
    }

    /** @param array<string, mixed> $data */
    private function document(string $number, string $type, ?Person $person, float $amount = 100, array $data = []): SalesDocument
    {
        $document = SalesDocument::create(['type' => $type, 'number' => $number, 'person_id' => $person?->id, 'status' => 'draft', 'issue_date' => today(), 'due_date' => today()->subDay(),
            'subtotal' => $amount, 'discount_amount' => 0, 'tax_amount' => 0, 'amount' => $amount, 'paid_amount' => 0, 'customer_snapshot' => ['first_name' => $person?->first_name], ...$data]);
        $document->lines()->create(['position' => 1, 'description' => 'Servicio', 'quantity' => 1, 'unit_price' => $amount, 'subtotal' => $amount, 'tax_amount' => 0, 'total' => $amount]);

        return $document;
    }

    /** @return array<string, mixed> */
    private function issued(): array
    {
        return ['status' => 'issued', 'locked_at' => now(), 'issued_at' => now()];
    }

    public function test_every_action_on_a_foreign_document_is_forbidden_and_changes_nothing(): void
    {
        $draft = $this->document('BORRADOR', 'invoice', $this->foreign);
        $order = $this->document('PEDIDO', 'order', $this->foreign);
        $note = $this->document('ALBARAN', 'delivery_note', $this->foreign);
        $invoice = $this->document('FACTURA', 'invoice', $this->foreign, 100, $this->issued());
        $payment = $invoice->payments()->create(['paid_at' => today(), 'amount' => 10, 'method' => 'cash']);
        $delivery = DocumentDelivery::create(['sales_document_id' => $invoice->id, 'recipient_email' => 'ajeno@example.com', 'token_hash' => hash('sha256', 'a'), 'status' => 'sent', 'expires_at' => now()->addWeek()]);
        $quote = Quote::create(['person_id' => $this->foreign->id, 'number' => 'PRE-AJENO', 'status' => 'sent', 'issue_date' => today(), 'subtotal' => 100, 'discount_amount' => 0, 'tax_amount' => 0, 'amount' => 100]);
        $quoteDelivery = DocumentDelivery::create(['quote_id' => $quote->id, 'recipient_email' => 'ajeno@example.com', 'token_hash' => hash('sha256', 'b'), 'status' => 'sent', 'expires_at' => now()->addWeek()]);
        $lines = [['client_key' => 'a', 'description' => 'Cambiado', 'quantity' => 1, 'unit_price' => 1, 'discount_percent' => 0, 'tax_percent' => 21]];

        $actions = [
            ['GET', "/sales/{$draft->id}", []],
            ['GET', "/sales/{$draft->id}?view=manage", []],
            ['GET', "/sales/{$order->id}", []],
            ['GET', "/sales/{$draft->id}/edit", []],
            ['GET', "/sales/{$invoice->id}/pdf", []],
            ['PUT', "/sales/{$draft->id}", ['type' => 'invoice', 'person_id' => $this->foreign->id, 'issue_date' => '2026-12-23', 'change_note' => 'x', 'lines' => $lines]],
            ['PUT', "/sales/{$draft->id}/milestone", ['billing_amount' => 1, 'billing_label' => 'x']],
            ['POST', "/sales/{$draft->id}/issue", ['issue_date' => today()->toDateString()]],
            ['POST', "/sales/{$invoice->id}/payments", ['paid_at' => today()->toDateString(), 'amount' => 10, 'method' => 'cash']],
            ['DELETE', "/sales/{$invoice->id}/payments/{$payment->id}", []],
            ['POST', "/sales/{$invoice->id}/credit-note", []],
            ['POST', "/sales/{$invoice->id}/send", ['recipient_email' => 'otra@example.com']],
            ['POST', "/sales/{$order->id}/convert", ['type' => 'invoice', 'quantities' => [$order->lines()->value('id') => 1]]],
            ['POST', "/sales/{$order->id}/duplicate", []],
            ['POST', "/sales/{$note->id}/dispatch", []],
            ['POST', "/sales-workflow/{$order->id}/reserve", []],
            ['POST', "/sales-workflow/{$order->id}/procure", []],
            ['PUT', "/finance/collections/{$invoice->id}", ['status' => 'pending']],
            ['DELETE', "/document-deliveries/{$delivery->id}", []],
            ['DELETE', "/document-deliveries/{$quoteDelivery->id}", []],
            ['DELETE', "/sales/{$draft->id}", []],
        ];
        $snapshot = fn (): array => array_map(fn (string $table) => DB::table($table)->orderBy('id')->get()->toJson(), self::TABLES);
        $before = $snapshot();
        $this->actingAs($this->commercial);
        foreach ($actions as [$method, $address, $data]) {
            $this->assertSame(403, $this->call($method, $address, $data)->status(), "$method $address");
        }
        $this->assertSame($before, $snapshot());
        Mail::assertNothingOutgoing();

        // The same requests are not refused to the person in charge: the 403 comes from ownership alone.
        $this->actingAs($this->colleague);
        foreach ($actions as [$method, $address, $data]) {
            $this->assertNotSame(403, $this->call($method, $address, $data)->status(), "$method $address");
        }
    }

    public function test_every_route_with_a_sales_document_checks_ownership_or_is_reserved(): void
    {
        foreach (app('router')->getRoutes() as $route) {
            if (str_contains($route->uri(), '{salesDocument}')) {
                $middleware = implode(' ', $route->gatherMiddleware());
                $this->assertTrue(str_contains($middleware, 'EnsureOwnSalesDocument') || str_contains($middleware, 'can:manage-tax'), $route->uri());
            }
        }
    }

    public function test_own_documents_come_from_creation_customer_or_installation(): void
    {
        $site = Installation::create(['project_reference' => 'OBRA', 'person_id' => $this->foreign->id, 'commercial_user_id' => $this->commercial->id, 'service_type' => 'solar', 'status' => 'survey_booked', 'site_address_line_1' => 'Calle Prueba 1']);
        $this->document('POR-CLIENTE', 'order', $this->own);
        $this->document('POR-CREACION', 'order', $this->foreign, 100, ['created_by' => $this->commercial->id]);
        $this->document('POR-OBRA', 'order', $this->foreign, 100, ['installation_id' => $site->id]);
        $this->document('SIN-DUENO', 'order', $this->customer('NADIE', null));
        $this->actingAs($this->commercial)->get('/sales?type=order')->assertInertia(fn ($page) => $page->has('documents', 3)->where('counts.order', 3));
        foreach (SalesDocument::all() as $document) {
            $this->get("/sales/{$document->id}")->assertStatus($document->number === 'SIN-DUENO' ? 403 : 200);
        }
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get('/sales?type=order')->assertInertia(fn ($page) => $page->has('documents', 4));
    }

    public function test_lists_and_totals_count_only_own_documents(): void
    {
        foreach ([['P', $this->own, 100], ['A', $this->foreign, 1000]] as [$key, $person, $amount]) {
            $this->document("$key-FACTURA", 'invoice', $person, $amount, $this->issued())->payments()->create(['paid_at' => today(), 'amount' => $amount / 10, 'method' => 'cash']);
            $this->document("$key-PEDIDO", 'order', $person, $amount, ['fulfillment_status' => 'pending', 'billing_status' => 'pending']);
            $this->document("$key-ALBARAN", 'delivery_note', $person, $amount);
        }
        $admin = User::factory()->create(['role' => 'admin']);
        foreach ([[$this->commercial, 1, 100, 10], [$admin, 2, 1100, 110]] as [$user, $count, $billed, $received]) {
            $this->actingAs($user);
            $this->get('/sales?view=manage')->assertInertia(fn ($page) => $page->has('documents', 3 * $count)->where('counts.invoice', $count)
                ->where('summary.billed', fn ($value) => (float) $value === (float) $billed));
            $this->get('/sales')->assertInertia(fn ($page) => $page->has('invoices.data', $count)->has('parties', $count));
            $this->get('/sales-workflow')->assertInertia(fn ($page) => $page->where('summary.orders', $count)->where('summary.dispatches', $count));
            $this->get('/billing')->assertInertia(fn ($page) => $page->has('customers', $count)->has('movements', $count)
                ->where('metrics.invoiced', number_format($billed, 2, '.', ''))->where('metrics.received', number_format($received, 2, '.', '')));
            $this->get('/billing/payments')->assertInertia(fn ($page) => $page->has('movements.data', $count));
            $this->get('/billing/payments?tab=pending')->assertInertia(fn ($page) => $page->has('pending.data', $count));
            $this->get('/billing/payments?tab=analysis')->assertInertia(fn ($page) => $page->where('analysis.receivable.total', fn ($total) => (float) $total === (float) $billed)->has('analysis.risk.rows', $count));
            $this->assertStringContainsString("Sales invoices: $count ", app(BusinessContextBuilder::class)->build($user));
        }
        $this->actingAs($this->commercial);
        foreach (['/sales?view=manage', '/sales', '/sales-workflow', '/billing', '/billing/payments', '/billing/payments?tab=pending', '/billing/payments?tab=analysis'] as $url) {
            $this->get($url)->assertOk()->assertDontSee('CLIENTE-AJENO')->assertDontSee('A-FACTURA');
        }
        $this->get('/action-center')->assertOk()->assertSee('P-FACTURA')->assertDontSee('A-FACTURA');
        $this->assertStringNotContainsString('A-FACTURA', app(RelevantBusinessContext::class)->search($this->commercial, 'A-FACTURA'));
    }
}
