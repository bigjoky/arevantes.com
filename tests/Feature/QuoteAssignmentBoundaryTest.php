<?php

namespace Tests\Feature;

use App\Models\DocumentDelivery;
use App\Models\Opportunity;
use App\Models\Permission;
use App\Models\Person;
use App\Models\Quote;
use App\Models\QuoteStatusHistory;
use App\Models\User;
use App\Services\Customers\CustomerProfile;
use App\Services\Customers\CustomerWorkspace;
use App\Services\Security\PermissionResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class QuoteAssignmentBoundaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_commercial_sees_quotes_of_their_opportunities_but_not_of_others(): void
    {
        $commercial = User::factory()->create(['role' => 'commercial']);
        $other = User::factory()->create(['role' => 'commercial']);
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Synthetic']);
        $opportunity = Opportunity::create(['person_id' => $customer->id, 'owner_user_id' => $commercial->id, 'code' => 'SYN-OPP', 'title' => 'Synthetic', 'stage' => 'qualified', 'probability' => 30, 'estimated_value' => 100]);
        $foreignOpportunity = Opportunity::create(['person_id' => $customer->id, 'owner_user_id' => $other->id, 'code' => 'SYN-OTHER', 'title' => 'Synthetic other', 'stage' => 'qualified', 'probability' => 30, 'estimated_value' => 100]);
        Quote::create(['person_id' => $customer->id, 'opportunity_id' => $opportunity->id, 'number' => 'OWN-QUOTE-2026', 'status' => 'accepted', 'issue_date' => today(), 'amount' => 100, 'customer_snapshot' => []]);
        Quote::create(['person_id' => $customer->id, 'opportunity_id' => $foreignOpportunity->id, 'number' => 'SECRET-QUOTE-2026', 'status' => 'accepted', 'issue_date' => today(), 'amount' => 100, 'customer_snapshot' => []]);

        $this->actingAs($commercial)->get(route('execution.projects.create'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('quotes', 1)->where('quotes.0.number', 'OWN-QUOTE-2026'));
        $this->get(route('opportunities.show', $opportunity))->assertOk()->assertSee('OWN-QUOTE-2026')->assertDontSee('SECRET-QUOTE-2026');
        $this->get(route('quotes.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('quotes.data', 1)->where('quotes.data.0.number', 'OWN-QUOTE-2026'));
        $this->get(route('people.show', $customer))->assertOk()->assertSee('OWN-QUOTE-2026')->assertDontSee('SECRET-QUOTE-2026');
        $profile = app(CustomerProfile::class)->build($customer, $commercial);
        $this->assertCount(1, $profile['quotes']);
        $this->assertStringNotContainsString('SECRET-QUOTE-2026', json_encode($profile['timeline'], JSON_THROW_ON_ERROR));
        $request = Request::create('/synthetic');
        $request->setUserResolver(fn () => $commercial);
        $workspace = app(CustomerWorkspace::class)->detail($customer, $request);
        $this->assertStringNotContainsString('SECRET-QUOTE-2026', json_encode($workspace, JSON_THROW_ON_ERROR));
        $this->actingAs($admin)->get(route('execution.projects.create'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('quotes', 2));
    }

    public function test_quote_filters_only_offer_customers_and_authors_of_visible_quotes(): void
    {
        $users = User::factory()->count(2)->create(['role' => 'commercial']);
        foreach ($users as $i => $user) {
            $customer = Person::create(['category' => 'customer', 'first_name' => 'FILTRO-'.$i]);
            Quote::create(['person_id' => $customer->id, 'created_by' => $user->id, 'number' => 'FILTER-'.$i, 'status' => 'draft', 'issue_date' => today(), 'amount' => 100, 'customer_snapshot' => []]);
        }

        $this->actingAs($users[0])->get(route('quotes.index'))->assertOk()->assertDontSee('FILTRO-1')
            ->assertInertia(fn (Assert $page) => $page->has('customers', 1)->where('customers.0.first_name', 'FILTRO-0')->has('owners', 1)->where('owners.0.id', $users[0]->id));
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('quotes.index'))
            ->assertInertia(fn (Assert $page) => $page->has('customers', 2)->has('owners', 2));
    }

    public function test_non_admin_cannot_access_or_modify_quotes_of_other_commercials(): void
    {
        Mail::fake();
        $first = User::factory()->create(['role' => 'commercial']);
        $second = User::factory()->create(['role' => 'commercial']);
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Synthetic']);
        $quotes = collect([$first->id, $second->id, null])->map(fn ($creator, $i) => Quote::create([
            'person_id' => $customer->id, 'created_by' => $creator, 'number' => 'ASSIGN-QUOTE-'.$i,
            'status' => 'draft', 'issue_date' => today(), 'amount' => 100, 'customer_snapshot' => [],
        ]));

        $this->actingAs($first)->get(route('quotes.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('quotes.data', 1)->where('quotes.data.0.id', $quotes[0]->id));
        $this->get(route('quotes.show', $quotes[0]))->assertOk();
        $this->get('/quotes/99999999')->assertForbidden();
        $this->get(route('quotes.create'))->assertOk();
        foreach ([$quotes[1], $quotes[2]] as $quote) {
            $this->get(route('quotes.show', $quote))->assertForbidden();
            $this->get(route('quotes.edit', $quote))->assertForbidden();
            $this->get(route('quotes.pdf', $quote))->assertForbidden();
            $this->put(route('quotes.document.update', $quote), [])->assertForbidden();
            $this->patch(route('quotes.status.update', $quote), ['status' => 'sent'])->assertForbidden();
            $this->post(route('quotes.duplicate', $quote), [])->assertForbidden();
            $this->post(route('quotes.send', $quote), [])->assertForbidden();
            $this->delete(route('quotes.destroy', $quote))->assertForbidden();
            $this->post(route('quotes.paper-acceptance', $quote), [])->assertForbidden();
            $this->post(route('quotes.convert', $quote), [])->assertForbidden();
            $this->post(route('quotes.project.store', $quote), [])->assertForbidden();
            $this->assertDatabaseHas('quotes', ['id' => $quote->id, 'status' => 'draft']);
        }
        $delivery = DocumentDelivery::create(['quote_id' => $quotes[1]->id, 'recipient_email' => 'synthetic@example.test', 'token_hash' => hash('sha256', 'synthetic'), 'status' => 'pending', 'expires_at' => now()->addDay()]);
        $history = QuoteStatusHistory::create(['quote_id' => $quotes[1]->id, 'to_status' => 'accepted', 'channel' => 'paper', 'changed_at' => now()]);
        $this->get(route('quotes.deliveries.pdf', [$quotes[1], $delivery]))->assertForbidden();
        $this->get(route('quotes.paper-acceptance.download', [$quotes[1], $history]))->assertForbidden();
        $foreignOpportunity = Opportunity::create(['person_id' => $customer->id, 'owner_user_id' => $second->id, 'code' => 'SYN-FOREIGN', 'title' => 'Synthetic', 'stage' => 'qualified', 'probability' => 30, 'estimated_value' => 100]);
        $this->post(route('quotes.store'), ['opportunity_id' => $foreignOpportunity->id])->assertForbidden();
        $this->post(route('quotes.store'), ['person_id' => Person::create(['category' => 'customer', 'first_name' => 'Unassigned'])->id])->assertForbidden();
        $this->actingAs($second)->get(route('quotes.show', $quotes[1]))->assertOk();
        $this->get(route('quotes.show', $quotes[0]))->assertForbidden();
        $technician = User::factory()->create(['role' => 'technician']);
        $technician->permissionOverrides()->attach(Permission::where('key', 'manage-quotes')->firstOrFail(), ['allowed' => true]);
        $this->actingAs($technician)->get(route('quotes.show', $quotes[0]))->assertForbidden();
        $this->assertDatabaseCount('quotes', 3);
        Mail::assertNothingOutgoing();
    }

    public function test_administrator_requires_the_existing_quote_permission(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Synthetic']);
        $quote = Quote::create(['person_id' => $customer->id, 'created_by' => $admin->id, 'number' => 'ASSIGN-ADMIN', 'status' => 'draft', 'issue_date' => today(), 'amount' => 100, 'customer_snapshot' => []]);
        $this->actingAs($admin)->get(route('quotes.index'))->assertOk();
        $this->get(route('quotes.show', $quote))->assertOk();
        $this->get(route('quotes.pdf', $quote))->assertOk();
        $permission = Permission::where('key', 'manage-quotes')->firstOrFail();
        $admin->permissionOverrides()->attach($permission, ['allowed' => false]);
        $this->app->forgetInstance(PermissionResolver::class);
        $this->get(route('quotes.index'))->assertForbidden();
    }

    public function test_authorized_administrator_can_create_a_quote(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Synthetic']);
        $this->actingAs($admin)->post(route('quotes.store'), [
            'person_id' => $customer->id,
            'issue_date' => today()->toDateString(),
            'lines' => [['description' => 'Synthetic', 'quantity' => 1, 'unit_price' => 100, 'discount_percent' => 0, 'tax_percent' => 21]],
        ])->assertRedirect();
        $this->assertDatabaseHas('quotes', ['person_id' => $customer->id, 'created_by' => $admin->id, 'status' => 'draft']);
    }
}
