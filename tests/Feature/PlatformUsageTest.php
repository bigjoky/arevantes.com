<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\WorkspaceNavigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PlatformUsageTest extends TestCase
{
    use RefreshDatabase;

    public function test_visits_are_aggregated_per_day_route_and_user_without_urls(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);

        $this->get('/admin/health')->assertOk();
        $this->get('/admin/health?ignored=secret')->assertOk();

        $rows = DB::table('platform_usage_days')->where('route_name', 'admin.health.index')->get();
        $this->assertCount(1, $rows);
        $this->assertSame(2, (int) $rows->first()->hits);
        $this->assertSame('GET', $rows->first()->method);
        $this->assertSame($admin->id, (int) $rows->first()->user_id);
        $this->assertStringNotContainsString('secret', json_encode(DB::table('platform_usage_days')->get()));
    }

    public function test_guests_failed_requests_and_disabled_recording_are_not_counted(): void
    {
        $this->get('/admin/health');
        $this->actingAs(User::factory()->create(['role' => 'technician']))->get('/admin/health')->assertForbidden();
        config(['usage.enabled' => false]);
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get('/admin/health')->assertOk();

        $this->assertSame(0, DB::table('platform_usage_days')->count());
    }

    public function test_report_lists_used_and_unused_routes_and_census(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get('/admin/health')->assertOk();

        $this->get('/admin/usage?days=7')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/usage')
            ->where('report.days', 7)
            ->where('report.routes', fn ($routes) => collect($routes)->contains(fn ($r) => $r['route'] === 'admin.health.index' && $r['hits'] === 1 && $r['users'] === 1 && $r['kind'] === 'screen'))
            ->where('report.unused', fn ($routes) => collect($routes)->contains('route', 'work-orders.index') && ! collect($routes)->contains('route', 'admin.health.index') && ! collect($routes)->contains(fn ($r) => str_starts_with($r['route'], 'api.')))
            ->where('census', fn ($groups) => collect($groups)->pluck('group')->contains('Facturas recibidas')));
    }

    public function test_only_administrators_can_open_the_report_and_old_records_are_pruned(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'technician']))->get('/admin/usage')->assertForbidden();

        $user = User::factory()->create();
        DB::table('platform_usage_days')->insert([
            ['day' => now()->subDays(400)->toDateString(), 'route_name' => 'old.route', 'method' => 'GET', 'user_id' => $user->id, 'role' => null, 'hits' => 3],
            ['day' => now()->toDateString(), 'route_name' => 'new.route', 'method' => 'GET', 'user_id' => $user->id, 'role' => null, 'hits' => 1],
        ]);
        $this->artisan('data:prune-retention')->assertSuccessful();
        $this->assertSame(['new.route'], DB::table('platform_usage_days')->pluck('route_name')->all());
        $this->artisan('platform:usage-report --census')->assertSuccessful();
    }

    public function test_usage_report_is_visible_in_the_company_menu_for_administrators_only(): void
    {
        $child = fn (User $user) => collect(app(WorkspaceNavigation::class)->for($user))
            ->firstWhere('id', 'company')['children'] ?? [];

        $admin = collect($child(User::factory()->create(['role' => 'admin'])))->firstWhere('id', 'company.usage');
        $this->assertSame('/admin/usage', $admin['href'] ?? null);
        $this->assertSame('Uso de la plataforma', $admin['title'] ?? null);

        $this->assertNull(collect($child(User::factory()->create(['role' => 'technician'])))->firstWhere('id', 'company.usage'));
    }
}
