<?php

namespace Tests\Feature\Api;

use App\Models\CustomerDocumentAcceptance;
use App\Models\Opportunity;
use App\Models\Person;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobileCustomersQuotesTest extends TestCase
{
    use RefreshDatabase;

    private User $commercial;

    private Person $customer;

    private Opportunity $opportunity;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('filesystems.private'));
        $this->commercial = User::factory()->create(['role' => 'commercial']);
        $this->customer = Person::create(['category' => 'customer', 'first_name' => 'Ana', 'last_name' => 'López', 'company_name' => 'Solar Ana SL', 'phone' => '612 345 678', 'email' => 'ana@example.com', 'tax_id' => 'B12345678', 'city' => 'Málaga', 'country' => 'Spain']);
        $this->opportunity = Opportunity::create(['person_id' => $this->customer->id, 'owner_user_id' => $this->commercial->id, 'created_by' => $this->commercial->id, 'code' => 'OPP-1', 'title' => 'Autoconsumo nave', 'stage' => 'proposal', 'probability' => 50, 'estimated_value' => 5000]);
    }

    private function quote(array $attributes = [], ?Opportunity $opportunity = null, ?Person $customer = null): Quote
    {
        $opportunity ??= Quote::where('opportunity_id', $this->opportunity->id)->exists()
            ? Opportunity::create(['person_id' => $this->customer->id, 'owner_user_id' => $this->commercial->id, 'created_by' => $this->commercial->id, 'code' => 'OPP-'.Str::random(4), 'title' => 'Otra', 'stage' => 'proposal', 'probability' => 50, 'estimated_value' => 1])
            : $this->opportunity;
        $quote = Quote::create(['person_id' => ($customer ?? $this->customer)->id, 'opportunity_id' => $opportunity->id, 'created_by' => $opportunity->owner_user_id, 'number' => 'PRE-'.Str::random(5), 'status' => 'sent', 'service_type' => 'solar', 'approval_status' => 'not_required', 'issue_date' => today()->subDays(2), 'valid_until' => today()->addDays(30), 'amount' => 133.1, 'subtotal' => 110, 'tax_amount' => 23.1, 'acceptance_payment_percentage' => 0, ...$attributes]);
        $quote->lines()->create(['position' => 1, 'is_selected' => true, 'description' => 'Placas', 'quantity' => 1, 'unit_price' => 100, 'tax_percent' => 21, 'subtotal' => 100, 'tax_amount' => 21, 'total' => 121]);
        $quote->lines()->create(['position' => 2, 'is_selected' => true, 'description' => 'Instalación', 'quantity' => 1, 'unit_price' => 10, 'tax_percent' => 21, 'subtotal' => 10, 'tax_amount' => 2.1, 'total' => 12.1]);

        return $quote;
    }

    private function acceptance(Quote $quote, array $overrides = []): array
    {
        $detail = $this->getJson("/api/mobile/v1/quotes/{$quote->id}")->json('data.acceptance');

        return [
            'expected_version' => $detail['expected_version'],
            'expected_hash' => $detail['expected_hash'],
            'signed_by_name' => 'Ana López',
            'signed_by_tax_id' => '12345678Z',
            'accepted_at' => now()->subMinutes(10)->toIso8601String(),
            'signature' => UploadedFile::fake()->image('firma.png', 1200, 400),
            'latitude' => 36.72,
            'longitude' => -4.42,
            ...$overrides,
        ];
    }

    public function test_search_finds_own_customers_by_name_phone_and_tax_id_only(): void
    {
        $other = User::factory()->create(['role' => 'commercial']);
        $foreign = Person::create(['category' => 'customer', 'first_name' => 'Ana', 'last_name' => 'Ajena', 'phone' => '699000111', 'country' => 'Spain']);
        Opportunity::create(['person_id' => $foreign->id, 'owner_user_id' => $other->id, 'created_by' => $other->id, 'code' => 'OPP-2', 'title' => 'Ajena', 'stage' => 'new', 'probability' => 10, 'estimated_value' => 1]);
        Sanctum::actingAs($this->commercial, ['mobile']);

        $this->getJson('/api/mobile/v1/customers?search=ana')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->customer->id)
            ->assertJsonPath('data.0.name', 'Solar Ana SL')
            ->assertJsonPath('data.0.open_opportunities', 1);
        $this->getJson('/api/mobile/v1/customers?search=612345678')->assertJsonPath('data.0.id', $this->customer->id);
        $this->getJson('/api/mobile/v1/customers?search=b1234')->assertJsonPath('data.0.id', $this->customer->id);
        $this->getJson('/api/mobile/v1/customers?search=699000111')->assertJsonCount(0, 'data');
        $this->getJson('/api/mobile/v1/customers?search=a')->assertUnprocessable();
        $this->getJson("/api/mobile/v1/customers/{$foreign->id}")->assertNotFound();
    }

    public function test_customer_card_lists_own_quotes_opportunities_and_hides_contact_data_when_requested(): void
    {
        $quote = $this->quote();
        $this->customer->update(['do_not_contact' => true]);
        Sanctum::actingAs($this->commercial, ['mobile']);

        $this->getJson("/api/mobile/v1/customers/{$this->customer->id}")->assertOk()
            ->assertJsonPath('data.customer.phone', null)
            ->assertJsonPath('data.customer.email', null)
            ->assertJsonPath('data.customer.tax_id', 'B12345678')
            ->assertJsonPath('data.opportunities.0.code', 'OPP-1')
            ->assertJsonPath('data.quotes.0.id', $quote->id)
            ->assertJsonPath('data.quotes.0.can_accept', true)
            ->assertJsonPath('data.quotes.0.title', 'Autoconsumo nave');
        $timeline = collect($this->getJson("/api/mobile/v1/customers/{$this->customer->id}")->json('data.timeline'));
        $this->assertContains(['type' => 'quote', 'id' => $quote->id], $timeline->pluck('target')->all());

        $this->getJson('/api/mobile/v1/commercial/dashboard')->assertOk()->assertJsonPath('data.leads.0.quotes.0.id', $quote->id);
    }

    public function test_quote_detail_and_pdf_are_only_for_the_owner(): void
    {
        $quote = $this->quote();
        Sanctum::actingAs($this->commercial, ['mobile']);

        $this->getJson("/api/mobile/v1/quotes/{$quote->id}")->assertOk()
            ->assertJsonCount(2, 'data.lines')
            ->assertJsonPath('data.totals.total', 133.1)
            ->assertJsonPath('data.totals.taxes.0.rate', 21)
            ->assertJsonPath('data.totals.taxes.0.base', 110)
            ->assertJsonPath('data.acceptance.can_accept', true)
            ->assertJsonPath('data.accepted', null);
        $this->get("/api/mobile/v1/quotes/{$quote->id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');

        Sanctum::actingAs(User::factory()->create(['role' => 'commercial']), ['mobile']);
        $this->getJson("/api/mobile/v1/quotes/{$quote->id}")->assertNotFound();
        $this->get("/api/mobile/v1/quotes/{$quote->id}/pdf")->assertNotFound();
    }

    public function test_customer_accepts_and_signs_in_person_idempotently(): void
    {
        $quote = $this->quote();
        Sanctum::actingAs($this->commercial, ['mobile']);
        $payload = $this->acceptance($quote);
        $key = (string) Str::uuid();

        $this->withHeader('Idempotency-Key', $key)->post("/api/mobile/v1/quotes/{$quote->id}/acceptance", $payload, ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.status', 'accepted')
            ->assertJsonPath('data.accepted.channel', 'in_person')
            ->assertJsonPath('data.accepted.signed_by_name', 'Ana López')
            ->assertJsonPath('data.acceptance.can_accept', false);

        $quote->refresh();
        $history = $quote->statusHistory()->where('to_status', 'accepted')->firstOrFail();
        $this->assertSame('in_person', $history->channel);
        Storage::disk(config('filesystems.private'))->assertExists($history->proof_path);
        $this->assertDatabaseHas('customer_document_acceptances', ['document_type' => 'quote', 'document_id' => $quote->id, 'person_id' => $this->customer->id, 'document_version' => $payload['expected_version']]);
        $this->assertDatabaseHas('customer_portal_events', ['person_id' => $this->customer->id, 'event_type' => 'document_accepted_in_person']);
        $this->assertSame('won', $this->opportunity->refresh()->stage);

        // La oficina ve la firma en la web; otro comercial no.
        $download = route('quotes.paper-acceptance.download', [$quote, $history]);
        $this->actingAs(User::factory()->create(['role' => 'admin']), 'web')->get($download)->assertOk()->assertDownload('firma-'.$quote->number.'.png');
        $this->actingAs(User::factory()->create(['role' => 'commercial']), 'web')->get($download)->assertForbidden();
        Sanctum::actingAs($this->commercial, ['mobile']);

        // Reintento desde la cola sin conexión con otra clave: misma versión y canal → 200 sin duplicar.
        $this->withHeader('Idempotency-Key', (string) Str::uuid())->post("/api/mobile/v1/quotes/{$quote->id}/acceptance", [...$payload, 'signature' => UploadedFile::fake()->image('firma.png')], ['Accept' => 'application/json'])
            ->assertOk();
        $this->assertSame(1, CustomerDocumentAcceptance::count());
        $this->assertSame(1, $quote->statusHistory()->where('to_status', 'accepted')->count());
    }

    public function test_acceptance_rejects_changed_documents_other_channels_and_unaccepted_states(): void
    {
        Sanctum::actingAs($this->commercial, ['mobile']);
        $quote = $this->quote();
        $payload = $this->acceptance($quote);
        $quote->lines()->first()->update(['description' => 'Placas (modificado)']);
        $this->withHeader('Idempotency-Key', (string) Str::uuid())->post("/api/mobile/v1/quotes/{$quote->id}/acceptance", $payload, ['Accept' => 'application/json'])
            ->assertStatus(409);
        $this->assertSame('sent', $quote->refresh()->status);

        $draft = $this->quote(['status' => 'draft']);
        $this->withHeader('Idempotency-Key', (string) Str::uuid())->post("/api/mobile/v1/quotes/{$draft->id}/acceptance", $this->acceptance($draft), ['Accept' => 'application/json'])
            ->assertUnprocessable();

        $expired = $this->quote(['valid_until' => today()->subDay()]);
        $this->getJson("/api/mobile/v1/quotes/{$expired->id}")->assertJsonPath('data.status', 'expired')->assertJsonPath('data.acceptance.can_accept', false);

        $paper = $this->quote(['status' => 'accepted']);
        $paper->statusHistory()->create(['to_status' => 'accepted', 'from_status' => 'sent', 'channel' => 'paper', 'changed_at' => now()]);
        $this->withHeader('Idempotency-Key', (string) Str::uuid())->post("/api/mobile/v1/quotes/{$paper->id}/acceptance", $this->acceptance($paper), ['Accept' => 'application/json'])
            ->assertStatus(409);

        $this->withHeader('Idempotency-Key', (string) Str::uuid())->post("/api/mobile/v1/quotes/{$quote->id}/acceptance", $this->acceptance($quote, ['accepted_at' => now()->addDay()->toIso8601String()]), ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors(['accepted_at']);
    }

    public function test_notifications_link_to_own_quotes_and_customers_only(): void
    {
        $quote = $this->quote();
        $foreign = Person::create(['category' => 'customer', 'first_name' => 'Otro', 'country' => 'Spain']);
        foreach ([['quote_id' => $quote->id], ['person_id' => $this->customer->id], ['person_id' => $foreign->id]] as $data) {
            $this->commercial->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'test', 'data' => ['message' => 'Aviso', ...$data]]);
        }
        Sanctum::actingAs($this->commercial, ['mobile']);

        $targets = collect($this->getJson('/api/mobile/v1/notifications')->assertOk()->json('data'))->pluck('target');
        $this->assertContains(['type' => 'quote', 'id' => $quote->id], $targets->all());
        $this->assertContains(['type' => 'customer', 'id' => $this->customer->id], $targets->all());
        $this->assertContains(null, $targets->all());
    }
}
