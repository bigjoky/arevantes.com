<?php

namespace Tests\Feature\Api;

use App\Models\CrmActivity;
use App\Models\FieldServiceProfile;
use App\Models\Installation;
use App\Models\MonitoringAlert;
use App\Models\Opportunity;
use App\Models\Person;
use App\Models\User;
use App\Models\WorkOrder;
use App\Notifications\MonitoringIncidentNotification;
use App\Notifications\WorkOrderAssignmentNotification;
use App\Services\Work\WorkOrderCrew;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobileTodayTest extends TestCase
{
    use RefreshDatabase;

    private function technician(): User
    {
        $technician = User::factory()->create(['role' => 'technician']);
        FieldServiceProfile::create(['user_id' => $technician->id, 'weekly_schedule' => array_fill(1, 7, [['start' => '00:00', 'end' => '24:00']]), 'daily_capacity_minutes' => 1440, 'is_available' => true]);

        return $technician;
    }

    private function installation(array $attributes = []): Installation
    {
        return Installation::create(['service_type' => 'solar', 'status' => 'in_progress', 'site_address_line_1' => 'Calle Sol 1', 'site_name' => 'Biliton 5', 'project_reference' => 'PRJ-1', ...$attributes]);
    }

    public function test_work_orders_and_activities_include_the_customer_phone_unless_do_not_contact(): void
    {
        $technician = $this->technician();
        $ana = Person::create(['category' => 'customer', 'first_name' => 'Ana', 'last_name' => 'López', 'phone' => '612345678', 'country' => 'Spain']);
        $quiet = Person::create(['category' => 'customer', 'first_name' => 'Marta', 'company_name' => 'Callada SL', 'phone' => '699999999', 'country' => 'Spain', 'do_not_contact' => true]);
        $first = $this->installation(['person_id' => $ana->id]);
        $second = $this->installation(['person_id' => $quiet->id, 'project_reference' => 'PRJ-2']);
        $order = WorkOrder::create(['installation_id' => $first->id, 'assigned_user_id' => $technician->id, 'number' => 'WO-1', 'title' => 'Instalar', 'kind' => 'installation', 'status' => 'planned', 'scheduled_start' => now()->addDay()]);
        WorkOrder::create(['installation_id' => $second->id, 'assigned_user_id' => $technician->id, 'number' => 'WO-2', 'title' => 'Revisar', 'kind' => 'maintenance', 'status' => 'planned', 'scheduled_start' => now()->addDays(2)]);
        CrmActivity::create(['installation_id' => $second->id, 'assigned_user_id' => $technician->id, 'type' => 'visit', 'title' => 'Visita', 'status' => 'pending', 'priority' => 'normal']);
        Sanctum::actingAs($technician, ['mobile']);

        $orders = collect($this->getJson('/api/mobile/v1/work-orders')->assertOk()->json('data'))->keyBy('number');
        $this->assertSame(['Ana López', '612345678'], [$orders['WO-1']['installation']['customer_name'], $orders['WO-1']['installation']['customer_phone']]);
        $this->assertSame(['Callada SL', null], [$orders['WO-2']['installation']['customer_name'], $orders['WO-2']['installation']['customer_phone']]);
        $this->getJson("/api/mobile/v1/work-orders/{$order->id}")->assertJsonPath('data.installation.customer_phone', '612345678');
        $this->getJson('/api/mobile/v1/activities')->assertJsonPath('data.0.installation.customer_name', 'Callada SL')->assertJsonPath('data.0.installation.customer_phone', null);
        // Órdenes en los próximos 3 días: recorre la comprobación de material sin plan de materiales.
        $this->getJson('/api/mobile/v1/today')->assertOk()->assertJsonMissing(['kind' => 'material_not_ready']);
    }

    public function test_today_lists_the_users_alerts_sorted_by_severity(): void
    {
        $technician = $this->technician();
        $mine = $this->installation(['technician_user_id' => $technician->id]);
        $foreign = $this->installation(['project_reference' => 'PRJ-X']);
        MonitoringAlert::create(['installation_id' => $mine->id, 'provider' => 'huawei', 'status' => 'fault', 'message' => 'Inversor sin red', 'occurrences' => 3, 'started_at' => now()->subHours(3), 'last_seen_at' => now()]);
        MonitoringAlert::create(['installation_id' => $foreign->id, 'provider' => 'huawei', 'status' => 'fault', 'message' => 'Ajena', 'occurrences' => 3, 'started_at' => now()->subHour(), 'last_seen_at' => now()]);
        $late = WorkOrder::create(['installation_id' => $mine->id, 'assigned_user_id' => $technician->id, 'number' => 'WO-LATE', 'title' => 'Atrasada', 'kind' => 'maintenance', 'status' => 'planned', 'scheduled_start' => now()->subDays(4), 'scheduled_end' => now()->subDays(3)]);
        $a = WorkOrder::create(['installation_id' => $mine->id, 'assigned_user_id' => $technician->id, 'number' => 'WO-A', 'title' => 'A', 'kind' => 'maintenance', 'status' => 'planned', 'scheduled_start' => now()->addDays(5)->setTime(9, 0), 'scheduled_end' => now()->addDays(5)->setTime(12, 0)]);
        $b = WorkOrder::create(['installation_id' => $mine->id, 'assigned_user_id' => $technician->id, 'number' => 'WO-B', 'title' => 'B', 'kind' => 'maintenance', 'status' => 'planned', 'scheduled_start' => now()->addDays(5)->setTime(11, 0), 'scheduled_end' => now()->addDays(5)->setTime(13, 0)]);
        $activity = CrmActivity::create(['installation_id' => $mine->id, 'assigned_user_id' => $technician->id, 'type' => 'call', 'title' => 'Llamar al cliente', 'status' => 'pending', 'priority' => 'normal', 'due_at' => now()->subDay()]);
        $technician->notify(new MonitoringIncidentNotification(MonitoringAlert::firstOrFail()));
        Sanctum::actingAs($technician, ['mobile']);

        // 3 órdenes asignadas (bandeja) + 1 incidencia de monitorización.
        $response = $this->getJson('/api/mobile/v1/today')->assertOk()->assertJsonPath('data.unread_notifications', 4);
        $alerts = collect($response->json('data.alerts'));
        $ids = $alerts->pluck('id')->all();

        $this->assertContains('monitoring-'.MonitoringAlert::where('installation_id', $mine->id)->value('id'), $ids);
        $this->assertNotContains('monitoring-'.MonitoringAlert::where('installation_id', $foreign->id)->value('id'), $ids);
        $this->assertContains('overdue_work_order-'.$late->id, $ids);
        $this->assertContains('schedule_conflict-'.$a->id, $ids);
        $this->assertContains('schedule_conflict-'.$b->id, $ids);
        $this->assertContains('overdue_activity-'.$activity->id, $ids);
        $this->assertSame('critical', $alerts->firstWhere('id', 'overdue_work_order-'.$late->id)['severity']);
        $this->assertSame(['type' => 'activity', 'id' => $activity->id], $alerts->firstWhere('kind', 'overdue_activity')['target']);
        $severities = $alerts->pluck('severity')->all();
        $this->assertSame($severities, collect($severities)->sortBy(fn ($s) => ['critical' => 0, 'warning' => 1, 'info' => 2][$s])->values()->all());
    }

    public function test_commercial_sees_follow_ups_for_their_own_opportunities_only(): void
    {
        $commercial = User::factory()->create(['role' => 'commercial']);
        $other = User::factory()->create(['role' => 'commercial']);
        $person = Person::create(['category' => 'customer', 'first_name' => 'Luis', 'country' => 'Spain']);
        $sla = Opportunity::create(['person_id' => $person->id, 'owner_user_id' => $commercial->id, 'created_by' => $commercial->id, 'code' => 'OPP-1', 'title' => 'Sin respuesta', 'stage' => 'new', 'probability' => 10, 'estimated_value' => 100, 'first_response_due_at' => now()->subHour()]);
        $closing = Opportunity::create(['person_id' => $person->id, 'owner_user_id' => $commercial->id, 'created_by' => $commercial->id, 'code' => 'OPP-2', 'title' => 'Cierre vencido', 'stage' => 'proposal', 'probability' => 50, 'estimated_value' => 100, 'expected_close_on' => today()->subDays(2)]);
        $foreign = Opportunity::create(['person_id' => $person->id, 'owner_user_id' => $other->id, 'created_by' => $other->id, 'code' => 'OPP-3', 'title' => 'Ajena', 'stage' => 'new', 'probability' => 10, 'estimated_value' => 100, 'first_response_due_at' => now()->subHour()]);
        Sanctum::actingAs($commercial, ['mobile']);

        $alerts = collect($this->getJson('/api/mobile/v1/today')->assertOk()->json('data.alerts'))->keyBy('id');
        $this->assertSame('critical', $alerts['commercial_follow_up-'.$sla->id]['severity']);
        $this->assertSame('warning', $alerts['commercial_follow_up-'.$closing->id]['severity']);
        $this->assertSame(['type' => 'opportunity', 'id' => $closing->id], $alerts['commercial_follow_up-'.$closing->id]['target']);
        $this->assertArrayNotHasKey('commercial_follow_up-'.$foreign->id, $alerts->all());
    }

    public function test_notification_inbox_pages_targets_and_marks_as_read(): void
    {
        $technician = $this->technician();
        $admin = User::factory()->create(['role' => 'admin']);
        $mine = $this->installation(['technician_user_id' => $technician->id]);
        $foreign = $this->installation();
        $this->actingAs($admin);
        $order = WorkOrder::create(['installation_id' => $mine->id, 'assigned_user_id' => $technician->id, 'number' => 'WO-N', 'title' => 'Asignada', 'kind' => 'installation', 'status' => 'planned', 'scheduled_start' => now()->addDay()]);
        $alert = MonitoringAlert::create(['installation_id' => $foreign->id, 'provider' => 'huawei', 'status' => 'fault', 'message' => 'Ajena', 'occurrences' => 3, 'started_at' => now(), 'last_seen_at' => now()]);
        $technician->notify(new MonitoringIncidentNotification($alert));
        $order->update(['scheduled_start' => now()->addDays(2)]);
        $this->assertSame(3, $technician->notifications()->count());
        $this->assertSame(2, $technician->notifications()->where('type', WorkOrderAssignmentNotification::class)->count());
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($technician, ['mobile']);

        $first = $this->getJson('/api/mobile/v1/notifications?limit=2')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('unread_count', 3);
        $this->assertNotNull($first->json('next_cursor'));
        $rest = $this->getJson('/api/mobile/v1/notifications?limit=2&cursor='.urlencode($first->json('next_cursor')))->assertJsonCount(1, 'data');
        $items = collect($first->json('data'))->merge($rest->json('data'));
        $targets = $items->pluck('target')->all();
        $this->assertContains(['type' => 'work_order', 'id' => $order->id], $targets);
        $this->assertContains(null, $targets, 'Monitoring of a foreign installation has no target');
        $this->assertStringNotContainsString('http', json_encode($items));

        $id = $items->first()['id'];
        $this->postJson("/api/mobile/v1/notifications/{$id}/read")->assertNoContent();
        $this->postJson("/api/mobile/v1/notifications/{$id}/read")->assertNoContent();
        $this->getJson('/api/mobile/v1/today')->assertJsonPath('data.unread_notifications', 2);
        $foreignNotification = $admin->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'x', 'data' => ['message' => 'x']]);
        $this->postJson("/api/mobile/v1/notifications/{$foreignNotification->id}/read")->assertNotFound();
        $this->postJson('/api/mobile/v1/notifications/read-all')->assertNoContent();
        $this->getJson('/api/mobile/v1/notifications')->assertJsonPath('unread_count', 0);
    }

    public function test_technician_does_not_get_inbox_entries_for_their_own_changes(): void
    {
        $technician = $this->technician();
        $this->actingAs($technician);
        $order = WorkOrder::create(['installation_id' => $this->installation()->id, 'assigned_user_id' => $technician->id, 'number' => 'WO-SELF', 'title' => 'Propia', 'kind' => 'installation', 'status' => 'planned', 'scheduled_start' => now()->addDay()]);
        $order->update(['scheduled_start' => now()->addDays(3), 'status' => 'in_progress']);

        $this->assertSame(0, $technician->notifications()->count());
    }

    public function test_the_whole_team_gets_the_inbox_entries_and_alerts_of_its_orders(): void
    {
        [$responsible, $companion, $stranger] = [$this->technician(), $this->technician(), $this->technician()];
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $order = WorkOrder::create(['installation_id' => $this->installation()->id, 'assigned_user_id' => $responsible->id, 'number' => 'WO-TEAM', 'title' => 'En equipo', 'kind' => 'installation', 'status' => 'planned', 'scheduled_start' => now()->subDays(4), 'scheduled_end' => now()->subDays(3)]);
        app(WorkOrderCrew::class)->save($order, [['key' => "user:{$companion->id}", 'roles' => ['electrician']]], 'Prueba', auth()->id());
        $this->assertSame([1, 1], [$responsible->notifications()->count(), $companion->notifications()->count()]);
        $order->fresh()->update(['instructions' => 'Llevad la escalera larga']);
        $this->assertSame([2, 2, 0], [$responsible->notifications()->count(), $companion->notifications()->count(), $stranger->notifications()->count()]);
        $order->fresh()->update(['status' => 'in_progress']);
        $this->assertSame(2, $companion->notifications()->count());

        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($companion, ['mobile']);
        $target = ['type' => 'work_order', 'id' => $order->id];
        $this->getJson('/api/mobile/v1/notifications')->assertOk()->assertJsonPath('data.0.target', $target);
        $this->assertSame($target, collect($this->getJson('/api/mobile/v1/today')->json('data.alerts'))->firstWhere('kind', 'overdue_work_order')['target']);
        Sanctum::actingAs($stranger, ['mobile']);
        $this->getJson('/api/mobile/v1/today')->assertJsonPath('data.alerts', []);
    }
}
