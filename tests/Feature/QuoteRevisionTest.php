<?php

namespace Tests\Feature;

use App\Mail\DocumentSharedMail;
use App\Models\DocumentDelivery;
use App\Models\Opportunity;
use App\Models\Person;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class QuoteRevisionTest extends TestCase
{
    use RefreshDatabase;

    public function test_rejected_quote_is_revised_on_the_same_opportunity_and_can_still_be_won(): void
    {
        Mail::fake();
        [$user, $opportunity, $quote] = $this->sentQuote();
        $token = $this->sendAndCaptureToken($user, $quote);
        $delivery = DocumentDelivery::firstOrFail();

        $this->post(route('documents.shared.respond', $token), ['response' => 'rejected', 'expected_version' => $delivery->document_version, 'expected_hash' => $delivery->document_hash])->assertRedirect();
        $this->assertSame('rejected', $quote->refresh()->status);
        $this->assertSame('lost', $opportunity->refresh()->stage);

        $this->actingAs($user)
            ->post(route('quotes.revision.store', $quote), ['reason' => 'El cliente pide menos paneles'])
            ->assertRedirect(route('quotes.edit', $quote));

        $this->assertSame('draft', $quote->refresh()->status);
        $this->assertSame($opportunity->id, $quote->opportunity_id);
        $this->assertDatabaseHas('quote_status_histories', ['quote_id' => $quote->id, 'from_status' => 'rejected', 'to_status' => 'draft', 'channel' => 'revision', 'changed_by' => $user->id]);
        $opportunity->refresh();
        $this->assertSame('negotiation', $opportunity->stage);
        $this->assertSame(10, $opportunity->probability);
        $this->assertNull($opportunity->lost_reason);
        $this->assertTrue($opportunity->activities()->where('status', 'pending')->exists());

        $this->actingAs($user)->get(route('quotes.edit', $quote))->assertOk();
        $this->actingAs($user)->put(route('quotes.document.update', $quote), [
            'opportunity_id' => $opportunity->id,
            'person_id' => $quote->person_id,
            'issue_date' => today()->toDateString(),
            'valid_until' => today()->addDays(15)->toDateString(),
            'change_note' => 'Reducción de alcance acordada',
            'expected_version' => $quote->version,
            'lines' => [['description' => 'Instalación solar reducida', 'quantity' => 1, 'unit_price' => 800, 'discount_percent' => 0, 'tax_percent' => 21]],
        ])->assertRedirect(route('quotes.show', $quote));
        $this->assertSame(2, $quote->refresh()->version);

        $newToken = $this->sendAndCaptureToken($user, $quote, skip: 1);
        $newDelivery = DocumentDelivery::latest('id')->firstOrFail();
        $this->post(route('documents.shared.respond', $newToken), ['response' => 'accepted', 'expected_version' => $newDelivery->document_version, 'expected_hash' => $newDelivery->document_hash])->assertRedirect();

        $this->assertSame('accepted', $quote->refresh()->status);
        $this->assertSame('won', $opportunity->refresh()->stage);
        $this->assertSame(1, Quote::where('opportunity_id', $opportunity->id)->count());
    }

    public function test_revision_revokes_links_shared_before_reopening(): void
    {
        Mail::fake();
        [$user, $opportunity, $quote] = $this->sentQuote();
        $token = $this->sendAndCaptureToken($user, $quote);

        $this->actingAs($user)->post(route('quotes.revision.store', $quote), ['reason' => 'Cambiar condiciones de pago'])->assertRedirect();

        $this->assertSame('draft', $quote->refresh()->status);
        $this->assertSame('revoked', DocumentDelivery::firstOrFail()->status);
        $this->assertSame('proposal', $opportunity->refresh()->stage);
        $this->get(route('documents.shared.show', $token))->assertGone();
        $this->post(route('documents.shared.respond', $token), ['response' => 'accepted', 'expected_version' => 'x', 'expected_hash' => str_repeat('a', 64)])->assertGone();
    }

    public function test_draft_and_accepted_quotes_cannot_be_reopened_and_a_reason_is_required(): void
    {
        [$user, , $quote] = $this->sentQuote();

        $this->actingAs($user)->post(route('quotes.revision.store', $quote), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAs($user)->post(route('quotes.revision.store', $quote), ['reason' => 'Sin enviar todavía'])->assertSessionHasErrors('status');

        $quote->update(['status' => 'accepted']);
        $this->actingAs($user)->post(route('quotes.revision.store', $quote), ['reason' => 'Intento tras aceptar'])->assertSessionHasErrors('status');
        $this->assertSame('accepted', $quote->refresh()->status);
    }

    public function test_shared_quote_can_be_accepted_on_its_last_valid_day(): void
    {
        Mail::fake();
        [$user, $opportunity, $quote] = $this->sentQuote();
        $quote->update(['valid_until' => today()->toDateString()]);
        $token = $this->sendAndCaptureToken($user, $quote);
        $delivery = DocumentDelivery::firstOrFail();

        $this->get(route('documents.shared.show', $token))->assertOk()->assertInertia(fn ($page) => $page->where('canRespond', true));
        $this->post(route('documents.shared.respond', $token), ['response' => 'accepted', 'expected_version' => $delivery->document_version, 'expected_hash' => $delivery->document_hash])->assertRedirect();

        $this->assertSame('accepted', $quote->refresh()->status);
        $this->assertSame('won', $opportunity->refresh()->stage);
    }

    /** @return array{0: User, 1: Opportunity, 2: Quote} */
    private function sentQuote(): array
    {
        $user = User::factory()->create(['role' => 'commercial']);
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Ana', 'email' => 'ana@example.com']);
        $opportunity = Opportunity::create(['person_id' => $customer->id, 'owner_user_id' => $user->id, 'code' => 'OPP-2026-00200', 'title' => 'Solar installation', 'stage' => 'proposal', 'probability' => 60, 'estimated_value' => 1000]);
        $quote = Quote::create(['opportunity_id' => $opportunity->id, 'person_id' => $customer->id, 'created_by' => $user->id, 'number' => 'PRE-2026-00200', 'version' => 1, 'status' => 'draft', 'approval_status' => 'not_required', 'issue_date' => today()->toDateString(), 'valid_until' => today()->addDays(10)->toDateString(), 'subtotal' => 1000, 'discount_amount' => 0, 'tax_amount' => 210, 'amount' => 1210, 'acceptance_payment_percentage' => 0, 'customer_snapshot' => ['first_name' => 'Ana', 'email' => 'ana@example.com']]);
        $quote->lines()->create(['position' => 1, 'description' => 'Solar installation', 'quantity' => 1, 'unit_price' => 1000, 'discount_percent' => 0, 'tax_percent' => 21, 'subtotal' => 1000, 'discount_amount' => 0, 'tax_amount' => 210, 'total' => 1210]);

        return [$user, $opportunity, $quote];
    }

    private function sendAndCaptureToken(User $user, Quote $quote, int $skip = 0): string
    {
        $this->actingAs($user)->post(route('quotes.send', $quote), ['recipient_email' => 'ana@example.com'])->assertSessionHasNoErrors();
        $urls = [];
        Mail::assertSent(DocumentSharedMail::class, function (DocumentSharedMail $mail) use (&$urls) {
            $urls[] = $mail->url;

            return true;
        });

        return basename(parse_url($urls[$skip], PHP_URL_PATH));
    }
}
