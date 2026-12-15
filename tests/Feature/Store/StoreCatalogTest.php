<?php

namespace Tests\Feature\Store;

use App\Models\Permission;
use App\Models\PermissionProfile;
use App\Models\Product;
use App\Models\StockReservation;
use App\Models\Store\StoreProductLink;
use App\Models\Store\StoreTaxClassLink;
use App\Models\TaxRate;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\StockLedger;
use App\Services\Store\StoreSetup;
use App\Services\Store\StoreStockSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Lunar\Models\Currency;
use Lunar\Models\Language;
use Lunar\Models\Price;
use Lunar\Models\ProductVariant;
use Lunar\Models\TaxClass;
use Lunar\Models\TaxRateAmount;
use Tests\TestCase;

class StoreCatalogTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->warehouse = Warehouse::create(['code' => 'MAIN', 'name' => 'Almacén central', 'is_default' => true, 'is_usable' => true, 'is_active' => true]);
    }

    private function storeManager(string ...$extra): User
    {
        $profile = PermissionProfile::create(['name' => 'Tienda', 'slug' => 'tienda-'.md5(implode(',', $extra))]);
        $profile->permissions()->attach(Permission::whereIn('key', ['manage-catalog', 'view-finance', 'manage-store-catalog', ...$extra])->pluck('id'));

        return User::factory()->create(['role' => 'commercial', 'permission_profile_id' => $profile->id]);
    }

    private function product(array $attributes = []): Product
    {
        return Product::create([
            'type' => 'product', 'sku' => 'MT-16', 'name' => 'Magnetotérmico 16 A', 'description' => 'Curva C',
            'unit_id' => Unit::firstOrFail()->id, 'tax_rate_id' => TaxRate::where('is_default', true)->firstOrFail()->id,
            'sale_price' => 12.5, 'cost_price' => 6, 'track_stock' => true, 'is_active' => true,
            'business_lines' => ['electrical', 'supplies_store'], ...$attributes,
        ]);
    }

    private function receive(Product $product, float $quantity, User $user): void
    {
        app(StockLedger::class)->post(['type' => 'receipt', 'warehouse_id' => $this->warehouse->id, 'lines' => [['product_id' => $product->id, 'quantity' => $quantity, 'unit_cost' => 6]]], $user->id);
    }

    public function test_setup_is_idempotent_and_derives_vat_from_arevantes(): void
    {
        app(StoreSetup::class)->ensure();
        app(StoreSetup::class)->ensure();

        $this->assertSame('es', Language::where('default', true)->value('code'));
        $this->assertSame('EUR', Currency::where('default', true)->value('code'));
        $active = TaxRate::whereIn('kind', ['vat', 'exempt'])->where('is_active', true)->get();
        $this->assertSame($active->count(), StoreTaxClassLink::count());
        $this->assertSame($active->count(), TaxClass::count());
        foreach ($active as $rate) {
            $class = StoreTaxClassLink::where('tax_rate_id', $rate->id)->firstOrFail()->taxClass;
            $this->assertEqualsWithDelta((float) $rate->rate, (float) TaxRateAmount::where('tax_class_id', $class->id)->value('percentage'), 0.001);
        }
        $this->assertSame(1, TaxClass::where('default', true)->count());
    }

    public function test_publishing_creates_the_web_product_from_the_arevantes_product(): void
    {
        $user = $this->storeManager();
        $product = $this->product();
        $this->receive($product, 7.5, $user);

        $this->actingAs($user)->post(route('catalog.products.store-publication.store', $product))->assertRedirect()->assertSessionHasNoErrors();

        $link = StoreProductLink::where('product_id', $product->id)->firstOrFail();
        $variant = ProductVariant::findOrFail($link->lunar_variant_id);
        $this->assertTrue($link->isPublished());
        $this->assertSame('published', $link->lunarProduct->status);
        $this->assertSame('Magnetotérmico 16 A', $link->lunarProduct->translateAttribute('name', 'es'));
        $this->assertSame('MT-16', $variant->sku);
        $this->assertSame(7, $variant->stock);
        $this->assertSame('in_stock', $variant->purchasable);
        $this->assertSame(1250, Price::where('priceable_id', $variant->id)->firstOrFail()->getRawOriginal('price'));
        $this->assertSame(StoreTaxClassLink::where('tax_rate_id', $product->tax_rate_id)->value('lunar_tax_class_id'), $variant->tax_class_id);

        $this->get(route('catalog.show', $product))->assertInertia(fn (Assert $page) => $page
            ->where('store.status', 'published')->where('store.web_stock', 7)->where('store.web_price', 12.5)->where('store.below_cost', false));
    }

    public function test_products_that_cannot_be_sold_online_are_not_published(): void
    {
        $user = $this->storeManager();
        $product = $this->product(['business_lines' => ['electrical'], 'track_stock' => false]);

        $this->actingAs($user)->post(route('catalog.products.store-publication.store', $product))->assertSessionHasErrors('store');
        $this->assertSame(0, StoreProductLink::count());
        $this->get(route('catalog.show', $product))->assertInertia(fn (Assert $page) => $page
            ->where('store.status', 'not_published')->where('store.blockers', fn ($blockers) => count($blockers) === 2));
    }

    public function test_only_store_catalog_managers_publish(): void
    {
        $profile = PermissionProfile::create(['name' => 'Catálogo', 'slug' => 'catalogo']);
        $profile->permissions()->attach(Permission::whereIn('key', ['manage-catalog'])->pluck('id'));
        $user = User::factory()->create(['role' => 'commercial', 'permission_profile_id' => $profile->id]);
        $product = $this->product();

        $this->actingAs($user)->post(route('catalog.products.store-publication.store', $product))->assertForbidden();
        $this->get(route('catalog.show', $product))->assertInertia(fn (Assert $page) => $page->where('store', null));
    }

    public function test_web_stock_follows_movements_and_reservations(): void
    {
        $user = $this->storeManager();
        $product = $this->product();
        $this->receive($product, 10, $user);
        $this->actingAs($user)->post(route('catalog.products.store-publication.store', $product));
        $variant = ProductVariant::findOrFail(StoreProductLink::firstOrFail()->lunar_variant_id);
        $this->assertSame(10, $variant->fresh()->stock);

        $this->receive($product, 2, $user);
        $this->assertSame(12, $variant->fresh()->stock);

        StockReservation::create(['warehouse_id' => $this->warehouse->id, 'product_id' => $product->id, 'quantity' => 5, 'consumed_quantity' => 0, 'status' => 'active']);
        $this->assertSame(7, $variant->fresh()->stock);

        // Otro almacén no vende en la web salvo que se configure.
        $van = Warehouse::create(['code' => 'VAN1', 'name' => 'Furgoneta', 'is_usable' => true, 'is_active' => true]);
        app(StockLedger::class)->post(['type' => 'receipt', 'warehouse_id' => $van->id, 'lines' => [['product_id' => $product->id, 'quantity' => 4, 'unit_cost' => 6]]], $user->id);
        $this->assertSame(7, $variant->fresh()->stock);
        config(['store.warehouses' => 'MAIN,VAN1']);
        app(StoreStockSync::class)->syncAll();
        $this->assertSame(11, $variant->fresh()->stock);
    }

    public function test_lunar_cannot_change_stock_reference_or_vat_and_unlinked_variants_cannot_be_sold(): void
    {
        $user = $this->storeManager();
        $product = $this->product();
        $this->receive($product, 3, $user);
        $this->actingAs($user)->post(route('catalog.products.store-publication.store', $product));
        $variant = ProductVariant::findOrFail(StoreProductLink::firstOrFail()->lunar_variant_id);

        $variant->update(['stock' => 500, 'sku' => 'OTRA', 'purchasable' => 'always', 'tax_class_id' => TaxClass::where('default', false)->value('id'), 'weight_value' => 0.3]);
        $variant->refresh();
        $this->assertSame(3, $variant->stock);
        $this->assertSame('MT-16', $variant->sku);
        $this->assertSame('in_stock', $variant->purchasable);
        $this->assertSame(StoreTaxClassLink::where('tax_rate_id', $product->tax_rate_id)->value('lunar_tax_class_id'), $variant->tax_class_id);
        $this->assertEqualsWithDelta(0.3, (float) $variant->weight_value, 0.0001);

        $orphan = ProductVariant::create(['product_id' => $variant->product_id, 'tax_class_id' => $variant->tax_class_id, 'sku' => 'SIN-ENLACE', 'stock' => 50, 'purchasable' => 'always', 'shippable' => true, 'unit_quantity' => 1, 'backorder' => 9]);
        $this->assertSame(0, $orphan->fresh()->stock);
        $this->assertSame('in_stock', $orphan->fresh()->purchasable);
    }

    public function test_reference_and_vat_follow_arevantes_and_inactive_products_are_withdrawn(): void
    {
        $user = $this->storeManager();
        $product = $this->product();
        $this->actingAs($user)->post(route('catalog.products.store-publication.store', $product));
        $link = StoreProductLink::firstOrFail();

        $reduced = TaxRate::where('name', 'IVA reducido')->firstOrFail();
        $product->update(['sku' => 'MT-16C', 'tax_rate_id' => $reduced->id]);
        $variant = ProductVariant::findOrFail($link->lunar_variant_id);
        $this->assertSame('MT-16C', $variant->sku);
        $this->assertSame(StoreTaxClassLink::where('tax_rate_id', $reduced->id)->value('lunar_tax_class_id'), $variant->tax_class_id);

        $product->update(['is_active' => false]);
        $this->assertFalse($link->fresh()->isPublished());
        $this->assertSame('draft', $link->lunarProduct()->first()->status);
    }

    public function test_withdrawing_and_republishing_keeps_the_same_web_product(): void
    {
        $user = $this->storeManager();
        $product = $this->product();
        $this->actingAs($user)->post(route('catalog.products.store-publication.store', $product));
        $first = StoreProductLink::firstOrFail();

        $this->delete(route('catalog.products.store-publication.destroy', $product))->assertRedirect();
        $this->assertSame('withdrawn', $this->get(route('catalog.show', $product))->viewData('page')['props']['store']['status']);
        $this->assertSame('draft', $first->lunarProduct()->first()->status);

        $this->post(route('catalog.products.store-publication.store', $product))->assertRedirect();
        $this->assertSame(1, StoreProductLink::count());
        $this->assertSame($first->lunar_variant_id, StoreProductLink::firstOrFail()->lunar_variant_id);
        $this->assertTrue(StoreProductLink::firstOrFail()->isPublished());
    }

    public function test_a_web_price_below_cost_is_flagged(): void
    {
        $user = $this->storeManager();
        $product = $this->product();
        $this->actingAs($user)->post(route('catalog.products.store-publication.store', $product));
        Price::where('priceable_id', StoreProductLink::firstOrFail()->lunar_variant_id)->update(['price' => 450]);

        $this->get(route('catalog.show', $product))->assertInertia(fn (Assert $page) => $page->where('store.web_price', 4.5)->where('store.below_cost', true));
    }
}
