<?php

namespace Tests\Feature\Api;

use App\Models\CommercialVisit;
use App\Models\Installation;
use App\Models\Opportunity;
use App\Models\Person;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** SEC-ASSIGN-07: capturing a lead never touches a customer another commercial works on. */
class CommercialLeadOwnershipTest extends TestCase
{
    use RefreshDatabase;

    private const MESSAGE = 'Ese cliente lo lleva otro comercial. Pide a la oficina que te lo asigne.';

    private const TABLES = ['people', 'opportunities', 'crm_activities', 'commercial_visits', 'customer_consents', 'mobile_operations'];

    /** @return array<string, array{array<string, string>, string}> */
    public static function contacts(): array
    {
        return [
            'same mobile' => [['phone' => '+34 612 345 678'], 'phone'],
            'same email' => [['email' => 'AJENO@example.test'], 'email'],
            'new mobile, same email' => [['phone' => '699999999', 'email' => 'ajeno@example.test'], 'email'],
        ];
    }

    #[DataProvider('contacts')]
    public function test_a_customer_of_another_commercial_is_rejected_unchanged(array $contact, string $field): void
    {
        [$user, $other] = User::factory()->count(2)->create(['role' => 'commercial']);
        $customer = $this->customer();
        $this->opportunity($customer, $other);
        $visit = $this->visit($user);
        $before = $this->snapshot();
        config(['app.debug' => false]);

        foreach (['/api/mobile/v1/commercial/leads', "/api/mobile/v1/commercial/field/visits/{$visit->id}/convert"] as $url) {
            $response = $this->capture($user, $contact, $url)->assertForbidden()->assertJsonPath('message', self::MESSAGE);
            foreach (['Ajeno', '612345678', 'ajeno@example.test'] as $private) {
                $this->assertStringNotContainsString($private, (string) $response->getContent());
            }
        }
        $this->actingAs($user)->from('/commercial-field')->post("/commercial-field/visits/{$visit->id}/convert", $this->payload($contact))
            ->assertRedirect('/commercial-field')->assertSessionHasErrors([$field => self::MESSAGE]);

        $this->assertSame($before, $this->snapshot());
    }

    public function test_an_installation_or_a_quote_also_makes_the_customer_foreign(): void
    {
        [$user, $other] = User::factory()->count(2)->create(['role' => 'commercial']);
        $customer = $this->customer();
        $installation = Installation::create(['person_id' => $customer->id, 'commercial_user_id' => $other->id, 'service_type' => 'solar', 'status' => 'approved', 'site_address_line_1' => 'Calle Sol 1']);
        $this->capture($user, ['phone' => '612345678'])->assertForbidden();

        $installation->update(['commercial_user_id' => null]);
        $quote = Quote::create(['person_id' => $customer->id, 'created_by' => $other->id, 'number' => 'Q-1', 'status' => 'draft', 'amount' => 0, 'issue_date' => today()]);
        $this->capture($user, ['phone' => '612345678'])->assertForbidden();

        $quote->update(['created_by' => null]);
        $this->capture($user, ['phone' => '612345678'])->assertCreated();
    }

    public function test_a_customer_registered_by_another_commercial_is_foreign_and_captures_are_kept(): void
    {
        [$user, $other] = User::factory()->count(2)->create(['role' => 'commercial']);
        $customer = $this->customer();
        $customer->forceFill(['owner_user_id' => $other->id])->save();
        $this->capture($user, ['phone' => '612345678'])->assertForbidden();
        $this->capture($user, ['email' => 'ajeno@example.test'])->assertForbidden();

        $customer->forceFill(['owner_user_id' => null])->save();
        $this->capture($user, ['phone' => '612345678'])->assertCreated();
        $this->assertSame($user->id, $customer->fresh()->owner_user_id);
        $this->capture($user, ['phone' => '688888888'])->assertCreated();
        $this->assertSame($user->id, Person::latest('id')->first()->owner_user_id);
    }

    public function test_the_same_request_succeeds_once_the_office_reassigns_the_customer(): void
    {
        [$user, $other] = User::factory()->count(2)->create(['role' => 'commercial']);
        $customer = $this->customer();
        $opportunity = $this->opportunity($customer, $other);
        $key = (string) Str::uuid();
        $payload = $this->payload(['phone' => '612345678']);
        Sanctum::actingAs($user, ['mobile']);
        $this->withHeader('Idempotency-Key', $key)->postJson('/api/mobile/v1/commercial/leads', $payload)->assertForbidden();
        $opportunity->update(['owner_user_id' => $user->id]);
        $this->withHeader('Idempotency-Key', $key)->postJson('/api/mobile/v1/commercial/leads', $payload)->assertCreated()->assertJsonPath('data.person_id', $customer->id);
    }

    public function test_own_unassigned_and_administrator_captures_keep_working(): void
    {
        [$user, $other] = User::factory()->count(2)->create(['role' => 'commercial']);
        $customer = $this->customer();
        $this->capture($user, ['email' => 'ajeno@example.test'])->assertCreated()->assertJsonPath('data.person_id', $customer->id);
        $this->capture($user, ['phone' => '612345678'])->assertCreated()->assertJsonPath('data.person_id', $customer->id);
        $this->capture($other, ['phone' => '612345678'])->assertForbidden();
        $this->capture(User::factory()->create(['role' => 'admin']), ['phone' => '612345678'])->assertCreated();
        $this->capture($other, ['phone' => '688888888', 'email' => 'nuevo@example.test'])->assertCreated();
        $this->assertDatabaseCount('people', 2);
    }

    private function customer(): Person
    {
        return Person::create(['category' => 'customer', 'first_name' => 'Ajeno', 'phone' => '612345678', 'email' => 'ajeno@example.test', 'country' => 'Spain']);
    }

    private function opportunity(Person $customer, User $owner): Opportunity
    {
        return Opportunity::create(['person_id' => $customer->id, 'owner_user_id' => $owner->id, 'code' => 'OPP-1', 'title' => 'Autoconsumo', 'stage' => 'new', 'probability' => 10, 'estimated_value' => 0]);
    }

    private function visit(User $user): CommercialVisit
    {
        return CommercialVisit::create(['client_uuid' => (string) Str::uuid(), 'user_id' => $user->id, 'visited_at' => now()->subMinute(), 'prospect_type' => 'residential', 'outcome' => 'interested']);
    }

    /** @param array<string, string> $contact */
    private function capture(User $user, array $contact, string $url = '/api/mobile/v1/commercial/leads'): TestResponse
    {
        Sanctum::actingAs($user, ['mobile']);

        return $this->withHeader('Idempotency-Key', (string) Str::uuid())->postJson($url, $this->payload($contact));
    }

    /**
     * @param  array<string, string>  $contact
     * @return array<string, mixed>
     */
    private function payload(array $contact): array
    {
        return ['client_uuid' => (string) Str::uuid(), 'first_name' => 'Cambiado', 'preferred_contact_channel' => 'phone', 'consent_status' => 'denied', 'service_interest' => 'solar_photovoltaic',
            'source' => 'outbound', 'visited_at' => now()->subMinute()->toISOString(), 'next_action_at' => now()->addDay()->toISOString(), ...$contact];
    }

    private function snapshot(): string
    {
        return (string) json_encode(collect(self::TABLES)->mapWithKeys(fn (string $table) => [$table => DB::table($table)->orderBy('id')->get()]));
    }
}
