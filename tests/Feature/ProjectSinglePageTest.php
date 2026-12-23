<?php

namespace Tests\Feature;

use App\Models\CrmActivity;
use App\Models\Installation;
use App\Models\InstallationAsset;
use App\Models\MonitoringAlert;
use App\Models\Opportunity;
use App\Models\Permission;
use App\Models\PermissionProfile;
use App\Models\Person;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Everything the former management screen offered lives in the project page, with the same permissions. */
class ProjectSinglePageTest extends TestCase
{
    use RefreshDatabase;

    private function project(): Installation
    {
        $owner = Person::create(['category' => 'customer', 'first_name' => 'Ana', 'phone' => '600000000']);
        $project = Installation::create(['person_id' => $owner->id, 'project_reference' => 'PRJ-FICHA', 'service_type' => 'solar', 'status' => 'completed',
            'site_address_line_1' => 'Calle Sol', 'site_street_number' => '4', 'site_postal_code' => '29790', 'site_locality' => 'Benajarafe', 'site_city' => 'Vélez-Málaga',
            'estimated_budget' => 900, 'huawei_station_code' => 'NE=1', 'huawei_station_name' => 'Planta', 'huawei_status' => 'healthy']);
        $project->monitoringReadings()->create(['provider' => 'huawei', 'status' => 'healthy', 'current_power_kw' => 1.5, 'today_energy_kwh' => 8, 'recorded_at' => now()]);
        MonitoringAlert::create(['installation_id' => $project->id, 'provider' => 'huawei', 'status' => 'fault', 'message' => 'Sin red', 'occurrences' => 2, 'started_at' => now(), 'last_seen_at' => now()]);
        $asset = InstallationAsset::create(['installation_id' => $project->id, 'asset_tag' => 'EQ-1', 'name' => 'Inversor', 'category' => 'inverter', 'manufacturer' => 'Huawei', 'status' => 'active']);
        $asset->events()->create(['type' => 'note', 'summary' => 'Revisado', 'occurred_at' => now()]);
        CrmActivity::create(['installation_id' => $project->id, 'title' => 'Llamar', 'type' => 'task', 'status' => 'pending', 'priority' => 'normal']);
        Quote::create(['installation_id' => $project->id, 'number' => 'PRE-ENVIADO', 'status' => 'sent', 'service_type' => 'solar', 'amount' => 100]);

        return $project;
    }

    private function viewer(string ...$permissions): User
    {
        $profile = PermissionProfile::create(['name' => 'Solo lectura', 'slug' => 'viewer-'.str()->random(6), 'is_system' => false]);
        $profile->permissions()->sync(Permission::whereIn('key', ['view-installations', ...$permissions])->pluck('id')->all());

        return User::factory()->create(['role' => 'commercial', 'permission_profile_id' => $profile->id]);
    }

    public function test_the_former_management_screen_redirects_and_its_functions_are_in_the_page(): void
    {
        $project = $this->project();
        $url = '/execution/projects/'.$project->id;
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->get('/installations/'.$project->id.'?tab=manage&return_to=%2Fexecution%2Fprojects')->assertRedirect($url.'?return_to=%2Fexecution%2Fprojects');
        $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('installation.address', 'Calle Sol 4, 29790 Benajarafe, Vélez-Málaga')
            ->where('installation.people.0.phone', '600000000')
            ->where('quotes.0.number', 'PRE-ENVIADO')
            ->has('latestAiGeneration')
            ->missing('customers')
            ->reloadOnly('customers', fn (Assert $reload) => $reload->has('customers', 1)->where('customers.0.name', 'Ana')->missing('customers.0.phone')));
        $this->get($url.'?tab=planning')->assertInertia(fn (Assert $page) => $page->has('activities', 1)->where('activities.0.title', 'Llamar'));
        $this->get($url.'?tab=equipment')->assertInertia(fn (Assert $page) => $page
            ->where('monitoring.stations.0.provider', 'huawei')->where('monitoring.stations.0.code', 'NE=1')
            ->has('monitoring.history', 1)->has('monitoring.alerts', 1)
            ->where('records.data.0.manufacturer', 'Huawei')->where('records.data.0.last_event.summary', 'Revisado')->has('records.data.0.rmas', 0)
            ->has('assetOptions.workOrders'));
        $this->get($url.'?tab=costs')->assertInertia(fn (Assert $page) => $page->where('advance.estimated_budget', fn ($value) => (float) $value === 900.0)->has('costs.committed_margin')->has('costs.outstanding_cash'));
    }

    public function test_a_read_only_profile_sees_equipment_but_gets_no_tools_or_money(): void
    {
        $project = $this->project();
        $url = '/execution/projects/'.$project->id;
        $this->withExceptionHandling()->actingAs($this->viewer());
        $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('quotes', [])->where('customers', null)->where('deletionBlockers', null)
            ->where('permissions.manage', false)->where('permissions.assets', false)->where('permissions.sync', false));
        $this->get($url.'?tab=equipment')->assertOk()->assertInertia(fn (Assert $page) => $page->has('records.data', 1)->where('assetOptions', null));
        $this->get($url.'?tab=planning')->assertForbidden();
        $this->get($url.'?tab=costs')->assertForbidden();
        $commercial = $this->viewer('manage-quotes');
        $this->actingAs($commercial)->get($url)->assertInertia(fn (Assert $page) => $page->where('quotes', []));
        $project->update(['commercial_user_id' => $commercial->id]);
        $this->get($url)->assertInertia(fn (Assert $page) => $page->has('quotes', 1)->missing('quotes.0.amount'));
    }

    public function test_the_situation_hides_quotes_and_money_from_commercials_of_other_projects(): void
    {
        $project = $this->project();
        Quote::where('installation_id', $project->id)->update(['number' => 'PRE-AJENO', 'status' => 'accepted', 'amount' => 4321]);
        $url = '/execution/projects/'.$project->id;
        $blocks = function () use ($url): array {
            $journey = null;
            $this->get($url)->assertOk()->assertInertia(function (Assert $page) use (&$journey) {
                $journey = $page->toArray()['props']['journey'];

                return $page;
            });

            return [array_column($journey['blocks'], null, 'key'), json_encode($journey)];
        };

        $commercial = $this->viewer('manage-quotes', 'view-finance');
        $project->update(['commercial_user_id' => $this->viewer('manage-quotes')->id]);
        $this->actingAs($commercial);
        [$foreign, $json] = $blocks();
        $this->assertSame('unavailable', $foreign['quote']['state']);
        $this->assertSame('unavailable', $foreign['finance']['state']);
        $this->assertNull($foreign['quote']['href']);
        $this->assertNull($foreign['finance']['href']);
        $this->assertStringNotContainsString('PRE-AJENO', $json);
        $this->assertStringNotContainsString('Cobrado', $json);

        $project->update(['commercial_user_id' => $commercial->id]);
        [$own] = $blocks();
        $this->assertStringContainsString('PRE-AJENO', $own['quote']['detail']);
        $this->assertStringContainsString('Cobrado', $own['finance']['detail']);

        $project->update(['commercial_user_id' => null]);
        $this->actingAs($this->viewer('view-finance'));
        [$finance, $json] = $blocks();
        $this->assertStringContainsString('Cobrado', $finance['finance']['detail']);
        $this->assertStringNotContainsString('PRE-AJENO', $json);

        $this->actingAs(User::factory()->create(['role' => 'admin']));
        [$admin] = $blocks();
        $this->assertStringContainsString('PRE-AJENO', $admin['quote']['detail']);
    }

    public function test_only_administration_and_its_owner_see_the_opportunity_of_a_project(): void
    {
        $project = $this->project();
        $owner = $this->viewer('manage-customers');
        $opportunity = Opportunity::create(['person_id' => $project->person_id, 'installation_id' => $project->id, 'owner_user_id' => $owner->id, 'code' => 'OPO-AJENA', 'title' => 'Venta reservada', 'stage' => 'won', 'service_type' => 'solar']);
        $url = '/execution/projects/'.$project->id;

        $this->actingAs($this->viewer('manage-customers'))->get($url)->assertOk()->assertDontSee('OPO-AJENA')->assertDontSee('Venta reservada')
            ->assertInertia(fn (Assert $page) => $page->where('opportunity', null)
                ->where('journey.blocks.0.key', 'commercial')->where('journey.blocks.0.state', 'unavailable')
                ->where('journey.blocks.0.owner', null)->where('journey.blocks.0.href', null));
        foreach ([$owner, User::factory()->create(['role' => 'admin'])] as $user) {
            $this->actingAs($user)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('opportunity.id', $opportunity->id)->where('journey.blocks.0.state', 'complete')
                ->where('journey.blocks.0.href', '/opportunities/'.$opportunity->id));
        }
    }
}
