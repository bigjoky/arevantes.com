<?php

namespace Tests\Feature;

use App\Models\PermissionProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CommercialPeopleTest extends TestCase
{
    use RefreshDatabase;

    public function test_role_payloads_limit_commercial_and_financial_information(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $commercial = User::factory()->create(['role' => 'commercial']);
        $other = User::factory()->create(['role' => 'commercial', 'name' => 'PRIVATE OTHER COMMERCIAL']);
        $technician = User::factory()->create(['role' => 'technician']);
        $emptyProfile = PermissionProfile::create(['name' => 'No permissions', 'slug' => 'sync-empty', 'is_system' => false]);
        $noPermissions = User::factory()->create(['role' => 'commercial', 'permission_profile_id' => $emptyProfile->id]);

        $this->actingAs($admin)->get('/dashboard')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('financialOverview.metrics'));
        $this->actingAs($commercial)->get('/dashboard')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('financialOverview', null)->where('businessSummary.outstanding_amount', 0));
        foreach ([$technician, $noPermissions] as $actor) {
            $this->actingAs($actor)->get('/dashboard')->assertOk()
                ->assertInertia(fn (Assert $page) => $page->where('financialOverview', null));
            $this->get('/commercial/people/'.$commercial->id)->assertForbidden();
        }
        $this->actingAs($noPermissions)->getJson(route('dashboard.installation-map'))->assertForbidden();
        $this->actingAs($commercial)->get('/commercial/people')->assertOk()
            ->assertDontSee('PRIVATE OTHER COMMERCIAL')
            ->assertInertia(fn (Assert $page) => $page->has('people', 1)->where('people.0.id', $commercial->id));
        $this->get('/commercial/people/'.$other->id)->assertForbidden();
        $this->get('/commercial/people/'.$commercial->id)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->missing('commercial.email')->missing('commercial.password'));
        $this->actingAs($admin)->get('/commercial/people/'.$other->id)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('commercial.id', $other->id)->missing('commercial.email'));
    }

    public function test_commercial_sees_only_own_profile_and_can_preview(): void
    {
        $user = User::factory()->create(['role' => 'commercial']);
        $other = User::factory()->create(['role' => 'commercial']);
        $this->actingAs($user)->get('/commercial/people')->assertOk()->assertInertia(fn (Assert $page) => $page->component('commercial-people/index')->has('people', 1)->where('people.0.id', $user->id));
        $this->actingAs($user)->get('/commercial/people/'.$other->id)->assertForbidden();
        $this->actingAs($user)->get('/commercial/people/'.$user->id.'?base=1500.00&percent=2.5')->assertOk()->assertInertia(fn (Assert $page) => $page->where('preview', '37.50'));
    }

    public function test_administrator_can_view_commercial_and_technician_is_denied(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $commercial = User::factory()->create(['role' => 'commercial']);
        $technician = User::factory()->create(['role' => 'technician']);
        $this->actingAs($admin)->get('/commercial/people/'.$commercial->id)->assertOk();
        $this->actingAs($technician)->get('/commercial/people')->assertForbidden();
    }
}
