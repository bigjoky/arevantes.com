<?php

namespace Tests\Feature;

use App\Models\Installation;
use App\Models\Opportunity;
use App\Models\Person;
use App\Models\SalesDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GlobalSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_commercial_user_can_search_customers_installations_and_sales(): void
    {
        $user = User::factory()->create(['role' => 'commercial']);
        $customer = Person::create(['category' => 'customer', 'company_name' => 'Buscador Solar SL', 'first_name' => 'Ana']);
        Installation::create(['person_id' => $customer->id, 'commercial_user_id' => $user->id, 'project_reference' => 'BUSCADOR-77', 'site_name' => 'Buscador Solar', 'site_address_line_1' => 'Calle Luz', 'site_city' => 'Córdoba', 'site_country' => 'Spain', 'service_type' => 'solar_pv', 'status' => 'active']);
        SalesDocument::create(['type' => 'invoice', 'person_id' => $customer->id, 'number' => 'FAC-BUSCADOR-77', 'status' => 'issued', 'issue_date' => now(), 'subtotal' => 100, 'discount_amount' => 0, 'tax_amount' => 21, 'amount' => 121, 'paid_amount' => 0, 'customer_snapshot' => []]);
        Opportunity::create(['person_id' => $customer->id, 'owner_user_id' => $user->id, 'code' => 'OPP-BUSCADOR-77', 'title' => 'Buscador opportunity', 'stage' => 'new', 'probability' => 10, 'estimated_value' => 5000]);

        $foreign = Person::create(['category' => 'customer', 'company_name' => 'Buscador Ajeno SL', 'first_name' => 'Eva']);
        Opportunity::create(['person_id' => $foreign->id, 'owner_user_id' => User::factory()->create(['role' => 'commercial'])->id, 'code' => 'OPP-BUSCADOR-88', 'title' => 'Buscador ajena', 'stage' => 'new', 'probability' => 10, 'estimated_value' => 5000]);

        foreach (['BUSCADOR', 'buscador', 'Buscador', 'Buscadór'] as $term) {
            $response = $this->actingAs($user)->getJson(route('global-search', ['q' => $term]));
            $response->assertOk()->assertJsonCount(3, 'results')->assertJsonMissing(['title' => 'Buscador Ajeno SL'])->assertJsonMissing(['title' => 'OPP-BUSCADOR-88 · Buscador ajena']);
            $this->assertEqualsCanonicalizing(['Customers', 'Opportunities', 'Installations'], collect($response->json('results'))->pluck('group')->all());
        }

        // «_» y «%» se buscan tal cual, no como comodines.
        $this->getJson(route('global-search', ['q' => 'BUSCADOR_77']))->assertOk()->assertJsonCount(0, 'results');
    }

    public function test_accents_are_ignored_in_both_directions(): void
    {
        $user = User::factory()->create(['role' => 'commercial']);
        Person::forceCreate(['category' => 'customer', 'company_name' => 'Instalaciones Núñez Córdoba SL', 'first_name' => 'Ángel', 'owner_user_id' => $user->id]);

        foreach (['cordoba', 'CÓRDOBA', 'nunez', 'NÚÑEZ', 'angel', 'Ángel'] as $term) {
            $this->actingAs($user)->getJson(route('global-search', ['q' => $term]))->assertOk()->assertJsonCount(1, 'results');
        }
        foreach (['cordoba', 'CÓRDOBA', 'angel'] as $term) {
            $this->get('/people?'.http_build_query(['search' => $term]))->assertOk()->assertInertia(fn (Assert $page) => $page->where('people.total', 1));
        }
    }

    public function test_technician_search_does_not_expose_customer_or_financial_results(): void
    {
        $user = User::factory()->create(['role' => 'technician']);
        $customer = Person::create(['category' => 'customer', 'company_name' => 'Privado Solar SL', 'first_name' => 'Ana']);
        Installation::create(['person_id' => $customer->id, 'technician_user_id' => $user->id, 'project_reference' => 'PRIVADO-88', 'site_name' => 'Privado Solar', 'site_address_line_1' => 'Calle Luz', 'site_city' => 'Córdoba', 'site_country' => 'Spain', 'service_type' => 'solar_pv', 'status' => 'active']);
        SalesDocument::create(['type' => 'invoice', 'person_id' => $customer->id, 'number' => 'FAC-PRIVADO-88', 'status' => 'issued', 'issue_date' => now(), 'subtotal' => 100, 'discount_amount' => 0, 'tax_amount' => 21, 'amount' => 121, 'paid_amount' => 0, 'customer_snapshot' => []]);

        $results = $this->actingAs($user)->getJson(route('global-search', ['q' => 'PRIVADO']))->assertOk()->json('results');
        $this->assertSame(['Installations'], collect($results)->pluck('group')->unique()->values()->all());
    }
}
