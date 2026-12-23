<?php

namespace Tests\Feature;

use App\Models\Opportunity;
use App\Models\Person;
use App\Models\User;
use App\Services\Ai\RelevantBusinessContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** SEC-ASSIGN-AREVIA: on the web the assistant only reads the customers and opportunities the user works on. */
class AreviaAssignmentBoundaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_commercial_only_gets_their_own_customers_and_opportunities(): void
    {
        [$own, $other] = User::factory()->count(2)->create(['role' => 'commercial']);
        $admin = User::factory()->create(['role' => 'admin']);
        $ids = [];
        foreach (['PROPIA' => $own, 'AJENA' => $other] as $name => $owner) {
            $customer = new Person(['category' => 'customer', 'first_name' => 'Sintetico', 'last_name' => $name]);
            $customer->forceFill(['owner_user_id' => $owner->id])->save();
            $ids[$name] = $customer->id;
            Opportunity::create(['person_id' => $customer->id, 'owner_user_id' => $owner->id, 'code' => 'OPP-'.$name, 'title' => 'Sintetico '.$name, 'stage' => 'new', 'probability' => 10, 'estimated_value' => 100]);
        }
        $context = fn (User $user) => app(RelevantBusinessContext::class)->search($user, 'sintetico');

        foreach ([[$own, 'PROPIA', 'AJENA'], [$other, 'AJENA', 'PROPIA']] as [$user, $visible, $hidden]) {
            $text = $context($user);
            $this->assertStringContainsString('OPP-'.$visible, $text);
            $this->assertStringNotContainsString('OPP-'.$hidden, $text);
            $this->assertStringContainsString('- #'.$ids[$visible].' ', $text);
            $this->assertStringNotContainsString('- #'.$ids[$hidden].' ', $text);
        }
        $this->assertStringContainsString('OPP-PROPIA', $context($admin));
        $this->assertStringContainsString('OPP-AJENA', $context($admin));
    }
}
