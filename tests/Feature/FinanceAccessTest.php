<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Models\PermissionProfile;
use App\Models\User;
use App\Services\Ai\BusinessContextBuilder;
use App\Services\Ai\RelevantBusinessContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Tests\TestCase;

/** SEC-ASSIGN-FINANCE: company accounts are for administration, the finance profile and individual grants. */
class FinanceAccessTest extends TestCase
{
    use RefreshDatabase;

    private const KEYS = ['view-finance', 'manage-treasury', 'manage-accounting'];

    public function test_only_the_commercial_profile_loses_company_accounts(): void
    {
        $commercial = User::factory()->create(['role' => 'commercial']);
        $finance = User::factory()->create(['role' => 'commercial', 'permission_profile_id' => PermissionProfile::where('slug', 'finance')->value('id')]);
        $granted = User::factory()->withFinance()->create();
        foreach (self::KEYS as $key) {
            $this->assertFalse($commercial->can($key), $key);
            foreach ([$finance, $granted, User::factory()->create(['role' => 'admin'])] as $user) {
                $this->assertTrue($user->can($key), $key);
            }
        }
        foreach (['manage-customers', 'manage-quotes', 'manage-installations', 'manage-catalog', 'manage-purchases', 'issue-invoices', 'view-analytics-sales'] as $key) {
            $this->assertTrue($commercial->can($key), $key);
        }
    }

    public function test_the_migration_can_be_undone_and_repeated(): void
    {
        $migration = require database_path('migrations/2026_12_23_100000_remove_finance_from_commercial_profile.php');
        $keys = fn () => PermissionProfile::where('slug', 'commercial')->firstOrFail()->permissions()->whereIn('key', self::KEYS)->count();
        $migration->down();
        $migration->down();
        $this->assertSame(3, $keys());
        $migration->up();
        $migration->up();
        $this->assertSame(0, $keys());
    }

    public function test_finance_pages_are_refused_and_the_menu_only_leads_to_pages_that_open(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'commercial']));
        $checked = 0;
        foreach (app('router')->getRoutes() as $route) {
            $needsFinance = collect($route->gatherMiddleware())->contains(fn ($name) => in_array($name, array_map(fn ($key) => "can:$key", self::KEYS), true));
            if ($needsFinance && in_array('GET', $route->methods(), true) && ! str_contains($route->uri(), '{')) {
                $this->assertSame(403, $this->get('/'.$route->uri())->status(), $route->uri());
                $checked++;
            }
        }
        $this->assertGreaterThan(20, $checked);

        $navigation = $this->get('/dashboard')->assertOk()->viewData('page')['props']['auth']['navigation'];
        $links = collect(Arr::dot(json_decode(json_encode($navigation), true)))->filter(fn ($value, $key) => is_string($value) && preg_match('/(href|url)$/', $key) && str_starts_with($value, '/'))->unique();
        $this->assertGreaterThan(10, $links->count());
        foreach ($links as $link) {
            $this->assertNotSame(403, $this->get($link)->status(), $link);
        }
        $this->assertFalse($links->contains(fn ($link) => preg_match('#^/(finance|accounting|banking|fiscal|tax|expenses)#', $link) === 1));
    }

    public function test_the_assistant_and_daily_reminders_follow_the_same_permission(): void
    {
        $account = BankAccount::create(['name' => 'CUENTA-SECRETA', 'currency' => 'EUR', 'opening_balance' => 5000, 'is_active' => true]);
        BankTransaction::create(['bank_account_id' => $account->id, 'booked_on' => today()->subDays(5), 'amount' => 10, 'description' => 'MOVIMIENTO-SECRETO', 'status' => 'pending', 'import_hash' => hash('sha256', 'x')]);
        $commercial = User::factory()->create(['role' => 'commercial']);
        $granted = User::factory()->withFinance()->create();

        foreach ([[$commercial, false], [$granted, true]] as [$user, $sees]) {
            $summary = app(BusinessContextBuilder::class)->build($user);
            $this->assertStringContainsString('Sales invoices:', $summary);
            foreach (['CUENTA-SECRETA', 'Expenses:', 'Supplier invoices'] as $text) {
                $this->assertSame($sees, str_contains($summary, $text), $text);
            }
            $this->assertSame($sees, str_contains(app(RelevantBusinessContext::class)->search($user, 'MOVIMIENTO-SECRETO'), 'MOVIMIENTO-SECRETO'));
        }

        $this->artisan('crm:send-reminders')->assertSuccessful();
        $this->assertSame(0, $commercial->notifications()->where('data', 'like', '%banking%')->count());
        $this->assertSame(1, $granted->notifications()->where('data', 'like', '%banking%')->count());
    }

    public function test_only_people_with_access_are_offered_to_follow_up_accounts(): void
    {
        $commercial = User::factory()->create(['role' => 'commercial']);
        $granted = User::factory()->withFinance()->create();
        $this->assertSame([$granted->id], User::withFinanceAccess()->pluck('id')->all());
        $this->assertEqualsCanonicalizing([$commercial->id, $granted->id], User::withFinanceAccess($commercial->id)->pluck('id')->all());
    }
}
