<?php

namespace Tests\Feature;

use App\Models\FieldServiceProfile;
use App\Models\Installation;
use App\Models\MaintenancePlan;
use App\Models\Person;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderTemplate;
use App\Services\Work\TechnicianSchedule;
use App\Services\Work\WorkOrderTemplateResolver;
use App\Support\WorkspaceNavigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OperationsTeamSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function site(array $data = []): Installation
    {
        return Installation::create(['service_type' => 'electrical', 'status' => 'survey_booked', 'site_address_line_1' => 'Calle Prueba 1', ...$data]);
    }

    private function template(array $data = []): WorkOrderTemplate
    {
        return WorkOrderTemplate::create(['name' => 'Revisión anual', 'service_type' => 'electrical', 'kind' => 'maintenance', 'title' => 'Revisión', 'estimated_duration_minutes' => 90, 'required_skills' => [], 'checklist' => [['label' => 'Revisar', 'is_required' => true]], 'is_active' => true, ...$data]);
    }

    public function test_technicians_templates_and_vehicles_are_reached_from_the_menu(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $hrefs = collect(app(WorkspaceNavigation::class)->availableLinks($admin))->pluck('href');
        foreach (['/operations/field-service', '/operations/work-order-templates', '/operations/vehicles', '/operations/holidays'] as $path) {
            $this->assertTrue($hrefs->contains($path), $path);
            $this->actingAs($admin)->get($path)->assertOk();
        }
        $technician = User::factory()->create(['role' => 'technician']);
        $this->assertFalse(collect(app(WorkspaceNavigation::class)->availableLinks($technician))->pluck('href')->contains('/operations/work-order-templates'));
        $this->actingAs($technician)->get('/operations/work-order-templates')->assertForbidden();
        $this->actingAs($technician)->get('/operations/field-service')->assertForbidden();
    }

    public function test_an_empty_schedule_is_saved_as_not_configured(): void
    {
        $technician = User::factory()->create(['role' => 'technician']);
        $save = fn (?array $week) => $this->putJson("/operations/field-service/users/{$technician->id}", ['weekly_schedule' => $week, 'daily_capacity_minutes' => 480, 'max_travel_km' => 100, 'is_available' => true])->assertRedirect();
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $save(['1' => [['start' => '08:00', 'end' => '16:00']], '2' => [], '3' => [['start' => '20:00', 'end' => '24:00']]]);
        $this->assertSame('24:00', FieldServiceProfile::firstOrFail()->weekly_schedule['3'][0]['end']);
        $save(null);
        $this->assertNull(FieldServiceProfile::firstOrFail()->weekly_schedule);
        $this->assertSame('unknown', app(TechnicianSchedule::class)->availability($technician->id, '2026-08-10 09:00', '2026-08-10 10:00')['status']);
    }

    public function test_editing_a_template_changes_new_orders_and_keeps_the_existing_ones(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $template = $this->template();
        $transitions = ['planned' => ['in_progress']];
        $template->update(['allowed_transitions' => $transitions]);
        $site = $this->site();
        $create = fn () => $this->post('/work-orders', ['installation_id' => $site->id, 'kind' => 'maintenance', 'title' => 'Orden', 'work_order_template_id' => $template->id])->assertSessionHasNoErrors();
        $create();

        $this->patch("/operations/work-order-templates/{$template->id}", ['name' => 'Revisión completa', 'service_type' => 'electrical', 'kind' => 'maintenance', 'title' => 'Revisión completa', 'estimated_duration_minutes' => 120,
            'required_skills' => [], 'checklist' => [['label' => 'Revisar', 'is_required' => true], ['label' => 'Medir', 'is_required' => false]],
            'required_evidence' => [['key' => 'cuadro', 'label' => 'Cuadro', 'kind' => 'photo', 'min_count' => 2]], 'handover_documents' => [['key' => 'parte', 'label' => 'Parte']]])->assertSessionHasNoErrors();
        $create();

        [$before, $after] = WorkOrder::orderBy('id')->get()->all();
        $this->assertSame([1, 2], [$before->checklistItems()->count(), $after->checklistItems()->count()]);
        $this->assertSame([90, 120], [$before->estimated_duration_minutes, $after->estimated_duration_minutes]);
        $this->assertSame([], $before->required_evidence ?? []);
        $this->assertSame(2, $after->required_evidence[0]['min_count']);
        $this->assertSame($transitions, $template->refresh()->allowed_transitions);
        $this->patch("/operations/work-order-templates/{$template->id}", ['handover_documents' => [['key' => 'a', 'label' => 'A'], ['key' => 'a', 'label' => 'B']]])->assertSessionHasErrors('handover_documents.0.key');
    }

    public function test_a_deactivated_template_is_no_longer_proposed(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $first = $this->template();
        $second = $this->template(['name' => 'Otra revisión']);
        $proposed = fn () => collect($this->get('/work-orders/create')->inertiaProps('templates'))->first(fn ($item) => $item['service_type'] === 'electrical' && $item['kind'] === 'maintenance')['id'];
        $resolved = fn () => app(WorkOrderTemplateResolver::class)->resolveForServiceType('electrical', 'maintenance')->id;

        $this->assertSame([$first->id, $first->id], [$proposed(), $resolved()]);
        $this->patch("/operations/work-order-templates/{$first->id}", ['is_active' => false])->assertSessionHasNoErrors();
        $this->assertSame([$second->id, $second->id], [$proposed(), $resolved()]);
        $this->get('/operations/work-order-templates')->assertInertia(fn (Assert $page) => $page->where('templates', fn ($items) => collect($items)->firstWhere('id', $first->id)['is_active'] === false));
    }

    public function test_a_template_used_by_an_active_maintenance_plan_stays_usable(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $template = $this->template();
        $plan = MaintenancePlan::create(['installation_id' => $this->site()->id, 'work_order_template_id' => $template->id, 'name' => 'Plan', 'interval_months' => 12, 'starts_on' => today(), 'next_due_on' => today()->addMonth(), 'is_active' => true]);
        $url = "/operations/work-order-templates/{$template->id}";

        foreach ([['is_active' => false], ['kind' => 'repair'], ['service_type' => 'solar']] as $change) {
            $this->patch($url, $change)->assertSessionHasErrors('is_active');
        }
        $this->patch($url, ['name' => 'Revisión con otro nombre'])->assertSessionHasNoErrors();
        $this->assertTrue($template->refresh()->is_active);
        $this->assertSame(['maintenance', 'electrical', 'Revisión con otro nombre'], [$template->kind, $template->service_type, $template->name]);

        $plan->update(['is_active' => false]);
        $this->patch($url, ['is_active' => false])->assertSessionHasNoErrors();
        $this->assertFalse($template->refresh()->is_active);
    }

    public function test_the_installation_search_answers_without_reloading_and_only_with_own_records(): void
    {
        $commercial = User::factory()->create(['role' => 'commercial']);
        [$customer, $namesake] = collect([1, 2])->map(fn () => Person::create(['category' => 'customer', 'first_name' => 'Elena', 'last_name' => 'Marín']))->all();
        $this->site(['project_reference' => 'SYN-1', 'commercial_user_id' => $commercial->id, 'person_id' => $customer->id, 'site_city' => 'Toledo']);
        $this->site(['project_reference' => 'SYN-2', 'commercial_user_id' => User::factory()->create(['role' => 'commercial'])->id, 'person_id' => $namesake->id, 'site_city' => 'Toledo']);
        $search = fn (string $q) => $this->getJson('/work-orders/create?q='.urlencode($q))->assertOk()->json('installations');

        $this->actingAs($commercial);
        foreach (['marin', 'toledo', 'SYN-'] as $term) {
            $this->assertSame(['SYN-1'], array_column($search($term), 'project_reference'), $term);
        }
        $this->assertSame('Elena Marín', $search('SYN-1')[0]['customer']);
        $this->assertSame([], $search('Cuenca'));
    }

    public function test_only_an_administrator_sees_everyones_availability_with_all_the_reasons(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $ready = User::factory()->create(['role' => 'technician']);
        $away = User::factory()->create(['role' => 'technician']);
        $week = array_fill(1, 7, [['start' => '08:00', 'end' => '16:00']]);
        FieldServiceProfile::create(['user_id' => $ready->id, 'weekly_schedule' => $week, 'daily_capacity_minutes' => 480, 'skills' => ['solar'], 'is_available' => true]);
        FieldServiceProfile::create(['user_id' => $away->id, 'weekly_schedule' => $week, 'daily_capacity_minutes' => 480, 'skills' => [], 'is_available' => false]);
        $site = $this->site();
        $template = $this->template(['required_skills' => ['solar']]);
        $url = '/operations/vehicles/availability?'.http_build_query(['starts_at' => '2026-08-10T09:00', 'ends_at' => '2026-08-10T10:30', 'installation_id' => $site->id, 'kind' => 'maintenance', 'work_order_template_id' => $template->id, 'all_technicians' => 1]);

        $technicians = collect($this->actingAs($admin)->getJson($url)->assertOk()->json('technicians'))->keyBy('id');
        $this->assertSame('available', $technicians[$ready->id]['status']);
        $this->assertSame('unavailable', $technicians[$away->id]['status']);
        $this->assertCount(2, $technicians[$away->id]['issues']);
        $withVehicle = collect($this->getJson($url.'&with_vehicle=1')->json('technicians'))->keyBy('id');
        $this->assertSame('unknown', $withVehicle[$ready->id]['status']);

        $this->actingAs(User::factory()->create(['role' => 'commercial']))->getJson($url)->assertOk()->assertJsonPath('technicians', null);
        $this->actingAs($ready)->getJson($url)->assertForbidden();
    }
}
