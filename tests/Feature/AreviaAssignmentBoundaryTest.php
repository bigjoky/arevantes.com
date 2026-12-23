<?php

namespace Tests\Feature;

use App\Models\Installation;
use App\Models\Opportunity;
use App\Models\Person;
use App\Models\User;
use App\Services\Ai\BusinessContextBuilder;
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

    public function test_the_general_summary_only_adds_up_what_the_commercial_works_on(): void
    {
        [$own, $other, $idle] = User::factory()->count(3)->create(['role' => 'commercial']);
        $admin = User::factory()->create(['role' => 'admin']);
        $technician = User::factory()->create(['role' => 'technician']);
        foreach ([[$own, 1, 100, 'active'], [$other, 2, 1000, 'completed']] as [$owner, $records, $value, $status]) {
            for ($i = 1; $i <= $records; $i++) {
                $customer = new Person(['category' => 'customer', 'first_name' => 'Sintetico', 'last_name' => "$value-$i"]);
                $customer->forceFill(['owner_user_id' => $owner->id])->save();
                Opportunity::create(['person_id' => $customer->id, 'owner_user_id' => $owner->id, 'code' => "OPP-$value-$i", 'title' => 'Sintetico', 'stage' => 'new', 'probability' => 10, 'estimated_value' => $value]);
                Installation::create(['person_id' => $customer->id, 'project_reference' => "PRJ-$value-$i", 'site_name' => 'Sintetico', 'site_address_line_1' => 'Calle Sintetica', 'site_city' => 'Sevilla', 'site_country' => 'Spain', 'service_type' => 'solar_pv', 'status' => $status]);
            }
        }
        $summary = fn (User $user) => app(BusinessContextBuilder::class)->build($user);

        foreach ([[$own, 1, '100.00', '10.00', 'active 1'], [$other, 2, '2000.00', '200.00', 'completed 2']] as [$user, $count, $pipeline, $weighted, $installations]) {
            $text = $summary($user);
            $this->assertStringContainsString("Customers (only this user's own): $count.", $text);
            $this->assertStringContainsString("Sales opportunities (only this user's own): new $count · open pipeline $pipeline EUR · weighted forecast $weighted EUR.", $text);
            $this->assertStringContainsString("Installations (only this user's own): $installations.", $text);
        }

        $text = $summary($idle);
        $this->assertStringContainsString("Customers (only this user's own): 0.", $text);
        $this->assertStringContainsString("Sales opportunities (only this user's own): none · open pipeline 0.00 EUR", $text);
        $this->assertStringContainsString("Installations (only this user's own): none.", $text);

        $text = $summary($admin);
        $this->assertStringContainsString('Customers: 3.', $text);
        $this->assertStringContainsString('Sales opportunities: new 3 · open pipeline 2100.00 EUR · weighted forecast 210.00 EUR.', $text);
        $this->assertStringNotContainsString("only this user's own", $text);
        $this->assertMatchesRegularExpression('/Installations: (active 1 · completed 2|completed 2 · active 1)\./', $summary($technician));
    }
}
