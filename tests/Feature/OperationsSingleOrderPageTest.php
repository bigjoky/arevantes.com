<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\FieldServiceProfile;
use App\Models\Installation;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** One order page: what the former management page did, without losing functions or permissions. */
class OperationsSingleOrderPageTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        $user = User::factory()->create(['role' => $role]);
        FieldServiceProfile::create(['user_id' => $user->id, 'daily_capacity_minutes' => 480, 'is_available' => true, 'skills' => [],
            'weekly_schedule' => array_fill(1, 5, [['start' => '08:00', 'end' => '17:00']])]);

        return $user;
    }

    private function order(array $values = []): WorkOrder
    {
        $installation = Installation::create(['service_type' => 'electrical', 'status' => 'survey_booked', 'site_address_line_1' => 'Calle Prueba 1']);

        return WorkOrder::create(['installation_id' => $installation->id, 'number' => 'OPS-'.str()->uuid(), 'title' => 'Trabajo de prueba', 'kind' => 'maintenance', 'status' => 'planned', ...$values]);
    }

    private function document(WorkOrder $order, string $status = 'internal', array $values = [])
    {
        return $order->attachments()->create(['kind' => 'document', 'original_name' => 'certificado.pdf', 'path' => 'test/certificado.pdf', 'mime_type' => 'application/pdf', 'size' => 10, 'publication_status' => $status, ...$values]);
    }

    public function test_old_addresses_lead_to_the_order_the_list_or_the_new_order_form(): void
    {
        $order = $this->order();
        $this->actingAs($this->user('admin'));
        $this->get('/work-orders/manage?work_order='.$order->id)->assertRedirect('/work-orders/'.$order->id);
        $this->get('/work-orders/manage')->assertRedirect('/work-orders');
        $this->get('/work-orders?create=1')->assertRedirect('/work-orders/create');
        $this->get('/work-orders')->assertOk();
    }

    public function test_every_former_tab_opens_the_section_that_now_holds_it(): void
    {
        $order = $this->order();
        $this->actingAs($this->user('admin'));
        foreach (['summary' => 'work', 'tasks' => 'work', 'technicians' => 'work', 'documents' => 'work', 'photos' => 'work', 'materials' => 'materials', 'reports' => 'hours', 'activity' => 'history', 'work' => 'work', 'hours' => 'hours', 'history' => 'history'] as $old => $new) {
            $this->get("/work-orders/{$order->id}?tab={$old}")->assertOk()
                ->assertInertia(fn (Assert $page) => $page->component('work-orders/show')->where('tab', $new)->has('completion')->has('transitions'));
        }
        $this->get("/work-orders/{$order->id}?tab=other")->assertSessionHasErrors('tab');
    }

    public function test_a_technician_cannot_open_someone_elses_order_through_the_old_address(): void
    {
        $order = $this->order(['assigned_user_id' => $this->user('technician')->id]);
        $this->actingAs($this->user('technician'));
        $this->followingRedirects()->get('/work-orders/manage?work_order='.$order->id)->assertForbidden();
    }

    public function test_a_commercial_opens_only_orders_of_their_own_installations(): void
    {
        $commercial = $this->user('commercial');
        $own = $this->order();
        $own->installation->update(['commercial_user_id' => $commercial->id]);
        $foreign = $this->order();
        $this->actingAs($commercial)->get('/work-orders/'.$own->id)->assertOk();
        $this->followingRedirects()->get('/work-orders/manage?work_order='.$foreign->id)->assertForbidden();
    }

    public function test_files_show_version_review_and_whether_they_can_be_deleted(): void
    {
        $admin = $this->user('admin');
        $order = $this->order();
        $this->document($order, 'published', ['document_version' => 2, 'reviewed_by' => $admin->id]);
        $this->document($order, 'internal', ['caption' => 'Borrador']);
        $this->actingAs($admin)->get('/work-orders/'.$order->id)->assertInertia(fn (Assert $page) => $page
            ->where('canPublish', true)->has('files', 2)
            ->where('files', fn ($files) => collect($files)->firstWhere('publication_status', 'published')['reviewer']['name'] === $admin->name
                && collect($files)->firstWhere('publication_status', 'published')['document_version'] === 2
                && collect($files)->firstWhere('publication_status', 'published')['can_delete'] === false
                && collect($files)->firstWhere('publication_status', 'internal')['can_delete'] === true)
            ->missing('files.0.path'));
    }

    public function test_deleting_follows_the_same_rule_the_page_shows(): void
    {
        $this->actingAs($this->user('admin'));
        $order = $this->order();
        $before = $this->document($order);
        $published = $this->document($order, 'published');
        $this->travel(1)->minutes();
        $order->update(['status' => 'completed', 'completed_at' => now()]);
        $this->travel(1)->minutes();
        $after = $this->document($order);

        $this->get('/work-orders/'.$order->id)->assertInertia(fn (Assert $page) => $page->where('files', fn ($files) => collect($files)->where('can_delete', true)->pluck('id')->all() === [$after->id]));
        $this->delete("/work-orders/{$order->id}/attachments/{$before->id}");
        $this->delete("/work-orders/{$order->id}/attachments/{$published->id}");
        $this->delete("/work-orders/{$order->id}/attachments/{$after->id}")->assertRedirect();
        $this->assertModelExists($before);
        $this->assertModelExists($published);
        $this->assertModelMissing($after);
    }

    public function test_hours_total_all_entries_and_show_cost_only_with_finance_permission(): void
    {
        $technician = $this->user('technician');
        $order = $this->order(['assigned_user_id' => $technician->id]);
        foreach ([60, 90] as $minutes) {
            $order->timeEntries()->create(['user_id' => $technician->id, 'started_at' => now()->subHours(3), 'ended_at' => now()->subHour(), 'duration_minutes' => $minutes, 'hourly_cost' => 20, 'travel_km' => 10, 'mileage_rate' => 0.5]);
        }
        $url = '/work-orders/'.$order->id.'?tab=hours';
        $this->actingAs($this->user('admin'))->get($url)->assertInertia(fn (Assert $page) => $page
            ->where('hoursTotal.minutes', 150)->where('hoursTotal.travel_km', 20)->where('hoursTotal.cost', 60)
            ->has('content.data.0.cost')->has('timeDefaults.hourly_cost')->has('timeUsers', 2));
        $this->actingAs($technician)->get($url)->assertInertia(fn (Assert $page) => $page
            ->where('hoursTotal.minutes', 150)->missing('hoursTotal.cost')->missing('content.data.0.cost')
            ->where('timeDefaults', null)->where('timeUsers', []));
    }

    public function test_a_timer_running_on_another_order_is_announced(): void
    {
        $technician = $this->user('technician');
        $order = $this->order(['assigned_user_id' => $technician->id]);
        $other = $this->order(['assigned_user_id' => $technician->id]);
        $other->timeEntries()->create(['user_id' => $technician->id, 'started_at' => now(), 'hourly_cost' => 20, 'mileage_rate' => 0]);
        $this->actingAs($technician)->get('/work-orders/'.$order->id.'?tab=hours')->assertInertia(fn (Assert $page) => $page
            ->where('otherTimer.id', $other->id)->where('runningTimer', null)->missing('otherTimer.hourly_cost'));
    }

    public function test_material_actions_are_offered_only_with_catalog_permission(): void
    {
        $technician = $this->user('technician');
        $order = $this->order(['assigned_user_id' => $technician->id, 'kind' => 'installation']);
        $url = '/work-orders/'.$order->id.'?tab=materials';
        $this->actingAs($technician)->get($url)->assertInertia(fn (Assert $page) => $page
            ->where('canConsume', true)->where('canRelease', false)->where('materialOptions', null)->where('suppliers', []));
        $this->actingAs($this->user('admin'))->get($url)->assertInertia(fn (Assert $page) => $page
            ->where('canRelease', true)->has('materialOptions.products')->has('materialPlan.totals'));
    }

    public function test_list_counts_follow_the_other_filters_but_not_the_state(): void
    {
        $this->order();
        $this->order(['kind' => 'repair', 'status' => 'blocked']);
        $this->order(['kind' => 'repair']);
        $this->actingAs($this->user('admin'))->get('/work-orders?kind=repair&status=blocked')->assertInertia(fn (Assert $page) => $page
            ->where('orders.total', 1)->where('counts.blocked', 1)->where('counts.planned', 1));
    }

    public function test_moving_several_orders_can_be_confirmed_despite_warnings_and_is_recorded(): void
    {
        $technician = $this->user('technician');
        $this->actingAs($this->user('admin'));
        $orders = [$this->order(['assigned_user_id' => $technician->id]), $this->order(['assigned_user_id' => $technician->id])];
        $payload = ['reason' => 'Lluvia', 'items' => collect($orders)->map(fn (WorkOrder $order, int $index) => [
            'work_order_id' => $order->id, 'assigned_user_id' => $technician->id,
            'scheduled_start' => '2027-02-06T'.(9 + $index).':00', 'scheduled_end' => '2027-02-06T'.(10 + $index).':00',
        ])->map(fn (array $item) => str_replace('T9:', 'T09:', $item))->all()];

        // A Saturday outside working hours: rejected as a whole until someone confirms it.
        $this->patch('/work-orders/bulk-reschedule', $payload)->assertSessionHasErrors('schedule_warnings');
        $this->assertNull($orders[0]->refresh()->scheduled_start);
        $this->patch('/work-orders/bulk-reschedule', [...$payload, 'confirm_warnings' => true])->assertSessionHasNoErrors();
        $this->assertNotNull($orders[0]->refresh()->scheduled_start);
        $this->assertNotNull($orders[1]->refresh()->scheduled_start);
        $this->assertSame(2, AuditLog::where('event', 'schedule_warning_confirmed')->count());
    }
}
