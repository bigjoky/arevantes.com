<?php

namespace Tests\Feature;

use App\Models\Opportunity;
use App\Models\Permission;
use App\Models\Person;
use App\Models\User;
use App\Services\Security\PermissionResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CustomerAssignmentBoundaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_non_admin_cannot_access_customers_through_web_routes_without_assignment(): void
    {
        Mail::fake();
        $first = User::factory()->create(['role' => 'commercial']);
        $second = User::factory()->create(['role' => 'commercial']);
        $customers = collect(['Synthetic own link', 'Synthetic other link', 'Synthetic unassigned'])->map(fn ($name) => Person::create(['category' => 'customer', 'first_name' => $name]));
        foreach ([$first, $second] as $index => $owner) {
            Opportunity::create(['person_id' => $customers[$index]->id, 'owner_user_id' => $owner->id, 'code' => 'CUST-OPP-'.$index, 'title' => 'Synthetic', 'stage' => 'qualified', 'probability' => 30, 'estimated_value' => 100]);
        }
        $archived = Person::create(['category' => 'customer', 'first_name' => 'Synthetic archived']);
        $archived->delete();

        $this->actingAs($first)->get(route('people.index'))->assertForbidden();
        $this->get('/people/99999999')->assertForbidden();
        $this->get(route('people.create'))->assertForbidden();
        $this->post(route('people.store'), ['first_name' => 'New'])->assertForbidden();
        $this->get(route('crm-customers.lookup', ['phone' => '600000000']))->assertForbidden();
        foreach ($customers as $customer) {
            $this->get(route('people.show', $customer))->assertForbidden();
            $this->get(route('people.edit', $customer))->assertForbidden();
            $this->put(route('people.update', $customer), ['first_name' => 'Changed'])->assertForbidden();
            $this->delete(route('people.destroy', $customer))->assertForbidden();
            $this->post(route('people.contacts.store', $customer), [])->assertForbidden();
            $this->post(route('people.tags.store', $customer), [])->assertForbidden();
            $this->post(route('people.consents.store', $customer), [])->assertForbidden();
            $this->post(route('people.merge', $customer), [])->assertForbidden();
            $this->post(route('people.portal.invite', $customer), [])->assertForbidden();
            $this->assertDatabaseHas('people', ['id' => $customer->id, 'first_name' => $customer->first_name, 'deleted_at' => null]);
        }
        $this->post(route('people.restore', $archived->id))->assertForbidden();
        $this->assertSoftDeleted('people', ['id' => $archived->id]);
        $this->actingAs($second)->get(route('people.show', $customers[1]))->assertForbidden();
        Mail::assertNothingOutgoing();
    }

    public function test_administrator_can_read_and_archive_but_an_individual_denial_still_applies(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Synthetic']);
        $this->actingAs($admin)->get(route('people.index'))->assertOk();
        $this->get(route('people.show', $customer))->assertOk();
        $this->delete(route('people.destroy', $customer))->assertRedirect();
        $this->assertSoftDeleted('people', ['id' => $customer->id]);
        $permission = Permission::where('key', 'manage-customers')->firstOrFail();
        $admin->permissionOverrides()->attach($permission, ['allowed' => false]);
        $this->app->forgetInstance(PermissionResolver::class);
        $this->get(route('people.index'))->assertForbidden();
    }

    public function test_guest_still_reaches_authentication_middleware(): void
    {
        $this->get('/people/99999999')->assertRedirect(route('login'));
        $this->get('/quotes/99999999')->assertRedirect(route('login'));
        $this->get('/opportunities/99999999')->assertRedirect(route('login'));
    }
}
