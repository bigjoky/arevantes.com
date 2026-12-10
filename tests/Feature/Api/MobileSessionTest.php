<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class MobileSessionTest extends TestCase
{
    use RefreshDatabase;

    private function login(User $user): string
    {
        return $this->postJson('/api/mobile/v1/auth/login', [
            'email' => $user->email, 'password' => 'secret-password', 'device_name' => 'iPhone',
        ])->assertOk()->json('data.token');
    }

    private function me(string $token)
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->getJson('/api/mobile/v1/me');
    }

    public function test_token_expires_after_idle_days_and_each_use_postpones_it(): void
    {
        $this->freezeSecond();
        $user = User::factory()->create(['role' => 'technician', 'password' => 'secret-password']);
        $token = $this->login($user);
        $this->assertTrue(PersonalAccessToken::firstOrFail()->expires_at->equalTo(now()->addDays(90)));

        $this->travel(89)->days();
        $this->me($token)
            ->assertOk()
            ->assertJsonPath('data.token_expires_at', now()->addDays(90)->toIso8601String())
            ->assertHeader('X-Token-Expires-At', now()->addDays(90)->toIso8601String());

        $this->travel(89)->days();
        $this->me($token)->assertOk();

        $this->travel(91)->days();
        $this->me($token)->assertUnauthorized();
    }

    public function test_renewal_is_written_at_most_once_a_day(): void
    {
        $this->freezeSecond();
        $user = User::factory()->create(['role' => 'technician', 'password' => 'secret-password']);
        $token = $this->login($user);
        $issued = PersonalAccessToken::firstOrFail()->expires_at;

        $this->travel(12)->hours();
        $this->me($token)->assertOk()->assertHeader('X-Token-Expires-At', $issued->toIso8601String());
        $this->assertTrue(PersonalAccessToken::firstOrFail()->expires_at->equalTo($issued));

        $this->travel(13)->hours();
        $this->me($token)->assertOk();
        $this->assertTrue(PersonalAccessToken::firstOrFail()->expires_at->equalTo(now()->addDays(90)));
    }

    public function test_idle_days_are_configurable_and_revocation_still_works(): void
    {
        config(['security.mobile.token_idle_days' => 7]);
        $user = User::factory()->create(['role' => 'technician', 'password' => 'secret-password']);
        $token = $this->login($user);

        $this->travel(8)->days();
        $this->me($token)->assertUnauthorized();

        $this->travelBack();
        $token = $this->login($user);
        $this->me($token)->assertOk();
        $this->withToken($token)->deleteJson('/api/mobile/v1/auth/token')->assertNoContent();
        $this->me($token)->assertUnauthorized();
    }
}
