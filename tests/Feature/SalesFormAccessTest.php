<?php

namespace Tests\Feature;

use App\Models\Installation;
use App\Models\Opportunity;
use App\Models\Person;
use App\Models\Quote;
use App\Models\SalesDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** SEC-ASSIGN-FORMS: sales forms offer, and accept, only the user's own customers and installations. */
class SalesFormAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $commercial;

    private User $colleague;

    /** @var array<string, array{Person, Installation}> */
    private array $records;

    protected function setUp(): void
    {
        parent::setUp();
        $this->commercial = User::factory()->create(['role' => 'commercial']);
        $this->colleague = User::factory()->create(['role' => 'commercial']);
        foreach (['PROPIO' => $this->commercial, 'AJENO' => $this->colleague] as $name => $owner) {
            $person = Person::create(['category' => 'customer', 'first_name' => 'CLIENTE-'.$name]);
            $person->forceFill(['owner_user_id' => $owner->id])->save();
            $this->records[$name] = [$person, Installation::create(['project_reference' => 'OBRA-'.$name, 'person_id' => $person->id, 'commercial_user_id' => $owner->id, 'service_type' => 'solar', 'status' => 'survey_booked', 'site_address_line_1' => 'Calle Prueba 1'])];
        }
    }

    /** @return array<string, mixed> */
    private function payload(Person $person, ?Installation $installation = null): array
    {
        return ['type' => 'invoice', 'person_id' => $person->id, 'installation_id' => $installation?->id, 'issue_date' => '2026-12-23', 'change_note' => 'Ajuste de prueba',
            'lines' => [['client_key' => 'a', 'description' => 'Servicio', 'quantity' => 1, 'unit_price' => 100, 'discount_percent' => 0, 'tax_percent' => 21]]];
    }

    public function test_forms_only_list_own_customers_and_installations(): void
    {
        [$foreign, $foreignSite] = $this->records['AJENO'];
        $admin = User::factory()->create(['role' => 'admin']);
        foreach (['/quotes/create', '/sales/create'] as $url) {
            $this->actingAs($this->commercial)->get("$url?customer={$foreign->id}&installation={$foreignSite->id}")->assertOk()
                ->assertDontSee('CLIENTE-AJENO')->assertDontSee('OBRA-AJENO')
                ->assertInertia(fn ($page) => $page->has('customers', 1)->has('installations', 1)->where('customers.0.first_name', 'CLIENTE-PROPIO')->where('installations.0.project_reference', 'OBRA-PROPIO')->where('defaultCustomerId', null));
            $this->actingAs($admin)->get("$url?customer={$foreign->id}")->assertInertia(fn ($page) => $page->has('customers', 2)->has('installations', 2)->where('defaultCustomerId', $foreign->id));
        }
        $opportunity = Opportunity::create(['person_id' => $foreign->id, 'owner_user_id' => $this->colleague->id, 'code' => 'OPP-AJENA', 'title' => 'Ajena', 'stage' => 'new']);
        $this->actingAs($this->commercial)->get('/quotes/create?opportunity='.$opportunity->id)->assertForbidden();
    }

    public function test_saving_rejects_foreign_customers_and_installations(): void
    {
        [$own, $ownSite] = $this->records['PROPIO'];
        [$foreign, $foreignSite] = $this->records['AJENO'];
        $this->actingAs($this->commercial);
        foreach (['/quotes', '/sales'] as $url) {
            $this->post($url, $this->payload($foreign))->assertForbidden();
            $this->post($url, $this->payload($own, $foreignSite))->assertForbidden();
        }
        $this->assertSame([0, 0], [Quote::count(), SalesDocument::count()]);
        foreach (['/quotes', '/sales'] as $url) {
            $this->post($url, $this->payload($own, $ownSite))->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->assertSame([1, 1], [Quote::count(), SalesDocument::count()]);

        foreach (['/quotes/'.Quote::firstOrFail()->id, '/sales/'.SalesDocument::firstOrFail()->id] as $url) {
            $this->put($url, $this->payload($foreign))->assertForbidden();
            $this->put($url, $this->payload($own, $foreignSite))->assertForbidden();
            $this->get("$url/edit")->assertOk()->assertDontSee('CLIENTE-AJENO')->assertDontSee('OBRA-AJENO');
        }
        $this->assertSame([$ownSite->id, $ownSite->id], [Quote::firstOrFail()->installation_id, SalesDocument::firstOrFail()->installation_id]);
    }

    public function test_a_foreign_sales_draft_cannot_be_edited(): void
    {
        [$foreign] = $this->records['AJENO'];
        $this->actingAs($this->colleague)->post('/sales', $this->payload($foreign))->assertSessionHasNoErrors();
        $url = '/sales/'.SalesDocument::firstOrFail()->id;
        $this->actingAs($this->commercial)->get("$url/edit")->assertForbidden();
        $this->put($url, $this->payload($foreign))->assertForbidden();
        $this->actingAs($this->colleague)->put($url, $this->payload($foreign))->assertRedirect()->assertSessionHasNoErrors();
    }

    public function test_a_document_keeps_the_installation_it_already_has(): void
    {
        [$own] = $this->records['PROPIO'];
        $loose = Installation::create(['project_reference' => 'OBRA-SUELTA', 'service_type' => 'solar', 'status' => 'survey_booked', 'site_address_line_1' => 'Calle Prueba 2']);
        $this->actingAs(User::factory()->create(['role' => 'admin']))->post('/sales', $this->payload($own, $loose))->assertSessionHasNoErrors();
        $url = '/sales/'.SalesDocument::firstOrFail()->id;
        $this->actingAs($this->commercial)->get("$url/edit")->assertSee('OBRA-SUELTA');
        $this->put($url, $this->payload($own, $loose))->assertRedirect()->assertSessionHasNoErrors();
    }
}
