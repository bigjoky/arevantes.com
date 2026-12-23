<?php

namespace Tests\Feature\Store;

use App\Models\Product;
use App\Models\Store\StoreBuyer;
use App\Models\Store\StoreProductLink;
use App\Models\TaxRate;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Notifications\Store\BusinessAccessGranted;
use App\Services\Inventory\StockLedger;
use App\Services\Store\StoreCatalogPublisher;
use App\Services\Store\StoreFormats;
use App\Services\Store\StoreShipping;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Lunar\Models\Cart;
use Lunar\Models\Currency;
use Lunar\Models\Customer;
use Lunar\Models\CustomerGroup;
use Lunar\Models\Order;
use Lunar\Models\Price;
use Tests\TestCase;

class StorefrontTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $warehouse;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        // Sin terminal Redsys, sea cual sea el .env local: el pago se prueba en StorePaymentTest.
        config(['store.enabled' => true, 'store.redsys.merchant_code' => null, 'store.redsys.secret' => null, 'store.shipping.peninsula' => null, 'store.shipping.baleares' => null, 'store.shipping.pickup' => null]);
        $this->warehouse = Warehouse::create(['code' => 'BAE', 'name' => 'Baena', 'address' => 'Calle Mayor 1', 'postal_code' => '14850', 'city' => 'Baena', 'is_default' => true, 'is_usable' => true, 'is_active' => true]);
        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    private function published(string $sku = 'MT-16', string $name = 'Magnetotérmico 16 A', float $price = 12.5, float $stock = 7): StoreProductLink
    {
        $product = Product::create([
            'type' => 'product', 'sku' => $sku, 'name' => $name, 'description' => 'Curva C',
            'unit_id' => Unit::firstOrFail()->id, 'tax_rate_id' => TaxRate::where('is_default', true)->firstOrFail()->id,
            'sale_price' => $price, 'cost_price' => 6, 'track_stock' => true, 'is_active' => true,
            'business_lines' => ['supplies_store'],
        ]);
        if ($stock > 0) {
            app(StockLedger::class)->post(['type' => 'receipt', 'warehouse_id' => $this->warehouse->id, 'lines' => [['product_id' => $product->id, 'quantity' => $stock, 'unit_cost' => 6]]], $this->admin->id);
        }

        return app(StoreCatalogPublisher::class)->publish($product, $this->admin)->fresh();
    }

    public function test_storefront_is_hidden_while_the_store_is_disabled(): void
    {
        config(['store.enabled' => false]);

        $this->get('/tienda')->assertNotFound();
        $this->get('/tienda/carrito')->assertNotFound();
    }

    public function test_home_lists_only_published_products_with_prices_for_each_customer_type(): void
    {
        $visible = $this->published();
        $withdrawn = $this->published('MT-20', 'Magnetotérmico 20 A');
        app(StoreCatalogPublisher::class)->withdraw($withdrawn->product, $this->admin);

        $this->get('/tienda')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('store/home')
            ->where('store.customer_type', 'retail')
            ->where('store.base', '/tienda')
            ->has('products.data', 1)
            ->where('products.data.0.id', $visible->lunar_product_id)
            ->where('products.data.0.price', 15.13)
            ->where('products.data.0.stock', 7));

        // No hay selector: el tipo lo decide la cuenta.
        $this->post('/tienda/tipo-cliente', ['customer_type' => 'business'])->assertNotFound();
        Auth::guard('store')->login($this->buyer(approved: false));
        $this->get('/tienda')->assertInertia(fn (Assert $page) => $page
            ->where('store.customer_type', 'retail')
            ->where('store.buyer.business_pending', true)
            ->where('products.data.0.price', 15.13));

        Auth::guard('store')->login($this->buyer(approved: true, email: 'empresa@example.test'));
        $this->get('/tienda')->assertInertia(fn (Assert $page) => $page
            ->where('store.customer_type', 'business')
            ->where('products.data.0.price', 12.5));
    }

    public function test_business_accounts_get_their_group_prices_in_catalog_and_cart(): void
    {
        $link = $this->published();
        Price::create([
            'price' => 1000, 'currency_id' => Currency::getDefault()->id, 'customer_group_id' => CustomerGroup::where('handle', 'business')->value('id'),
            'priceable_type' => $link->variant->getMorphClass(), 'priceable_id' => $link->lunar_variant_id, 'min_quantity' => 1,
        ]);

        $this->get('/tienda')->assertInertia(fn (Assert $page) => $page->where('products.data.0.price', 15.13));

        Auth::guard('store')->login($this->buyer(approved: true));
        $this->get('/tienda/productos/'.$link->lunar_product_id)->assertInertia(fn (Assert $page) => $page
            ->where('product.price', 10)->where('product.price_incl', 12.1));
        $this->post('/tienda/carrito/lineas', ['variant_id' => $link->lunar_variant_id, 'quantity' => 2])->assertSessionHasNoErrors();
        $this->get('/tienda/carrito')->assertInertia(fn (Assert $page) => $page
            ->where('cart.lines.0.unit_price', 10)
            ->where('cart.sub_total', 20)
            ->where('cart.total', 24.2));
    }

    /** Cada consulta cuesta un viaje a la base de datos: no pueden crecer con los artículos publicados. */
    public function test_home_uses_the_same_number_of_queries_with_more_products(): void
    {
        $formats = [['type' => 'box', 'units' => 2, 'web_price' => 20], ['type' => 'pallet', 'units' => 5, 'web_price' => 45, 'is_active' => false]];
        $publish = function (int $number) use ($formats): void {
            $link = $this->published('ART-'.$number, 'Artículo '.$number, 10 + $number);
            app(StoreFormats::class)->save($link->product, true, $formats);
            $link->lunarProduct->media()->create([
                'uuid' => (string) Str::uuid(), 'collection_name' => 'images', 'name' => 'foto', 'file_name' => 'foto.jpg', 'mime_type' => 'image/jpeg',
                'disk' => 'public', 'conversions_disk' => 'public', 'size' => 1, 'manipulations' => [], 'custom_properties' => ['primary' => true],
                'generated_conversions' => ['small' => true], 'responsive_images' => [], 'order_column' => 1,
            ]);
        };
        $queries = function (int $products): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get('/tienda')->assertOk()->assertInertia(fn (Assert $page) => $page
                ->has('products.data', $products)
                // La unidad y el pack activo; el inactivo no se ofrece.
                ->has('products.data.0.formats', 2)
                ->where('products.data.0.formats.0.price', 13.31)
                ->where('products.data.0.formats.1.price', 24.2)
                ->where('products.data.0.formats.1.stock', 3)
                ->where('products.data.0.image', fn (?string $image) => str_contains((string) $image, 'foto')));
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $publish(1);
        $publish(2);
        $queries(2);
        $few = $queries(2);
        foreach (range(3, 6) as $number) {
            $publish($number);
        }

        $this->assertSame($few, $queries(6));
    }

    private function buyer(bool $approved, string $email = 'ana@example.test'): StoreBuyer
    {
        $customer = Customer::create(['first_name' => 'Ana', 'last_name' => '', 'company_name' => 'Instalaciones Ruiz SL', 'tax_identifier' => 'B12345678']);
        $customer->customerGroups()->sync([CustomerGroup::where('handle', $approved ? 'business' : 'retail')->value('id')]);
        $buyer = StoreBuyer::create(['customer_type' => 'business', 'name' => 'Ana Ruiz', 'company_name' => 'Instalaciones Ruiz SL', 'tax_identifier' => 'B12345678', 'email' => $email, 'password' => 'una-clave-larga-1']);
        $buyer->forceFill(['lunar_customer_id' => $customer->id])->save();

        return $buyer;
    }

    public function test_search_filters_and_unknown_products(): void
    {
        $this->published();
        $this->published('CAB-6', 'Cable 6 mm', 3, 0);

        $this->get('/tienda?q=cable')->assertInertia(fn (Assert $page) => $page->has('products.data', 1)->where('products.data.0.sku', 'CAB-6'));
        $this->get('/tienda?q=mt-16')->assertInertia(fn (Assert $page) => $page->has('products.data', 1));
        $this->get('/tienda?in_stock=1')->assertInertia(fn (Assert $page) => $page->has('products.data', 1)->where('products.data.0.sku', 'MT-16'));
        $this->get('/tienda?sort=price_asc')->assertInertia(fn (Assert $page) => $page->where('products.data.0.sku', 'CAB-6'));
        $this->get('/tienda/productos/999999')->assertNotFound();
    }

    public function test_product_page_shows_the_web_product(): void
    {
        $link = $this->published();

        $this->get('/tienda/productos/'.$link->lunar_product_id)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('store/product')
            ->where('product.name', 'Magnetotérmico 16 A')
            ->where('product.price_excl', 12.5)
            ->where('product.price_incl', 15.13)
            ->where('product.tax_rate', 21)
            ->where('product.description', 'Curva C'));
    }

    public function test_cart_never_exceeds_the_web_stock(): void
    {
        $link = $this->published();

        $this->post('/tienda/carrito/lineas', ['variant_id' => $link->lunar_variant_id, 'quantity' => 5])->assertSessionHasNoErrors();
        $this->post('/tienda/carrito/lineas', ['variant_id' => $link->lunar_variant_id, 'quantity' => 3])->assertSessionHasErrors('quantity');

        $cart = Cart::firstOrFail();
        $this->assertNull($cart->user_id);
        $line = $cart->lines()->firstOrFail();
        $this->assertSame(5, (int) $line->quantity);

        $this->patch('/tienda/carrito/lineas/'.$line->id, ['quantity' => 8])->assertSessionHasErrors('quantity');
        $this->patch('/tienda/carrito/lineas/'.$line->id, ['quantity' => 2])->assertSessionHasNoErrors();

        $this->get('/tienda/carrito')->assertInertia(fn (Assert $page) => $page
            ->component('store/cart')
            ->where('store.cart_count', 2)
            ->where('cart.lines.0.quantity', 2)
            ->where('cart.lines.0.unit_price', 15.13)
            ->where('cart.sub_total', 25)
            ->where('cart.tax_total', 5.25)
            ->where('cart.total', 30.25));

        $this->delete('/tienda/carrito/lineas/'.$line->id);
        $this->get('/tienda/carrito')->assertInertia(fn (Assert $page) => $page->has('cart.lines', 0));
    }

    public function test_withdrawn_products_cannot_be_added(): void
    {
        $link = $this->published();
        app(StoreCatalogPublisher::class)->withdraw($link->product, $this->admin);

        $this->post('/tienda/carrito/lineas', ['variant_id' => $link->lunar_variant_id, 'quantity' => 1])->assertSessionHasErrors('quantity');
    }

    public function test_postcodes_map_to_the_approved_delivery_zones(): void
    {
        $this->assertSame('peninsula', StoreShipping::zoneFor('14850'));
        $this->assertSame('baleares', StoreShipping::zoneFor('07001'));
        $this->assertNull(StoreShipping::zoneFor('35001'));
        $this->assertNull(StoreShipping::zoneFor('51001'));
        $this->assertNull(StoreShipping::zoneFor('1485'));
    }

    public function test_checkout_without_rates_does_not_offer_delivery(): void
    {
        $link = $this->published();
        $this->post('/tienda/carrito/lineas', ['variant_id' => $link->lunar_variant_id, 'quantity' => 1]);

        $this->get('/tienda/pedido')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('store/checkout')
            ->where('choices.0.available', false)
            ->where('payment.available', false));
        $this->post('/tienda/pedido', $this->details(['delivery' => 'pickup-BAE']))->assertSessionHasErrors('delivery');
    }

    public function test_checkout_saves_delivery_with_configured_rates_and_creates_no_order(): void
    {
        config(['store.shipping.peninsula' => '6.05', 'store.shipping.pickup' => '0']);
        $link = $this->published();
        $this->post('/tienda/carrito/lineas', ['variant_id' => $link->lunar_variant_id, 'quantity' => 1]);

        $this->post('/tienda/pedido', $this->details(['delivery' => 'ship-peninsula', 'postcode' => '07001']))->assertSessionHasErrors('postcode');
        $this->post('/tienda/pedido', $this->details(['delivery' => 'ship-peninsula', 'postcode' => '35001']))->assertSessionHasErrors('postcode');
        // Un particular no se convierte en empresa enviando customer_type.
        $this->post('/tienda/pedido', $this->details(['customer_type' => 'business', 'company_name' => 'X SL']))->assertRedirect('/tienda/pedido');
        $this->assertSame('retail', Cart::firstOrFail()->meta['checkout']['customer_type']);
        $this->assertNull(Cart::firstOrFail()->meta['checkout']['company_name']);

        $this->post('/tienda/pedido', $this->details(['delivery' => 'ship-peninsula']))->assertRedirect('/tienda/pedido');
        $this->get('/tienda/pedido')->assertInertia(fn (Assert $page) => $page
            ->where('ready', true)
            ->where('cart.shipping_option', 'ship-peninsula')
            ->where('cart.shipping_total', 6.05)
            ->where('cart.total', 21.18));

        $this->post('/tienda/pedido', $this->details(['delivery' => 'pickup-BAE']))->assertRedirect('/tienda/pedido');
        $this->get('/tienda/pedido')->assertInertia(fn (Assert $page) => $page
            ->where('cart.shipping_option', 'pickup-BAE')
            ->where('cart.shipping_total', 0)
            ->where('cart.total', 15.13));
        $this->assertSame('Baena', Cart::firstOrFail()->shippingAddress->line_one);
        $this->assertSame(0, Order::count());
    }

    public function test_buyers_are_emailed_once_when_their_business_account_is_granted(): void
    {
        Notification::fake();
        config(['automation.approved.store_customer_mail' => true]);
        $this->post('/tienda/registro', [
            'customer_type' => 'business', 'name' => 'Ana Ruiz', 'company_name' => 'Instalaciones Ruiz SL', 'tax_identifier' => 'B12345678',
            'email' => 'ana@example.test', 'phone' => '600000000', 'password' => 'una-clave-larga-1', 'password_confirmation' => 'una-clave-larga-1',
        ])->assertRedirect('/tienda/cuenta');
        $buyer = StoreBuyer::firstOrFail();

        $this->artisan('store:notify-business-access')->assertSuccessful();
        Notification::assertNothingSentTo($buyer);

        // El personal mete al cliente en «Empresas» desde el panel de Lunar.
        $buyer->customer->customerGroups()->sync([CustomerGroup::where('handle', 'business')->firstOrFail()->id]);
        $this->artisan('store:notify-business-access')->assertSuccessful();
        $this->artisan('store:notify-business-access')->assertSuccessful();

        Notification::assertSentToTimes($buyer, BusinessAccessGranted::class, 1);
        $this->assertNotNull($buyer->fresh()->business_notified_at);
    }

    public function test_staff_grant_and_remove_business_accounts_from_arevantes(): void
    {
        Notification::fake();
        $this->post('/tienda/registro', [
            'customer_type' => 'business', 'name' => 'Ana Ruiz', 'company_name' => 'Instalaciones Ruiz SL', 'tax_identifier' => 'B12345678',
            'email' => 'ana@example.test', 'phone' => '600000000', 'password' => 'una-clave-larga-1', 'password_confirmation' => 'una-clave-larga-1',
        ])->assertRedirect('/tienda/cuenta');
        $buyer = StoreBuyer::firstOrFail();
        auth('store')->logout();

        $this->actingAs($this->admin)->get('/store/customers')->assertOk()->assertInertia(fn ($page) => $page
            ->component('store-customers/index')->where('filter', 'pending')->where('counts.pending', 1)
            ->where('customers.0.company_name', 'Instalaciones Ruiz SL')->where('customers.0.business', false)->where('mailEnabled', false));

        // Con los correos a clientes desactivados se concede, pero no se avisa.
        $this->post('/store/customers/'.$buyer->id.'/business')->assertSessionHasNoErrors();
        $this->assertTrue($buyer->fresh()->isBusiness());
        Notification::assertNothingSentTo($buyer);

        $this->delete('/store/customers/'.$buyer->id.'/business')->assertSessionHasNoErrors();
        $this->assertFalse($buyer->fresh()->isBusiness());

        // Con los correos aprobados, el aviso sale al momento y una sola vez.
        config(['automation.approved.store_customer_mail' => true]);
        $this->post('/store/customers/'.$buyer->id.'/business')->assertSessionHasNoErrors();
        $this->post('/store/customers/'.$buyer->id.'/business')->assertSessionHasNoErrors();
        $this->artisan('store:notify-business-access')->assertSuccessful();
        Notification::assertSentToTimes($buyer, BusinessAccessGranted::class, 1);
        $this->get('/store/customers?filter=business')->assertInertia(fn ($page) => $page->where('customers.0.business', true)->whereNot('customers.0.notified_at', null));

        $this->actingAs(User::factory()->create(['role' => 'technician']))->post('/store/customers/'.$buyer->id.'/business')->assertForbidden();
    }

    public function test_buyers_register_log_in_and_stay_out_of_arevantes(): void
    {
        $this->post('/tienda/registro', [
            'customer_type' => 'business', 'name' => 'Ana Ruiz', 'company_name' => 'Instalaciones Ruiz SL', 'tax_identifier' => 'b12345678',
            'email' => 'ana@example.test', 'phone' => '600000000', 'password' => 'una-clave-larga-1', 'password_confirmation' => 'una-clave-larga-1',
        ])->assertRedirect('/tienda/cuenta');

        $buyer = StoreBuyer::firstOrFail();
        $this->assertSame('B12345678', $buyer->tax_identifier);
        $this->assertNotNull($buyer->lunar_customer_id);
        // Pedir cuenta de empresa no la concede: sigue en Particulares hasta que el personal la apruebe.
        $this->assertSame('retail', $buyer->customer->customerGroups->first()->handle);
        $this->assertTrue($buyer->businessPending());
        // El personal de la tienda recibe la solicitud.
        $this->assertStringContainsString('Instalaciones Ruiz SL', $this->admin->notifications()->sole()->data['message']);
        $this->assertAuthenticatedAs($buyer, 'store');
        $this->assertGuest('web');
        $this->get('/dashboard')->assertRedirect(route('login'));

        $this->get('/tienda/cuenta')->assertInertia(fn (Assert $page) => $page
            ->component('store/account')
            ->where('buyer.email', 'ana@example.test')
            ->where('buyer.business_pending', true)
            ->where('store.customer_type', 'retail')
            ->has('orders', 0));

        $this->post('/tienda/salir')->assertRedirect('/tienda');
        $this->assertGuest('store');
        $this->post('/tienda/entrar', ['email' => 'ana@example.test', 'password' => 'mal'])->assertSessionHasErrors('email');
        $this->post('/tienda/entrar', ['email' => 'ana@example.test', 'password' => 'una-clave-larga-1'])->assertRedirect('/tienda/cuenta');
        $this->assertAuthenticatedAs($buyer, 'store');
    }

    public function test_approved_business_accounts_must_invoice_to_the_company(): void
    {
        config(['store.shipping.peninsula' => '6.05']);
        $link = $this->published();
        Auth::guard('store')->login($this->buyer(approved: true));
        $this->post('/tienda/carrito/lineas', ['variant_id' => $link->lunar_variant_id, 'quantity' => 1]);

        $this->post('/tienda/pedido', $this->details())->assertSessionHasErrors(['company_name', 'tax_identifier']);
        $this->post('/tienda/pedido', $this->details(['company_name' => 'Instalaciones Ruiz SL', 'tax_identifier' => 'b12345678']))->assertRedirect('/tienda/pedido');
        $this->assertSame('business', Cart::firstOrFail()->meta['checkout']['customer_type']);
    }

    public function test_arevantes_users_are_not_store_buyers_and_logout_keeps_their_session(): void
    {
        $this->actingAs($this->admin);
        $this->get('/tienda/cuenta')->assertRedirect('/tienda/entrar');

        $buyer = StoreBuyer::create(['name' => 'Luis', 'email' => 'luis@example.test', 'password' => 'una-clave-larga-1']);
        Auth::guard('store')->login($buyer);
        $this->post('/tienda/salir');
        $this->assertGuest('store');
        $this->assertAuthenticatedAs($this->admin, 'web');
    }

    private function details(array $overrides = []): array
    {
        return [
            'customer_type' => 'retail', 'name' => 'Ana Ruiz', 'company_name' => '', 'tax_identifier' => '',
            'email' => 'ana@example.test', 'phone' => '600000000', 'delivery' => 'ship-peninsula',
            'line_one' => 'Calle Real 3', 'postcode' => '14850', 'city' => 'Baena', ...$overrides,
        ];
    }

    public function test_product_pages_carry_search_and_share_metadata_and_private_pages_are_not_indexed(): void
    {
        $link = $this->published();
        $html = $this->get('/tienda/productos/'.$link->lunar_product_id)->assertOk()->getContent();
        $this->assertStringContainsString('<title data-inertia="title">Magnetotérmico 16 A · Suministros Arevantes</title>', $html);
        $this->assertStringContainsString('content="index, follow"', $html);
        $this->assertStringContainsString('rel="canonical" href="'.url('/tienda/productos/'.$link->lunar_product_id).'"', $html);
        $this->assertStringContainsString('property="og:type" content="product"', $html);
        // Solo el título lo gestiona Inertia; lo demás marcado lo borraría el cliente al arrancar.
        $this->assertSame(1, preg_match_all('/<(title|meta|link|script)[^>]*data-inertia=/', $html));
        preg_match('/<script type="application\/ld\+json">(.*?)<\/script>/s', $html, $match);
        $data = json_decode($match[1], true);
        $this->assertSame(['Product', 'MT-16', 'EUR', '15.13', 'https://schema.org/InStock'], [$data['@type'], $data['sku'], $data['offers']['priceCurrency'], $data['offers']['price'], $data['offers']['availability']]);

        $this->assertStringContainsString('content="noindex, follow"', $this->get('/tienda/carrito')->getContent());
        $this->assertStringContainsString('content="noindex, follow"', $this->get('/tienda?q=magneto')->getContent());
        $this->assertStringContainsString('content="index, follow"', $this->get('/tienda')->getContent());
    }

    public function test_the_store_sitemap_lists_published_products_only(): void
    {
        $link = $this->published();
        $withdrawn = $this->published('MT-20', 'Magnetotérmico 20 A');
        $withdrawn->update(['withdrawn_at' => now()]);

        $xml = $this->get('/tienda/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8')->getContent();
        $this->assertStringContainsString('<loc>'.url('/tienda/productos/'.$link->lunar_product_id).'</loc>', $xml);
        $this->assertStringNotContainsString('/tienda/productos/'.$withdrawn->lunar_product_id.'<', $xml);
        $this->assertStringNotContainsString('/condiciones', $xml);

        // En el mismo dominio, la web principal también los anuncia.
        $this->assertStringContainsString('/tienda/productos/'.$link->lunar_product_id.'</loc>', $this->get('/sitemap.xml')->getContent());
    }
}
