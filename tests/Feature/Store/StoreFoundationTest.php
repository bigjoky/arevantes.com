<?php

namespace Tests\Feature\Store;

use App\Models\Permission;
use App\Models\PermissionProfile;
use App\Models\Product;
use App\Models\TaxRate;
use App\Models\Unit;
use App\Models\User;
use App\Services\Store\StorePanelAccess;
use App\Support\BusinessLineCatalog;
use App\Support\WorkspaceNavigation;
use Filament\Actions\CreateAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Lunar\Admin\Filament\Resources\CustomerGroupResource;
use Lunar\Admin\Models\Staff;
use Lunar\Facades\Telemetry;
use Lunar\Models\Customer;
use ReflectionFunction;
use Tests\TestCase;

class StoreFoundationTest extends TestCase
{
    use RefreshDatabase;

    private function userWith(string ...$keys): User
    {
        $profile = PermissionProfile::create(['name' => 'Store '.implode(',', $keys), 'slug' => 'store-'.md5(implode(',', $keys))]);
        $profile->permissions()->attach(Permission::whereIn('key', ['manage-catalog', ...$keys])->pluck('id'));

        return User::factory()->create(['role' => 'commercial', 'permission_profile_id' => $profile->id]);
    }

    public function test_lunar_keeps_its_own_tables_and_does_not_touch_arevantes_permissions(): void
    {
        $this->assertTrue(Schema::hasColumns('permissions', ['key', 'name', 'category', 'is_sensitive']));
        $this->assertFalse(Schema::hasColumn('permissions', 'guard_name'));
        foreach (['lunar_permissions', 'lunar_roles', 'lunar_model_has_roles', 'lunar_model_has_permissions', 'lunar_role_has_permissions', 'lunar_products', 'lunar_product_variants', 'lunar_staff'] as $table) {
            $this->assertTrue(Schema::hasTable($table), $table);
        }
        $this->assertSame(3, Permission::whereIn('key', ['manage-store-catalog', 'manage-store-orders', 'manage-store-settings'])->count());
        $this->assertTrue(PermissionProfile::where('slug', 'administrator')->firstOrFail()->permissions()->where('key', 'manage-store-settings')->exists());
    }

    public function test_lunar_does_not_send_telemetry(): void
    {
        $this->assertFalse(Telemetry::shouldRun());
    }

    public function test_lunar_does_not_take_over_arevantes_route_parameters(): void
    {
        $binders = (fn (): array => $this->binders)->call(app(Router::class));
        foreach ($binders as $key => $binder) {
            $class = (new ReflectionFunction($binder))->getStaticVariables()['class'] ?? null;
            $this->assertFalse(is_string($class) && str_starts_with($class, 'Lunar\\'), "Lunar binds {{$key}}");
        }

        $user = User::factory()->create(['role' => 'commercial']);
        $product = Product::create(['type' => 'product', 'sku' => 'BIND-1', 'name' => 'Cable', 'unit_id' => Unit::firstOrFail()->id, 'tax_rate_id' => TaxRate::firstOrFail()->id, 'sale_price' => 10, 'cost_price' => 5, 'is_active' => true]);
        $this->actingAs($user)->get(route('catalog.show', $product))->assertOk();
    }

    public function test_products_can_belong_to_the_store_area_but_installations_cannot(): void
    {
        $user = User::factory()->create(['role' => 'commercial']);
        $this->actingAs($user)->post(route('catalog.products.store'), [
            'type' => 'product', 'sku' => 'WEB-1', 'name' => 'Magnetotérmico 16 A',
            'unit_id' => Unit::firstOrFail()->id, 'tax_rate_id' => TaxRate::where('is_default', true)->firstOrFail()->id,
            'sale_price' => 12, 'cost_price' => 6, 'is_active' => true, 'business_lines' => ['electrical', 'supplies_store'],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(['electrical', 'supplies_store'], Product::where('sku', 'WEB-1')->firstOrFail()->business_lines);
        $this->assertNotContains('supplies_store', BusinessLineCatalog::INSTALLATION_TYPES);
    }

    public function test_the_store_panel_requires_an_arevantes_session_with_store_permissions(): void
    {
        $this->get('/lunar')->assertRedirect(route('login'));

        $this->actingAs($this->userWith())->get(route('store.panel'))->assertForbidden();
        $this->get('/lunar')->assertForbidden();
        $this->assertSame(0, Staff::count());
    }

    public function test_daily_store_permissions_no_longer_open_the_panel(): void
    {
        // Etapa 5: pedidos y catálogo se llevan desde Arevantes; el panel es solo configuración.
        $catalog = $this->userWith('manage-store-catalog');
        $this->actingAs($catalog)->get(route('store.panel'))->assertRedirect(route('store.products.index'));
        $this->get('/lunar')->assertForbidden();
        $this->get('/store/admin/products')->assertForbidden();

        $orders = $this->userWith('manage-store-orders');
        $this->actingAs($orders)->get(route('store.panel'))->assertRedirect(route('store.web-orders.index'));
        $this->get('/lunar')->assertForbidden();
        $this->get('/store/admin/orders')->assertForbidden();
        $this->assertSame(0, Staff::count());

        // Los enlaces al panel solo se ofrecen a quien puede abrirlo.
        $this->assertNull(StorePanelAccess::link('orders'));
        $this->actingAs($this->userWith('manage-store-settings'));
        $this->assertSame('/store/admin/orders', StorePanelAccess::link('orders'));
    }

    public function test_store_settings_open_the_panel_with_a_linked_staff_account(): void
    {
        $user = $this->userWith('manage-store-settings');

        $this->actingAs($user)->get(route('store.panel'))->assertRedirect(route('store.admin.settings'));
        $this->get('/lunar')->assertOk();

        $staff = Staff::where('user_id', $user->id)->firstOrFail();
        $this->assertSame($user->email, $staff->email);
        $this->assertTrue($staff->admin);
        $this->assertTrue(Auth::guard('staff')->check());
    }

    public function test_staff_permissions_follow_arevantes_and_revoking_access_closes_the_panel(): void
    {
        $user = $this->userWith('manage-store-catalog', 'manage-store-settings');
        $this->actingAs($user)->get('/lunar')->assertOk();
        $this->assertTrue(Staff::where('user_id', $user->id)->value('admin'));

        $user->permissionProfile->permissions()->detach(Permission::whereIn('key', ['manage-store-catalog', 'manage-store-settings'])->pluck('id'));
        $this->actingAs($user->fresh())->get('/lunar')->assertForbidden();
        $this->assertFalse(Auth::guard('staff')->check());
    }

    public function test_navigation_offers_the_store_only_with_store_permissions(): void
    {
        $links = fn (User $user): array => collect(app(WorkspaceNavigation::class)->for($user))
            ->flatMap(fn (array $module) => collect($module['children'] ?? [])->flatMap(fn (array $child) => collect($child['links'] ?? [])->pluck('href')))
            ->all();

        $orders = $links($this->userWith('manage-store-orders'));
        $this->assertContains('/store/web-orders', $orders);
        $this->assertNotContains('/store/admin/orders', $orders);
        $this->assertContains('/store/customers', $orders);
        $this->assertContains('/store/discounts', $orders);
        $this->assertNotContains('/store/admin/settings', $orders);
        $this->assertNotContains('/store/products', $orders);
        $catalog = $links($this->userWith('manage-store-catalog'));
        $this->assertContains('/store/products', $catalog);
        $this->assertContains('/store/collections', $catalog);
        $this->assertSame([], array_values(array_filter([...$orders, ...$catalog], fn (string $href) => str_starts_with($href, '/store/admin/'))));

        $this->assertContains('/store/admin/settings', $links($this->userWith('manage-store-catalog', 'manage-store-settings')));
        $this->assertSame([], array_values(array_filter($links($this->userWith()), fn (string $href) => str_starts_with($href, '/store/'))));
    }

    public function test_store_screens_open_inside_the_arevantes_frame(): void
    {
        $user = $this->userWith('manage-store-settings');

        $this->actingAs($user)->get('/store/admin/orders?tableSearch=PED')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('store-admin/show')->where('src', '/lunar/orders?tableSearch=PED')->where('base', '/lunar'));
        $this->get('/store/admin/../../dashboard')->assertNotFound();
        $this->actingAs($this->userWith('manage-store-orders'))->get('/store/admin/settings')->assertForbidden();

        $settings = $this->userWith('manage-store-catalog', 'manage-store-settings');
        $this->actingAs($settings)->get('/store/admin/settings')->assertOk()
            ->assertInertia(fn ($page) => $page->component('store-admin/settings')->where('groups.0.items.0.href', '/store/admin/customer-groups'));

        $this->actingAs($this->userWith())->get('/store/admin/orders')->assertForbidden();
    }

    public function test_only_the_store_panel_may_be_framed_and_only_by_arevantes(): void
    {
        $this->actingAs($this->userWith('manage-store-settings'))->get('/lunar')->assertOk()->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $this->get('/dashboard')->assertHeader('X-Frame-Options', 'DENY');
        $this->get('/store/admin/products')->assertHeader('X-Frame-Options', 'DENY');
    }

    public function test_lunar_labels_use_normal_spanish_capitalisation(): void
    {
        app()->setLocale('es');
        $this->assertSame('Grupos de clientes', __('lunarpanel::customergroup.plural_label'));
        $this->assertSame('Tipos de producto', __('lunarpanel::producttype.plural_label'));
        $this->assertSame('Nombre', __('lunarpanel::customergroup.table.name.label'));
        $this->assertSame('Grupos de clientes', CustomerGroupResource::getTitleCasePluralModelLabel());
        // Claves que el castellano de Lunar no trae y aparecían sin traducir.
        $this->assertSame('Publicados', __('lunarpanel::product.tabs.published'));
        $this->assertSame('Cupón', __('lunarpanel::discount.table.coupon.label'));
        $this->assertSame('Crear cliente', CreateAction::make()->model(Customer::class)->modelLabel('Cliente')->getLabel());
    }

    public function test_order_statuses_use_the_arevantes_status_colours(): void
    {
        $this->assertSame(['Pendiente de pago', '#e58600'], [config('lunar.orders.statuses.awaiting-payment.label'), config('lunar.orders.statuses.awaiting-payment.color')]);
        $this->assertSame('#008354', config('lunar.orders.statuses.payment-received.color'));
        $this->assertStringContainsString('.fi-tabs-item.fi-active', view('store.panel-theme')->render());
    }
}
