<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CommercialPeopleTest extends TestCase
{
    use RefreshDatabase;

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
