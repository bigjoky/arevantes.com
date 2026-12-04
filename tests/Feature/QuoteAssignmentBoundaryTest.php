<?php

namespace Tests\Feature;

use App\Models\DocumentDelivery;
use App\Models\Installation;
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

    public function test_unassigned_quotes_are_not_preloaded_for_commercial_project_or_opportunity_views(): void
    {
        $commercial = User::factory()->create(['role' => 'commercial']);
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Synthetic']);
        $opportunity = Opportunity::create(['person_id' => $customer->id, 'owner_user_id' => $commercial->id, 'code' => 'SYN-OPP', 'title' => 'Synthetic', 'stage' => 'qualified', 'probability' => 30, 'estimated_value' => 100]);
        Quote::create(['person_id' => $customer->id, 'opportunity_id' => $opportunity->id, 'number' => 'SECRET-QUOTE-2026', 'status' => 'accepted', 'issue_date' => today(), 'amount' => 100, 'customer_snapshot' => []]);

        $this->actingAs($commercial)->get(route('execution.projects.create'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('quotes.total', 0));
        $this->get(route('opportunities.show', $opportunity))->assertOk()->assertDontSee('SECRET-QUOTE-2026');
        $this->get(route('opportunities.index'))->assertOk()->assertDontSee('SECRET-QUOTE-2026');
        $this->actingAs($admin)->get(route('execution.projects.create'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('quotes.total', 1));
    }

    public function test_unassigned_quote_is_not_exposed_by_project_and_installation_details(): void
    {
        $commercial = User::factory()->create(['role' => 'commercial']);
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Synthetic']);
        $installation = Installation::create(['person_id' => $customer->id, 'commercial_user_id' => $commercial->id, 'service_type' => 'solar', 'status' => 'scheduled', 'site_address_line_1' => 'Synthetic', 'project_reference' => 'SYN-PROJECT']);
        Quote::create(['person_id' => $customer->id, 'installation_id' => $installation->id, 'number' => 'SYN-PRIVATE-QUOTE', 'status' => 'accepted', 'issue_date' => today(), 'amount' => 9876, 'customer_snapshot' => []]);
        $this->actingAs($commercial)->get(route('execution.projects.show', $installation))->assertOk()->assertDontSee('SYN-PRIVATE-QUOTE')
            ->assertInertia(fn (Assert $page) => $page->where('permissions.finance', false)
                ->where('journey.blocks', fn ($blocks) => collect($blocks)->firstWhere('key', 'materials')['state'] === 'unavailable'
                    && collect($blocks)->firstWhere('key', 'finance')['state'] === 'unavailable'));
        $this->get(route('execution.projects.show', [$installation, 'tab' => 'quote']))->assertForbidden();
        $this->get(route('execution.projects.show', [$installation, 'tab' => 'costs']))->assertForbidden();
        $this->get(route('installations.show', [$installation, 'tab' => 'manage']))->assertOk()->assertDontSee('SYN-PRIVATE-QUOTE');
        $this->get(route('execution.dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('value', null)->where('valueMissingCount', null));
    }

    public function test_customer_views_and_timeline_do_not_expose_unassigned_quotes(): void
    {
        $commercial = User::factory()->create(['role' => 'commercial']);
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Synthetic']);
        Quote::create(['person_id' => $customer->id, 'number' => 'CUSTOMER-SECRET-QUOTE', 'status' => 'draft', 'issue_date' => today(), 'amount' => 100, 'customer_snapshot' => []]);
        $this->actingAs($commercial)->get(route('people.show', $customer))->assertForbidden();
        $this->get(route('people.show', [$customer, 'tab' => 'quotes']))->assertForbidden();
        $request = Request::create('/synthetic');
        $request->setUserResolver(fn () => $commercial);
        $workspace = app(CustomerWorkspace::class)->detail($customer, $request);
        $this->assertFalse($workspace['permissions']['quotes']);
        $this->assertNull($workspace['domains']['quotes']);
        $profile = app(CustomerProfile::class)->build($customer, $commercial);
        $this->assertFalse($profile['quotes_available']);
        $this->assertCount(0, $profile['quotes']);
        $this->assertStringNotContainsString('CUSTOMER-SECRET-QUOTE', json_encode($profile['timeline'], JSON_THROW_ON_ERROR));
        $this->actingAs($admin)->get(route('people.show', $customer))->assertOk()->assertSee('CUSTOMER-SECRET-QUOTE');
    }

    public function test_non_admin_cannot_access_or_modify_quotes_without_a_verifiable_assignment(): void
    {
        Mail::fake();
        $first = User::factory()->create(['role' => 'commercial']);
        $second = User::factory()->create(['role' => 'commercial']);
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Synthetic']);
        $quotes = collect([$first->id, $second->id, null])->map(fn ($creator, $i) => Quote::create([
            'person_id' => $customer->id, 'created_by' => $creator, 'number' => 'ASSIGN-QUOTE-'.$i,
            'status' => 'draft', 'issue_date' => today(), 'amount' => 100, 'customer_snapshot' => [],
        ]));

        $this->actingAs($first)->get(route('quotes.index'))->assertForbidden();
        $this->get('/quotes/99999999')->assertForbidden();
        $this->get(route('quotes.create'))->assertForbidden();
        $this->post(route('quotes.store'), [])->assertForbidden();
        foreach ($quotes as $quote) {
            $this->get(route('quotes.show', $quote))->assertForbidden();
            $this->get(route('quotes.edit', $quote))->assertForbidden();
            $this->get(route('quotes.pdf', $quote))->assertForbidden();
            $this->put(route('quotes.document.update', $quote), [])->assertForbidden();
            $this->patch(route('quotes.status.update', $quote), ['status' => 'sent'])->assertForbidden();
            $this->post(route('quotes.duplicate', $quote), [])->assertForbidden();
            $this->post(route('quotes.send', $quote), [])->assertForbidden();
            $this->delete(route('quotes.destroy', $quote))->assertForbidden();
            $this->assertDatabaseHas('quotes', ['id' => $quote->id, 'status' => 'draft']);
        }
        $delivery = DocumentDelivery::create(['quote_id' => $quotes[0]->id, 'recipient_email' => 'synthetic@example.test', 'token_hash' => hash('sha256', 'synthetic'), 'status' => 'pending', 'expires_at' => now()->addDay()]);
        $history = QuoteStatusHistory::create(['quote_id' => $quotes[0]->id, 'to_status' => 'accepted', 'channel' => 'paper', 'changed_at' => now()]);
        $this->get(route('quotes.deliveries.pdf', [$quotes[0], $delivery]))->assertForbidden();
        $this->get(route('quotes.paper-acceptance.download', [$quotes[0], $history]))->assertForbidden();
        $this->post(route('quotes.paper-acceptance', $quotes[0]), [])->assertForbidden();
        $this->post(route('quotes.convert', $quotes[0]), [])->assertForbidden();
        $this->post(route('quotes.project.store', $quotes[0]), [])->assertForbidden();
        $this->actingAs($second)->get(route('quotes.show', $quotes[1]))->assertForbidden();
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
