<?php

namespace Tests\Feature\Store;

use App\Models\Permission;
use App\Models\PermissionProfile;
use App\Models\Product;
use App\Models\ProductBrand;
use App\Models\ProductPack;
use App\Models\Store\StorePackLink;
use App\Models\Store\StoreProductLink;
use App\Models\TaxRate;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Store\StoreCatalogPublisher;
use App\Services\Store\StoreMargins;
use App\Support\WorkspaceNavigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Lunar\Models\CustomerGroup;
use Lunar\Models\Price;
use Tests\TestCase;

class StoreMarginsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['store.enabled' => true]);
        Warehouse::create(['code' => 'BAE', 'name' => 'Baena', 'is_default' => true, 'is_usable' => true, 'is_active' => true]);
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($this->admin);
    }

    private function published(string $sku = 'P-1', float $cost = 100, ?string $brand = null): StoreProductLink
    {
        $product = Product::create([
            'type' => 'product', 'sku' => $sku, 'name' => 'Artículo '.$sku, 'unit_id' => Unit::firstOrFail()->id,
            'tax_rate_id' => TaxRate::where('is_default', true)->firstOrFail()->id, 'sale_price' => 300, 'cost_price' => $cost,
            'track_stock' => true, 'is_active' => true, 'business_lines' => ['supplies_store'],
        ]);
        if ($brand) {
            $product->forceFill(['brand_id' => ProductBrand::named($brand)->id])->save();
        }

        return app(StoreCatalogPublisher::class)->publish($product->fresh(), $this->admin)->fresh();
    }

    /** @return array{0: ?int, 1: ?int} Céntimos de particular y de empresa guardados para una variante */
    private function prices(int $variantId): array
    {
        $business = CustomerGroup::where('handle', 'business')->value('id');
        $prices = Price::where('priceable_id', $variantId)->get();

        return [$prices->firstWhere('customer_group_id', null)?->getRawOriginal('price'), $prices->firstWhere('customer_group_id', $business)?->getRawOriginal('price')];
    }

    private function general(mixed $retail, mixed $business): void
    {
        $this->put('/store/pricing/general', ['margin_retail' => $retail, 'margin_business' => $business])->assertSessionHasNoErrors();
    }

    private function apply(StoreProductLink ...$links): void
    {
        $this->post('/store/pricing/apply', ['products' => array_column($links, 'product_id')])->assertSessionHasNoErrors();
    }

    public function test_margins_round_half_cents_up_and_need_a_cost(): void
    {
        $this->assertSame(12500, StoreMargins::cents('100.00', '25'));
        $this->assertSame(1606, StoreMargins::cents('12.35', '30'));
        $this->assertSame(101, StoreMargins::cents('1.00', '0.50'));
        $this->assertSame(450000, StoreMargins::cents('100', '25', 36));
        $this->assertSame(10000, StoreMargins::cents('100', 0));
        $this->assertNull(StoreMargins::cents('0', '25'));
        $this->assertNull(StoreMargins::cents(null, '25'));
        $this->assertNull(StoreMargins::cents('100', null));
    }

    public function test_existing_prices_stay_until_the_product_follows_a_margin(): void
    {
        $link = $this->published();
        $this->assertSame([30000, null], $this->prices($link->lunar_variant_id));

        $this->general('30', '15');
        $this->assertSame([30000, null], $this->prices($link->lunar_variant_id));

        $this->apply($link);
        $this->assertSame([13000, 11500], $this->prices($link->lunar_variant_id));

        // Sigue al coste y al margen general.
        $link->product->update(['cost_price' => 200]);
        $this->assertSame([26000, 23000], $this->prices($link->lunar_variant_id));
        $this->general('50', '');
        $this->assertSame([30000, null], $this->prices($link->lunar_variant_id));

        // Sin coste no se publica un precio de 0 €: queda el anterior.
        $link->product->fresh()->update(['cost_price' => 0]);
        $this->assertSame([30000, null], $this->prices($link->lunar_variant_id));

        // Un artículo nuevo nace ya con su margen.
        $this->assertSame([15000, null], $this->prices($this->published('P-2')->lunar_variant_id));
    }

    public function test_the_most_specific_margin_wins(): void
    {
        $this->general('30', '15');
        $link = $this->published('P-1', 100, 'Deye');
        $brand = ProductBrand::named('Deye');
        $this->put('/store/pricing/brands/'.$brand->id, ['margin_retail' => '40', 'margin_business' => ''])->assertSessionHasNoErrors();
        $this->assertSame([14000, 11500], $this->prices($link->lunar_variant_id));

        $url = '/catalog/products/'.$link->product_id.'/store-prices';
        $this->put($url, ['retail_mode' => 'margin', 'margin_retail' => '60', 'business_mode' => 'manual', 'business' => '110'])->assertSessionHasNoErrors();
        $this->assertSame([16000, 11000], $this->prices($link->lunar_variant_id));
        $link->product->fresh()->update(['cost_price' => 50]);
        $this->assertSame([8000, 11000], $this->prices($link->lunar_variant_id));

        $this->get('/store/pricing')->assertOk()->assertInertia(fn (Assert $page) => $page->component('store-pricing/index')
            ->where('general.margin_retail', 30)->where('brands.0.margin_retail', 40)->where('brands.0.products', 1)
            ->where('products.0.cost', 50)->where('products.0.retail.source', 'product')->where('products.0.retail.price', 80)
            ->where('products.0.business.mode', 'manual')->where('products.0.business.price', 110));
        $this->get('/catalog/'.$link->product_id)->assertInertia(fn (Assert $page) => $page
            ->where('store.pricing.cost', 50)->where('store.pricing.retail.margin', 60)->where('store.pricing.retail.inherited.source', 'brand'));

        // Al cambiar de marca manda el margen de la nueva; al unir marcas, el de la que se queda.
        $this->put($url, ['retail_mode' => 'margin', 'margin_retail' => '', 'business_mode' => 'margin', 'margin_business' => ''])->assertSessionHasNoErrors();
        $this->assertSame([7000, 5750], $this->prices($link->lunar_variant_id));
        $other = ProductBrand::named('Otra');
        $this->post('/catalog/brands/'.$brand->id.'/merge', ['into' => $other->id])->assertSessionHasNoErrors();
        $this->assertSame([6500, 5750], $this->prices($link->lunar_variant_id));
    }

    public function test_products_without_cost_or_margin_are_skipped_or_rejected(): void
    {
        $priced = $this->published('P-1');
        $free = $this->published('P-2', 0);
        $url = '/catalog/products/'.$priced->product_id.'/store-prices';
        $this->put($url, ['retail_mode' => 'margin'])->assertSessionHasErrors('margin_retail');
        $this->assertSame('manual', $priced->fresh()->retail_mode);
        $this->put('/catalog/products/'.$free->product_id.'/store-prices', ['retail_mode' => 'margin', 'margin_retail' => '20'])->assertSessionHasErrors('retail_mode');
        $this->put($url, ['retail_mode' => 'manual', 'base' => ''])->assertSessionHasErrors('base');
        $this->put('/store/pricing/general', ['margin_retail' => '-5'])->assertSessionHasErrors('margin_retail');

        $this->general('10', '');
        $this->put($url, ['base' => '120', 'business' => '105'])->assertSessionHasNoErrors();
        $this->apply($priced, $free);
        // Sin margen de empresa se respeta su precio puesto a mano.
        $this->assertSame([11000, 10500], $this->prices($priced->lunar_variant_id));
        $this->assertSame('manual', $free->fresh()->retail_mode);
        $this->assertSame([30000, null], $this->prices($free->lunar_variant_id));
    }

    public function test_a_product_priced_at_zero_can_switch_to_a_margin_from_its_form(): void
    {
        $link = $this->published();
        Price::where('priceable_id', $link->lunar_variant_id)->update(['price' => 0]);
        $url = '/catalog/products/'.$link->product_id.'/store-prices';

        // El formulario envía también el precio anterior, que con margen no se usa.
        $this->put($url, ['base' => '0.00', 'business' => '0.00', 'retail_mode' => 'margin', 'margin_retail' => '25', 'business_mode' => 'margin', 'margin_business' => '10'])->assertSessionHasNoErrors();
        $this->assertSame([12500, 11000], $this->prices($link->lunar_variant_id));

        // A mano sigue sin admitirse 0 €.
        $this->put($url, ['base' => '0.00', 'retail_mode' => 'manual'])->assertSessionHasErrors('base');
    }

    public function test_packs_have_their_own_retail_and_business_price(): void
    {
        $this->general('30', '20');
        $link = $this->published();
        $url = '/catalog/products/'.$link->product_id.'/store-formats';
        $save = function (array $pack) use ($url, $link): array {
            $id = ProductPack::where('product_id', $link->product_id)->value('id');
            $this->put($url, ['sold_individually' => true, 'packs' => [['id' => $id, 'type' => 'pallet', 'units' => 10, 'is_active' => true, 'margin_retail' => '', 'margin_business' => '', ...$pack]]])->assertSessionHasNoErrors();

            return $this->prices(StorePackLink::firstOrFail()->lunar_variant_id);
        };

        $this->assertSame([130000, 120000], $save([]));
        $this->assertSame([110000, 105000], $save(['margin_retail' => '10', 'margin_business' => '5']));
        $this->assertSame([110000, 99000], $save(['margin_retail' => '10', 'business_price' => '990']));
        // Rebajado solo para particulares: la empresa no paga más que ellos.
        $this->assertSame([110000, null], $save(['margin_retail' => '10']));
        // Como hasta ahora, un precio a mano vale para todos si la empresa no tiene el suyo.
        $this->assertSame([125000, null], $save(['web_price' => '1250']));

        $save(['margin_retail' => '10', 'margin_business' => '5']);
        $link->product->fresh()->update(['cost_price' => 200]);
        $this->assertSame([220000, 210000], $this->prices(StorePackLink::firstOrFail()->lunar_variant_id));
    }

    public function test_a_composite_product_follows_the_cost_of_its_components(): void
    {
        $this->general('50', '');
        $kit = $this->published('KIT');
        $part = Product::create([
            'type' => 'product', 'sku' => 'PIEZA', 'name' => 'Pieza', 'unit_id' => Unit::firstOrFail()->id,
            'tax_rate_id' => TaxRate::where('is_default', true)->firstOrFail()->id, 'sale_price' => 50, 'cost_price' => 40,
            'track_stock' => true, 'is_active' => true,
        ]);
        $kit->product->components()->create(['component_product_id' => $part->id, 'quantity' => 2, 'fulfillment_kind' => 'stock', 'visibility' => 'detailed', 'position' => 1]);

        $this->patch('/catalog/products/'.$part->id, [
            'type' => 'product', 'sku' => 'PIEZA', 'name' => 'Pieza', 'unit_id' => $part->unit_id, 'tax_rate_id' => $part->tax_rate_id,
            'sale_price' => '90', 'cost_price' => '60', 'track_stock' => true, 'is_active' => true,
        ])->assertSessionHasNoErrors();
        $this->assertSame([18000, null], $this->prices($kit->lunar_variant_id));
    }

    public function test_margins_and_costs_need_the_finance_permission(): void
    {
        $this->general('30', '15');
        $link = $this->published();
        $formats = '/catalog/products/'.$link->product_id.'/store-formats';
        $this->put($formats, ['sold_individually' => true, 'packs' => [['type' => 'box', 'units' => 10, 'margin_retail' => '10']]])->assertSessionHasNoErrors();
        $pack = ProductPack::firstOrFail();

        $profile = PermissionProfile::create(['name' => 'Tienda', 'slug' => 'tienda-test']);
        $profile->permissions()->attach(Permission::whereIn('key', ['manage-catalog', 'manage-store-catalog'])->pluck('id'));
        $user = User::factory()->create(['role' => 'commercial', 'permission_profile_id' => $profile->id]);
        $this->actingAs($user);
        $this->assertFalse($user->can('view-finance'));

        $this->get('/store/pricing')->assertForbidden();
        $this->put('/store/pricing/general', ['margin_retail' => '1'])->assertForbidden();
        $this->post('/store/pricing/apply', ['products' => [$link->product_id]])->assertForbidden();
        $this->assertNotContains('/store/pricing', array_column(app(WorkspaceNavigation::class)->availableLinks($user), 'href'));
        $this->get('/catalog/'.$link->product_id)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('store.pricing.cost', null)->where('store.pricing.retail.inherited', null)->where('store.formats.packs.0.margin_retail', null));

        // Guardar sin ver los márgenes no los cambia ni los borra.
        $this->put($formats, ['sold_individually' => true, 'packs' => [['id' => $pack->id, 'type' => 'box', 'units' => 10, 'margin_retail' => '99']]])->assertSessionHasNoErrors();
        $this->put('/catalog/products/'.$link->product_id.'/store-prices', ['retail_mode' => 'margin', 'business_mode' => 'margin', 'margin_retail' => '99'])->assertSessionHasNoErrors();
        $this->assertSame('10.00', number_format((float) $pack->fresh()->margin_retail, 2));
        $this->assertSame([13000, 11500], $this->prices($link->lunar_variant_id));

        $this->assertContains('/store/pricing', array_column(app(WorkspaceNavigation::class)->availableLinks($this->admin), 'href'));
    }
}
