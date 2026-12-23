<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Installation;
use App\Models\Permission;
use App\Models\PermissionProfile;
use App\Models\Person;
use App\Models\Quote;
use App\Models\SalesDocument;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Work\InstallationWorkOrderSynchronizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProjectIntakeAndStateTest extends TestCase
{
    use RefreshDatabase;

    private const SITE = ['service_type' => 'solar', 'site_address_line_1' => 'Calle Sol 1', 'site_country' => 'Spain'];

    private function project(array $attributes = []): Installation
    {
        static $number = 0;

        return Installation::create([...self::SITE, 'project_reference' => 'PRJ-F3-'.++$number, 'site_name' => 'Nave', 'status' => 'approved', ...$attributes]);
    }

    private function order(Installation $project, array $attributes = []): WorkOrder
    {
        static $number = 0;

        return WorkOrder::create(['installation_id' => $project->id, 'number' => 'OT-F3-'.++$number, 'title' => 'Montaje', 'kind' => 'installation', 'status' => 'planned', ...$attributes]);
    }

    private function userWithPermissions(array $permissionKeys): User
    {
        $profile = PermissionProfile::create([
            'name' => 'Perfil parcial',
            'slug' => 'partial-'.str()->random(8),
            'is_system' => false,
        ]);
        $profile->permissions()->sync(
            Permission::whereIn('key', $permissionKeys)->pluck('id')->all(),
        );

        return User::factory()->create([
            'role' => 'commercial',
            'permission_profile_id' => $profile->id,
        ]);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function state(Installation $project, string $action, ?string $reason = 'El cliente ha cambiado de idea')
    {
        return $this->post(route('execution.projects.state', $project), ['action' => $action, 'reason' => $reason]);
    }

    public function test_one_form_serves_both_origins_and_old_links(): void
    {
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Ana', 'address_line_1' => 'Calle Larios 5', 'city' => 'Málaga']);
        $quote = Quote::create(['number' => 'PRE-1', 'person_id' => $customer->id, 'status' => 'accepted', 'service_type' => 'hvac', 'amount' => 100]);
        $this->actingAs($this->admin())->get('/installations/create?customer='.$customer->id)->assertRedirect('/execution/projects/create?customer='.$customer->id);
        $this->get('/execution/projects/create?quote='.$quote->id)->assertInertia(fn (Assert $page) => $page->component('execution/create')
            ->where('selectedQuoteId', $quote->id)->where('quotes.0.service_type', 'hvac')->where('quotes.0.site.site_address_line_1', 'Calle Larios')->where('quotes.0.site.site_street_number', '5'));
        $this->post(route('quotes.project.store', $quote), [...self::SITE, 'service_type' => 'hvac'])->assertSessionHasNoErrors();
        $this->get('/execution/projects/create?quote='.$quote->id)->assertRedirect('/execution/projects/'.$quote->fresh()->installation_id);

        $draft = Quote::create(['number' => 'PRE-2', 'status' => 'draft', 'service_type' => 'solar', 'amount' => 100]);
        $this->withExceptionHandling()->get('/execution/projects/create?quote='.$draft->id)->assertStatus(422);
    }

    public function test_creating_without_quote_permission_works_and_quotes_are_unavailable_not_empty(): void
    {
        $quote = Quote::create(['number' => 'PRE-1', 'status' => 'accepted', 'service_type' => 'solar', 'amount' => 100]);
        $this->actingAs($this->userWithPermissions(['view-installations', 'manage-installations']))
            ->get('/execution/projects/create')->assertOk()->assertInertia(fn (Assert $page) => $page->where('quotes', null));
        $this->withExceptionHandling()->get('/execution/projects/create?quote='.$quote->id)->assertForbidden();
        $this->post(route('installations.store'), self::SITE)->assertSessionHasNoErrors();
        $this->assertSame('lead', Installation::sole()->status);
    }

    public function test_a_commercial_only_starts_from_their_own_quotes(): void
    {
        $quote = Quote::create(['number' => 'PRE-1', 'status' => 'accepted', 'service_type' => 'solar', 'amount' => 100, 'created_by' => User::factory()->create(['role' => 'commercial'])->id]);
        $this->withExceptionHandling()->actingAs(User::factory()->create(['role' => 'commercial']))
            ->get('/execution/projects/create')->assertInertia(fn (Assert $page) => $page->has('quotes', 0));
        $this->get('/execution/projects/create?quote='.$quote->id)->assertForbidden();

        $foreign = Person::forceCreate(['category' => 'customer', 'first_name' => 'Ajeno', 'owner_user_id' => $quote->created_by]);
        $own = Person::forceCreate(['category' => 'customer', 'first_name' => 'Propio', 'owner_user_id' => auth()->id()]);
        $this->get('/execution/projects/create')->assertInertia(fn (Assert $page) => $page->has('customers', 1)->where('customers.0.id', $own->id));
        $this->post(route('installations.store'), [...self::SITE, 'person_id' => $foreign->id])->assertSessionHasErrors('person_id');
        $this->post(route('installations.store'), [...self::SITE, 'person_id' => $own->id])->assertSessionHasNoErrors();
        $this->assertSame($own->id, Installation::sole()->person_id);
    }

    public function test_the_technician_of_a_project_manages_its_assets_but_not_the_project(): void
    {
        $technician = User::factory()->create(['role' => 'technician']);
        $project = $this->project(['technician_user_id' => $technician->id]);
        $foreign = $this->project(['project_reference' => 'PRJ-AJENO']);
        $asset = ['name' => 'Inversor', 'category' => 'inverter'];

        $this->withExceptionHandling()->actingAs($technician);
        $this->get('/execution/projects/'.$project->id)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('permissions.manage', false)->where('permissions.assets', true));
        $this->post(route('installations.assets.store', $project), $asset)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(1, $project->assets()->count());

        $this->get('/execution/projects/'.$foreign->id)->assertOk()->assertInertia(fn (Assert $page) => $page->where('permissions.assets', false));
        $this->post(route('installations.assets.store', $foreign), $asset)->assertForbidden();
        $this->assertSame(0, $foreign->assets()->count());
    }

    public function test_only_who_leads_a_project_may_change_it_and_the_rest_consult_it(): void
    {
        $customer = Person::forceCreate(['category' => 'customer', 'first_name' => 'Ana', 'owner_user_id' => User::factory()->create(['role' => 'commercial'])->id]);
        $project = $this->project(['person_id' => $customer->id]);
        $other = User::factory()->create(['role' => 'commercial']);
        $changes = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($route) => str_contains($route->uri(), '{installation}')
            && ! str_starts_with($route->uri(), 'api/')
            && array_intersect(['can:manage-installations', 'can:manage-installation-assets'], $route->gatherMiddleware()) !== []);
        $this->assertGreaterThan(20, $changes->count());

        $this->withExceptionHandling()->actingAs($other);
        foreach ($changes as $route) {
            $url = '/'.preg_replace('/\{[^}]+\}/', '999', str_replace('{installation}', (string) $project->id, $route->uri()));
            $this->call($route->methods()[0], $url)->assertForbidden();
        }
        $this->assertSame('approved', $project->fresh()->status);
        $this->get('/execution/projects/'.$project->id)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('permissions.manage', false)->where('permissions.assets', false)->where('permissions.read_only', true)->where('stateDecision', null));
        $this->get('/installations/'.$project->id.'/municipal-procedures')->assertOk()->assertInertia(fn (Assert $page) => $page->where('canManage', false));

        $technician = $this->userWithPermissions(['view-installations', 'manage-installations']);
        $leaders = [$this->admin(), User::find($customer->owner_user_id), $other, $technician];
        $project->update(['commercial_user_id' => $other->id, 'technician_user_id' => $technician->id]);
        foreach ($leaders as $leader) {
            $this->actingAs($leader)->get(route('installations.edit', $project))->assertOk();
            $this->get('/execution/projects/'.$project->id)->assertInertia(fn (Assert $page) => $page->where('permissions.manage', true)->where('permissions.read_only', false));
            $this->state($project, 'cancel')->assertSessionHasNoErrors();
            $this->state($project, 'reopen')->assertSessionHasNoErrors();
        }
    }

    public function test_a_commercial_keeps_the_projects_they_register_and_only_completes_their_own(): void
    {
        $seller = User::factory()->create(['role' => 'commercial']);
        $this->project(['project_reference' => null]);
        $mine = $this->project(['project_reference' => null, 'commercial_user_id' => $seller->id]);
        $this->actingAs($seller)->post(route('installations.store'), self::SITE)->assertSessionHasNoErrors();
        $created = Installation::latest('id')->first();
        $this->assertSame($seller->id, $created->commercial_user_id);
        $this->get(route('installations.edit', $created))->assertOk();
        $this->assertSame([$mine->id], array_column($this->get('/execution/projects?attention=no_reference')->inertiaProps('items'), 'id'));

        $colleague = User::factory()->create(['role' => 'commercial']);
        $this->post(route('installations.store'), [...self::SITE, 'commercial_user_id' => $colleague->id])->assertSessionHasNoErrors();
        $this->assertSame($colleague->id, Installation::latest('id')->first()->commercial_user_id);
    }

    public function test_editing_only_offers_own_customers_and_keeps_the_current_one(): void
    {
        $seller = User::factory()->create(['role' => 'commercial']);
        [$current, $own, $foreign] = array_map(fn (string $name) => Person::forceCreate(['category' => 'customer', 'first_name' => $name, 'owner_user_id' => $name === 'B' ? $seller->id : null]), ['A', 'B', 'C']);
        $project = $this->project(['person_id' => $current->id, 'commercial_user_id' => $seller->id]);
        $save = fn (?int $customer) => $this->patch(route('installations.update', $project), [...self::SITE, 'person_id' => $customer]);

        $this->withExceptionHandling()->actingAs($seller);
        $response = $this->get(route('installations.edit', $project));
        $response->assertOk();
        $this->assertSame([$current->id, $own->id], array_column($response->inertiaProps('customers'), 'id'));
        $save($current->id)->assertSessionHasNoErrors();
        $save($foreign->id)->assertSessionHasErrors('person_id');
        // Not even naming themselves on the project lets them take a customer of someone else.
        $this->patch(route('installations.update', $project), [...self::SITE, 'person_id' => $foreign->id, 'commercial_user_id' => $seller->id])->assertSessionHasErrors('person_id');
        $this->assertSame($current->id, $project->fresh()->person_id);
        $save($own->id)->assertSessionHasNoErrors();
        $this->assertSame($own->id, $project->fresh()->person_id);

        $this->actingAs($this->admin())->get(route('installations.edit', $project))->assertInertia(fn (Assert $page) => $page->has('customers', 3));
        $save($foreign->id)->assertSessionHasNoErrors();
        $this->assertSame($foreign->id, $project->fresh()->person_id);
    }

    public function test_a_direct_project_can_book_its_visit_or_be_registered_as_finished(): void
    {
        $visit = now()->addWeek()->startOfWeek()->setTime(10, 0);
        $this->actingAs($this->admin())->post(route('installations.store'), [...self::SITE, 'status' => 'completed', 'scheduled_at' => $visit->format('Y-m-d\TH:i')])->assertSessionHasNoErrors();
        $project = Installation::sole();
        $this->assertSame(['survey_booked', $visit->toDateString()], [$project->status, $project->survey_date->toDateString()]);
        $this->assertSame('survey', $project->workOrders()->sole()->kind);

        $this->post(route('installations.store'), [...self::SITE, 'already_completed' => '1'])->assertSessionHasErrors('completed_date');
        $this->post(route('installations.store'), [...self::SITE, 'already_completed' => '1', 'completed_date' => '2020-05-04'])->assertSessionHasNoErrors();
        $old = Installation::latest('id')->first();
        $this->assertSame(['completed', '2020-05-04'], [$old->status, $old->completed_date->toDateString()]);
    }

    public function test_editing_never_changes_the_state_nor_what_orders_or_history_already_say(): void
    {
        $project = $this->project(['status' => 'approved', 'extra_details' => ['Cubierta' => 'plana']]);
        $order = $this->order($project, ['scheduled_start' => '2026-11-03 09:00:00']);
        app(InstallationWorkOrderSynchronizer::class)->sync($order);
        $this->assertSame(['scheduled', '2026-11-03'], [$project->fresh()->status, $project->fresh()->scheduled_date->toDateString()]);

        $this->actingAs($this->admin())->get(route('installations.edit', $project))->assertInertia(fn (Assert $page) => $page->where('editableDates', ['survey_date']));
        $this->patch(route('installations.update', $project), [...self::SITE, 'status' => 'completed', 'project_reference' => '', 'survey_date' => '2026-10-01', 'scheduled_date' => '2030-01-01', 'completed_date' => '2030-01-01'])->assertSessionHasNoErrors();
        $fresh = $project->fresh();
        $this->assertSame(['scheduled', '2026-11-03', '2026-10-01', null], [$fresh->status, $fresh->scheduled_date->toDateString(), $fresh->survey_date->toDateString(), $fresh->completed_date]);
        $this->assertSame([$project->project_reference, ['Cubierta' => 'plana']], [$fresh->project_reference, $fresh->extra_details]);
    }

    public function test_cancelling_and_reopening_need_a_reason_and_leave_a_trace(): void
    {
        $project = $this->project(['status' => 'scheduled']);
        $order = $this->order($project, ['scheduled_start' => now()->addDay()]);
        $this->actingAs($this->admin());
        $this->state($project, 'cancel', '')->assertSessionHasErrors('reason');
        $this->state($project, 'cancel')->assertSessionHasErrors('action');
        $this->assertSame('scheduled', $project->fresh()->status);

        $order->update(['status' => 'cancelled']);
        $this->state($project, 'reopen')->assertSessionHasErrors('action');
        $this->state($project, 'cancel')->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $project->fresh()->status);
        $log = AuditLog::where('event', 'project_cancelled')->sole();
        $this->assertSame(['scheduled', 'El cliente ha cambiado de idea'], [$log->old_values['status'], $log->new_values['reason']]);
        $this->get('/execution/projects/'.$project->id)->assertInertia(fn (Assert $page) => $page
            ->where('installation.cancellation_reason', 'El cliente ha cambiado de idea')->where('stateDecision.action', 'reopen'));

        $this->state($project, 'reopen')->assertSessionHasNoErrors();
        $this->assertSame('lead', $project->fresh()->status);
        $this->assertSame(1, AuditLog::where('event', 'project_reopened')->count());
    }

    public function test_reopening_recalculates_from_recorded_work_and_finished_orders_are_not_undone(): void
    {
        $this->actingAs($this->admin());
        $working = $this->project(['status' => 'cancelled']);
        $this->order($working, ['status' => 'completed', 'completed_at' => '2026-10-02 12:00:00']);
        $this->state($working, 'reopen')->assertSessionHasNoErrors();
        $this->assertSame(['completed', '2026-10-02'], [$working->fresh()->status, $working->fresh()->completed_date->toDateString()]);
        $this->state($working, 'reopen')->assertSessionHasErrors('action');

        $quoted = $this->project(['status' => 'completed', 'completed_date' => '2020-01-01']);
        Quote::create(['installation_id' => $quoted->id, 'number' => 'PRE-1', 'status' => 'accepted', 'service_type' => 'solar', 'amount' => 100]);
        $this->state($quoted, 'reopen')->assertSessionHasNoErrors();
        $this->assertSame(['approved', null], [$quoted->fresh()->status, $quoted->fresh()->completed_date]);

        $closed = $this->project(['dossier_closed_at' => now()]);
        $this->state($closed, 'cancel')->assertSessionHasErrors('action');
        $this->withExceptionHandling()->actingAs($this->userWithPermissions(['view-installations']));
        $this->state($quoted, 'cancel')->assertForbidden();
    }

    public function test_the_summary_lists_what_needs_attention_and_the_list_applies_the_same_rule(): void
    {
        $technician = User::factory()->create(['role' => 'technician']);
        $assigned = ['technician_user_id' => $technician->id];
        $blocked = $this->project($assigned);
        $this->order($blocked, ['status' => 'blocked', 'assigned_user_id' => $technician->id, 'scheduled_end' => now()->subDay()]);
        $late = $this->project($assigned);
        $this->order($late, ['assigned_user_id' => $technician->id, 'scheduled_start' => now()->subDays(3), 'scheduled_end' => now()->subDays(2)]);
        $this->order($this->project($assigned), ['assigned_user_id' => $technician->id, 'scheduled_start' => now()->addDay()]);
        $nobody = $this->project();
        $this->project(['status' => 'lead']);
        $this->order($this->project(['status' => 'cancelled']), ['status' => 'blocked']);
        $unreferenced = $this->project([...$assigned, 'project_reference' => null]);
        $partial = $this->project(['status' => 'completed']);
        $paid = $this->project(['status' => 'completed']);
        $direct = $this->project(['status' => 'completed']);
        $this->order($direct, ['status' => 'completed']);
        $this->project(['status' => 'completed']);
        foreach ([[$partial, 'issued', 60], [$partial, 'draft', 40], [$paid, 'issued', 100]] as $i => [$project, $status, $amount]) {
            Quote::firstOrCreate(['installation_id' => $project->id], ['number' => 'PRE-'.$project->id, 'status' => 'accepted', 'service_type' => 'solar', 'amount' => 100]);
            SalesDocument::withoutEvents(fn () => SalesDocument::forceCreate(['installation_id' => $project->id, 'type' => 'invoice', 'status' => $status, 'number' => 'F-'.$i, 'subtotal' => $amount, 'tax_amount' => 0, 'customer_snapshot' => [], 'amount' => $amount, 'issue_date' => '2026-10-01']));
        }
        $expected = ['blocked' => [$blocked->id], 'overdue' => [$late->id], 'no_technician' => [$nobody->id], 'uninvoiced' => [$partial->id, $direct->id], 'no_reference' => [$unreferenced->id]];
        $this->actingAs($this->admin());
        $lists = collect($this->get('/execution')->assertOk()->inertiaProps('attention'))->keyBy('key');
        foreach ($expected as $key => $ids) {
            $this->assertEqualsCanonicalizing($ids, array_column($lists[$key]['items'], 'id'), $key);
            $this->assertSame(count($ids), $lists[$key]['total']);
            $this->assertEqualsCanonicalizing($ids, array_column($this->get('/execution/projects?attention='.$key)->assertOk()->inertiaProps('items'), 'id'), $key);
        }
    }

    public function test_attention_lists_respect_permissions(): void
    {
        $technician = User::factory()->create(['role' => 'technician']);
        $project = $this->project(['status' => 'in_progress']);
        $this->order($project, ['status' => 'blocked', 'assigned_user_id' => User::factory()->create(['role' => 'technician'])->id]);
        $keys = fn (User $user) => array_column($this->actingAs($user)->get('/execution')->assertOk()->inertiaProps('attention'), 'total', 'key');
        $this->assertSame(0, $keys($technician)['blocked']);
        $this->assertArrayNotHasKey('uninvoiced', $keys($technician));
        $this->assertSame([], $keys($this->userWithPermissions(['view-installations'])));
        $this->withExceptionHandling()->get('/execution/projects?attention=uninvoiced')->assertForbidden();

        $seller = $this->userWithPermissions(['view-installations', 'manage-quotes', 'view-finance']);
        $sold = $this->project(['status' => 'completed']);
        $this->order($sold, ['status' => 'completed']);
        $this->assertSame(0, $keys($seller)['uninvoiced']);
        $sold->update(['commercial_user_id' => $seller->id]);
        $this->assertSame(1, $keys($seller)['uninvoiced']);
    }
}
