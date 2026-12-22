<?php

namespace Tests\Feature\Store;

use App\Models\Permission;
use App\Models\PermissionProfile;
use App\Models\Store\StoreSetting;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Store\Storefront;
use App\Services\Store\StoreOpeningCheck;
use App\Services\Store\StoreShipping;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StoreOpeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'store.enabled' => true,
            'store.shipping' => ['peninsula' => null, 'baleares' => null, 'pickup' => null],
            'store.redsys' => ['environment' => 'test', 'merchant_code' => null, 'terminal' => '1', 'secret' => null, 'merchant_name' => 'Suministros Arevantes', 'bizum' => false],
        ]);
        Warehouse::create(['code' => 'BAE', 'name' => 'Baena', 'address' => 'Calle Mayor 1', 'postal_code' => '14850', 'city' => 'Baena', 'is_default' => true, 'is_usable' => true, 'is_active' => true]);
    }

    private function userWith(string ...$keys): User
    {
        $profile = PermissionProfile::create(['name' => 'Store '.implode(',', $keys), 'slug' => 'store-'.md5(implode(',', $keys))]);
        $profile->permissions()->attach(Permission::whereIn('key', $keys)->pluck('id'));

        return User::factory()->create(['role' => 'commercial', 'permission_profile_id' => $profile->id]);
    }

    private function checkItem(string $key): array
    {
        return collect(app(StoreOpeningCheck::class)->items())->firstWhere('key', $key);
    }

    public function test_only_store_settings_managers_open_the_opening_screens(): void
    {
        $this->actingAs($this->userWith('manage-store-catalog', 'manage-store-orders'));
        $this->get('/store/opening')->assertForbidden();
        $this->get('/store/opening/shipping')->assertForbidden();
        $this->put('/store/opening/legal', ['terms' => 'X'])->assertForbidden();

        $this->actingAs($this->userWith('manage-store-settings'));
        $this->get('/store/opening')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('store-admin/opening')
            ->where('ready', false)
            ->has('items', 17));
        $this->get('/store/admin/settings')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('groups.0.title', 'Apertura')
            ->where('groups.0.items.0.href', '/store/opening'));
    }

    public function test_checklist_reflects_the_real_configuration_without_inventing_anything(): void
    {
        $this->assertSame('missing', $this->checkItem('terms')['status']);
        $this->assertSame('missing', $this->checkItem('shipping')['status']);
        $this->assertSame('missing', $this->checkItem('catalog')['status']);
        $this->assertSame('missing', $this->checkItem('payment')['status']);
        $this->assertSame('ok', $this->checkItem('warehouse')['status']);
        $this->assertSame('warning', $this->checkItem('invoice_limit')['status']);
        $this->assertFalse($this->checkItem('invoice_limit')['blocking']);

        // Claves de prueba: sigue bloqueando, no cobra de verdad.
        config(['store.redsys.merchant_code' => '999008881', 'store.redsys.secret' => 'clave']);
        $this->assertSame('warning', $this->checkItem('payment')['status']);
        $this->assertTrue($this->checkItem('payment')['blocking']);
        config(['store.redsys.environment' => 'live']);
        $this->assertSame('ok', $this->checkItem('payment')['status']);

        $this->artisan('store:opening-check')->assertExitCode(1);
    }

    public function test_shipping_rates_are_edited_in_arevantes_and_fall_back_to_the_server(): void
    {
        config(['store.shipping.baleares' => '12.10']);
        $user = $this->userWith('manage-store-settings');
        $this->actingAs($user)->get('/store/opening/shipping')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('rates.1.key', 'baleares')->where('rates.1.server', 12.1)->where('pickups', ['Baena']));

        $this->put('/store/opening/shipping', ['peninsula' => '-1'])->assertSessionHasErrors('peninsula');
        $this->put('/store/opening/shipping', ['peninsula' => '6.05', 'baleares' => '', 'pickup' => '0'])->assertSessionHasNoErrors();

        $settings = StoreSetting::current();
        $this->assertSame('6.05', $settings->shipping_peninsula);
        $this->assertNull($settings->shipping_baleares);
        $this->assertSame($user->id, $settings->updated_by);
        $shipping = app(StoreShipping::class);
        $this->assertSame(6.05, $shipping->configuredPrice('peninsula'));
        $this->assertSame(12.1, $shipping->configuredPrice('baleares'));
        $this->assertSame(0.0, $shipping->configuredPrice('pickup'));
        $this->assertSame('ok', $this->checkItem('shipping')['status']);
    }

    public function test_settings_always_live_in_the_first_row(): void
    {
        // La secuencia ya ha avanzado: la fila nueva debe seguir siendo la 1, que es la que se lee.
        StoreSetting::query()->create()->delete();
        StoreSetting::query()->create()->delete();
        StoreSetting::current()->update(['terms_of_sale' => 'Condiciones']);

        $this->assertSame('Condiciones', StoreSetting::read()->terms_of_sale);
        $this->assertSame(1, StoreSetting::count());
    }

    public function test_legal_texts_are_published_versioned_and_shown_in_the_shop(): void
    {
        $this->get('/tienda/condiciones')->assertNotFound();
        $this->get('/tienda/desistimiento')->assertNotFound();
        $this->get('/tienda')->assertInertia(fn (Assert $page) => $page->where('store.legal', ['terms' => false, 'withdrawal' => false]));

        $this->actingAs($this->userWith('manage-store-settings'));
        $this->put('/store/opening/legal', ['terms' => "  Primera cláusula.\n\nSegunda.  ", 'withdrawal' => 'Catorce días naturales.'])->assertSessionHasNoErrors();
        $settings = StoreSetting::current();
        $this->assertSame("Primera cláusula.\n\nSegunda.", $settings->terms_of_sale);
        $version = $settings->terms_updated_at;
        $this->assertNotNull($version);

        // Guardar el mismo texto no crea una versión nueva; cambiarlo sí.
        $this->travel(2)->days();
        $this->put('/store/opening/legal', ['terms' => 'Primera cláusula.

Segunda.', 'withdrawal' => 'Catorce días naturales.']);
        $this->assertTrue($version->equalTo(StoreSetting::current()->terms_updated_at));
        $this->put('/store/opening/legal', ['terms' => 'Texto nuevo.', 'withdrawal' => 'Catorce días naturales.']);
        $this->assertTrue(StoreSetting::current()->terms_updated_at->greaterThan($version));

        $this->get('/tienda/condiciones')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('store/legal')->where('title', 'Condiciones de venta')->where('text', 'Texto nuevo.')->where('store.legal.terms', true));
        $this->get('/tienda/desistimiento')->assertOk()->assertInertia(fn (Assert $page) => $page->where('title', 'Desistimiento y devoluciones'));
        $this->assertSame('ok', $this->checkItem('terms')['status']);

        $this->put('/store/opening/legal', ['terms' => '', 'withdrawal' => 'Catorce días naturales.']);
        $this->assertNull(StoreSetting::current()->terms_updated_at);
        $this->get('/tienda/condiciones')->assertNotFound();
    }

    public function test_invoice_limit_confirmation_is_recorded_and_can_be_undone(): void
    {
        $user = $this->userWith('manage-store-settings');
        $this->actingAs($user)->post('/store/opening/invoice-limit', ['confirmed' => true])->assertRedirect();
        $this->assertSame($user->id, StoreSetting::current()->simplified_limit_confirmed_by);
        $this->assertSame('ok', $this->checkItem('invoice_limit')['status']);
        $this->post('/store/opening/invoice-limit', ['confirmed' => false]);
        $this->assertNull(StoreSetting::current()->simplified_limit_confirmed_at);
    }

    public function test_with_its_own_subdomain_the_footer_links_back_to_the_main_site(): void
    {
        $this->assertSame('', app(Storefront::class)->shared()['site_url']);
        config(['store.domain' => 'tienda.example.test', 'app.url' => 'https://arevantes.example.test/']);
        $this->assertSame('https://arevantes.example.test', app(Storefront::class)->shared()['site_url']);
    }
}
