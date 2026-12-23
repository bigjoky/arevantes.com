<?php

namespace Tests\Feature;

use App\Models\CrmActivity;
use App\Models\FieldServiceProfile;
use App\Models\Installation;
use App\Models\OperationalVehicle;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OperationsCalendarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 11, 2)->setTime(8, 0));
    }

    private function technician(): User
    {
        $user = User::factory()->create(['role' => 'technician']);
        FieldServiceProfile::create(['user_id' => $user->id, 'weekly_schedule' => array_fill(1, 7, [['start' => '08:00', 'end' => '18:00']]), 'daily_capacity_minutes' => 480, 'is_available' => true]);

        return $user;
    }

    private function order(array $fields = [], array $installation = []): WorkOrder
    {
        return WorkOrder::create([...['installation_id' => Installation::create(['service_type' => 'solar', 'status' => 'scheduled', 'site_address_line_1' => 'Synthetic street', ...$installation])->id, 'number' => 'SYN-'.str()->uuid(), 'title' => 'Synthetic', 'kind' => 'maintenance', 'status' => 'planned'], ...$fields]);
    }

    private function queries(string $url): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get($url)->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }

    public function test_calendar_and_dashboard_use_the_same_queries_with_more_orders(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);
        $add = function (int $count) use ($admin): void {
            foreach (range(1, $count) as $n) {
                $vehicle = OperationalVehicle::create(['registration' => 'SYN'.str()->random(8), 'registration_key' => 'SYN'.str()->random(8), 'name' => 'Synthetic', 'status' => 'available', 'created_by' => $admin->id]);
                $day = 2 + $n % 5;
                $this->order(['assigned_user_id' => $this->technician()->id, 'vehicle_id' => $vehicle->id, 'scheduled_start' => "2026-11-0{$day} 09:00", 'scheduled_end' => "2026-11-0{$day} 11:00"]);
                $this->order();
            }
        };
        $urls = ['/operations', '/operations/calendar?week=2026-11-02', '/operations/calendar?week=2026-11-02&view=month', '/operations/tasks'];
        $add(5);
        array_map($this->queries(...), $urls);
        $few = array_map($this->queries(...), $urls);
        $add(20);
        $many = array_map($this->queries(...), $urls);
        $this->assertSame(array_combine($urls, $few), array_combine($urls, $many));
    }

    public function test_each_activity_is_either_in_the_calendar_or_in_tasks(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $this->actingAs($user);
        $make = fn (string $title, array $fields) => CrmActivity::create(['title' => $title, 'type' => 'task', 'status' => 'pending', 'assigned_user_id' => $user->id, ...$fields]);
        $make('Planned task', ['starts_at' => '2026-11-03 09:00', 'due_at' => '2026-11-03 10:00']);
        $make('Visit with start only', ['type' => 'visit', 'starts_at' => '2026-11-04 09:00']);
        $make('Undated visit', ['type' => 'visit']);
        $make('Task with a due date', ['due_at' => '2026-11-03 10:00']);
        $make('Linked visit', ['type' => 'visit', 'starts_at' => '2026-11-03 09:00', 'due_at' => '2026-11-03 10:00', 'work_order_id' => $this->order()->id]);

        $titles = fn (string $prop, array $expected) => fn (Assert $p) => $p->where($prop, fn (Collection $rows) => $rows->pluck('title')->sort()->values()->all() === $expected);
        $this->get('/operations/calendar')->assertInertia($titles('activities', ['Planned task', 'Visit with start only']));
        $this->get('/operations/tasks')->assertInertia($titles('activities.data', ['Task with a due date', 'Undated visit']));
    }

    public function test_former_addresses_lead_to_the_new_pages_with_their_filters(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->get('/operations/planning?owner=3&week=2026-11-02')->assertRedirect(route('operations.calendar', ['owner' => 3, 'week' => '2026-11-02']));
        $this->get('/operations/agenda?view=day')->assertRedirect(route('operations.calendar', ['view' => 'day']));
        $this->get('/operations/activities')->assertRedirect(route('operations.tasks'));
        $this->get('/operations/activities?view=today&focus=7')->assertRedirect(route('operations.tasks', ['focus' => 7]));
        $this->get('/operations/activities?view=month&week=2026-11-02')->assertRedirect(route('operations.calendar', ['view' => 'month', 'week' => '2026-11-02']));
        $this->get('/operations?focus=7')->assertRedirect(route('operations.tasks', ['focus' => 7]));
    }

    public function test_technicians_and_commercials_only_see_people_related_to_their_work(): void
    {
        [$own, $other] = [$this->technician(), $this->technician()];
        $commercial = User::factory()->create(['role' => 'commercial']);
        $dates = ['scheduled_start' => '2026-11-03 09:00', 'scheduled_end' => '2026-11-03 10:00'];
        $this->order(['assigned_user_id' => $own->id, ...$dates], ['commercial_user_id' => $commercial->id]);
        $this->order(['assigned_user_id' => $other->id, ...$dates]);

        $this->actingAs($commercial)->get('/operations/calendar')->assertInertia(fn (Assert $p) => $p->has('orders', 1)
            ->where('people', fn (Collection $people) => $people->pluck('id')->sort()->values()->all() === collect([$own->id, $commercial->id])->sort()->values()->all())
            ->where('owners', fn (Collection $owners) => $owners->pluck('id')->all() === [$commercial->id]));
        $this->actingAs($own)->get('/operations/calendar?owner='.$other->id)->assertInertia(fn (Assert $p) => $p->has('orders', 0)->where('calendarUser', null)->where('calendarDays', []));
        $this->get('/operations/calendar')->assertInertia(fn (Assert $p) => $p->has('orders', 1)->has('people', 1)->where('people.0.id', $own->id));
    }

    public function test_dashboard_attention_and_its_link_agree(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $late = $this->order(['assigned_user_id' => $this->technician()->id, 'scheduled_start' => '2026-10-30 09:00', 'scheduled_end' => '2026-10-30 10:00']);
        $blocked = $this->order(['status' => 'blocked', 'blocked_reason' => 'Synthetic']);
        $this->order(['status' => 'completed', 'completed_at' => now()]);
        $ids = fn (Collection $rows) => $rows->pluck('id')->sort()->values()->all() === [$late->id, $blocked->id];
        $this->get('/operations')->assertInertia(fn (Assert $p) => $p->where('attention', $ids));
        $this->get('/work-orders?metric=attention')->assertInertia(fn (Assert $p) => $p->where('orders.data', $ids));
    }

    public function test_pages_require_access_to_operations(): void
    {
        foreach (['/operations/calendar', '/operations/tasks', '/operations/planning', '/operations/agenda', '/operations/activities'] as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
    }
}
