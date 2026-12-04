<?php

namespace Tests\Feature;

use App\Models\CrmActivity;
use App\Models\Opportunity;
use App\Models\Permission;
use App\Models\Person;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OpportunityAssignmentBoundaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_owned_opportunity_does_not_expose_unassigned_related_records(): void
    {
        $owner = User::factory()->create(['role' => 'commercial']);
        $other = User::factory()->create(['role' => 'commercial']);
        $customer = Person::create(['category' => 'customer', 'first_name' => 'PRIVATE-CUSTOMER-NAME', 'email' => 'private-customer@example.test', 'phone' => '612345678']);
        $parent = Opportunity::create(['person_id' => $customer->id, 'owner_user_id' => $other->id, 'code' => 'OTHER-PARENT-CODE', 'title' => 'Other private opportunity', 'stage' => 'won', 'probability' => 100, 'estimated_value' => 100]);
        $own = Opportunity::create(['person_id' => $customer->id, 'owner_user_id' => $owner->id, 'parent_opportunity_id' => $parent->id, 'code' => 'OWN-READ', 'title' => 'Own opportunity', 'stage' => 'qualified', 'probability' => 30, 'estimated_value' => 100]);
        CrmActivity::create(['opportunity_id' => $own->id, 'assigned_user_id' => $other->id, 'type' => 'task', 'title' => 'PRIVATE-OTHER-ACTIVITY', 'status' => 'pending', 'due_at' => now()->addHour()]);
        CrmActivity::create(['opportunity_id' => $own->id, 'assigned_user_id' => $owner->id, 'type' => 'task', 'title' => 'OWN-ACTIVITY', 'status' => 'pending', 'due_at' => now()->addDay()]);
        Quote::create(['person_id' => $customer->id, 'opportunity_id' => $own->id, 'number' => 'PRIVATE-QUOTE-NUMBER', 'status' => 'draft', 'issue_date' => today(), 'amount' => 100, 'customer_snapshot' => []]);

        $this->actingAs($owner)->get(route('opportunities.show', $own))->assertOk()
            ->assertDontSee('PRIVATE-CUSTOMER-NAME')->assertDontSee('OTHER-PARENT-CODE')->assertDontSee('PRIVATE-OTHER-ACTIVITY')->assertDontSee('PRIVATE-QUOTE-NUMBER')
            ->assertInertia(fn (Assert $page) => $page->where('opportunity.customer', null)->where('opportunity.installation', null)
                ->missing('opportunity.person_id')->missing('opportunity.parent_opportunity_id')->where('opportunity.related_data_available', false)
                ->has('opportunity.activities', 1)->where('opportunity.activities.0.title', 'OWN-ACTIVITY')->has('timeline', 0)->where('journey', null));
        $this->get(route('opportunities.index', ['section' => 'analysis']))->assertOk()
            ->assertDontSee('PRIVATE-CUSTOMER-NAME')->assertDontSee('OTHER-PARENT-CODE')->assertDontSee('PRIVATE-OTHER-ACTIVITY')->assertDontSee('PRIVATE-QUOTE-NUMBER')
            ->assertInertia(fn (Assert $page) => $page->where('opportunities.0.customer', null)->missing('opportunities.0.person_id')->where('opportunities.0.related_data_available', false)->where('opportunities.0.next_activity.title', 'OWN-ACTIVITY'));
        foreach (['PRIVATE-CUSTOMER-NAME', 'private-customer@example.test', '612345678'] as $search) {
            $this->get(route('opportunities.index', ['section' => 'analysis', 'search' => $search]))->assertOk()
                ->assertInertia(fn (Assert $page) => $page->has('opportunities', 0));
        }
    }

    public function test_scope_direct_access_and_archiving_require_the_owner_assignment(): void
    {
        $first = User::factory()->create(['role' => 'commercial']);
        $second = User::factory()->create(['role' => 'commercial']);
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Synthetic']);
        $opportunities = collect([$first->id, $second->id, null])->map(fn ($owner, $index) => Opportunity::create([
            'person_id' => $customer->id, 'owner_user_id' => $owner, 'code' => 'OWN-SCOPE-'.$index,
            'title' => 'Synthetic '.$index, 'stage' => 'qualified', 'probability' => 30, 'estimated_value' => 100,
        ]));
        $this->actingAs($first)->get(route('opportunities.index', ['section' => 'analysis']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('opportunities', 1)->where('opportunities.0.id', $opportunities[0]->id)
                ->where('stageTotals.qualified.count', 1)->where('relatedOptionsAvailable', false)->has('customers', 0)->has('installations', 0));
        $this->get(route('opportunities.show', $opportunities[0]))->assertOk();
        $this->get('/opportunities/99999999')->assertForbidden();
        $this->get('/opportunities/not-a-number')->assertForbidden();
        $this->put(route('opportunities.update', $opportunities[0]), ['person_id' => $customer->id])->assertForbidden();
        $this->patch(route('opportunities.stage', $opportunities[0]), [])->assertForbidden();
        $this->post(route('opportunities.notes.store', $opportunities[0]), [])->assertForbidden();
        foreach ([$opportunities[1], $opportunities[2]] as $opportunity) {
            $this->get(route('opportunities.show', $opportunity))->assertForbidden();
            $this->put(route('opportunities.update', $opportunity), [])->assertForbidden();
            $this->patch(route('opportunities.stage', $opportunity), [])->assertForbidden();
            $this->post(route('opportunities.notes.store', $opportunity), [])->assertForbidden();
            $this->delete(route('opportunities.destroy', $opportunity))->assertForbidden();
            $this->assertDatabaseHas('opportunities', ['id' => $opportunity->id, 'deleted_at' => null]);
        }
        $this->post(route('opportunities.store'), [])->assertForbidden();
        $activity = CrmActivity::create(['opportunity_id' => $opportunities[0]->id, 'assigned_user_id' => $second->id, 'type' => 'task', 'title' => 'Synthetic', 'status' => 'pending']);
        $this->patch(route('opportunities.activities.complete', [$opportunities[0], $activity]), [])->assertForbidden();
        $this->assertDatabaseHas('crm_activities', ['id' => $activity->id, 'status' => 'pending']);
        $this->delete(route('opportunities.destroy', $opportunities[0]))->assertForbidden();
        $opportunities[0]->delete();
        $this->assertSoftDeleted('opportunities', ['id' => $opportunities[0]->id]);
        $this->post(route('opportunities.restore', $opportunities[0]->id))->assertRedirect();
        $this->assertDatabaseHas('opportunities', ['id' => $opportunities[0]->id, 'deleted_at' => null]);
        $this->actingAs($admin)->get(route('opportunities.show', $opportunities[1]))->assertOk();
        $this->delete(route('opportunities.destroy', $opportunities[1]))->assertRedirect();
        $this->assertSoftDeleted('opportunities', ['id' => $opportunities[1]->id]);
        $this->actingAs($first)->post(route('opportunities.restore', $opportunities[1]->id))->assertForbidden();
        $this->assertSoftDeleted('opportunities', ['id' => $opportunities[1]->id]);
    }

    public function test_individual_permission_denial_applies_even_to_the_owner(): void
    {
        $user = User::factory()->create(['role' => 'commercial']);
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Synthetic']);
        $opportunity = Opportunity::create(['person_id' => $customer->id, 'owner_user_id' => $user->id, 'code' => 'OWN-DENY', 'title' => 'Synthetic', 'stage' => 'qualified', 'probability' => 30, 'estimated_value' => 100]);
        $user->permissionOverrides()->attach(Permission::where('key', 'manage-customers')->firstOrFail(), ['allowed' => false]);
        $this->actingAs($user)->get(route('opportunities.show', $opportunity))->assertForbidden();
        $this->put(route('opportunities.update', $opportunity), ['title' => 'Forbidden', 'change_note' => 'Synthetic reason'])->assertForbidden();
        $this->delete(route('opportunities.destroy', $opportunity))->assertForbidden();
        $this->assertDatabaseHas('opportunities', ['id' => $opportunity->id, 'deleted_at' => null]);
    }

    public function test_owner_can_change_title_but_cannot_modify_relationships_or_other_records(): void
    {
        $owner = User::factory()->create(['role' => 'commercial']);
        $other = User::factory()->create(['role' => 'commercial']);
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Synthetic']);
        $records = collect([$owner->id, $other->id, null])->map(fn ($id, $n) => Opportunity::create([
            'person_id' => $customer->id, 'owner_user_id' => $id, 'code' => 'TITLE-'.$n,
            'title' => 'Original', 'stage' => 'qualified', 'probability' => 30, 'estimated_value' => 100,
        ]));
        $data = ['title' => 'Updated own', 'change_note' => 'Synthetic change'];
        $this->actingAs($owner)->put(route('opportunities.update', $records[0]), $data)->assertRedirect();
        $this->assertDatabaseHas('opportunities', ['id' => $records[0]->id, 'title' => 'Updated own', 'owner_user_id' => $owner->id]);
        foreach ([$records[1], $records[2]] as $record) {
            $this->put(route('opportunities.update', $record), $data)->assertForbidden();
            $this->assertDatabaseHas('opportunities', ['id' => $record->id, 'title' => 'Original']);
        }
        foreach (['person_id' => $customer->id, 'owner_user_id' => $other->id, 'stage' => 'won'] as $field => $value) {
            $this->put(route('opportunities.update', $records[0]), [...$data, $field => $value])->assertForbidden();
        }
        $this->assertDatabaseHas('opportunities', ['id' => $records[0]->id, 'title' => 'Updated own', 'stage' => 'qualified', 'person_id' => $customer->id]);
    }
}
