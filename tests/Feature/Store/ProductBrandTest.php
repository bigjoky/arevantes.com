<?php

namespace Tests\Feature\Store;

use App\Models\Product;
use App\Models\ProductBrand;
use App\Models\Store\StoreProductLink;
use App\Models\TaxRate;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Store\StoreCatalogPublisher;
use App\Support\WorkspaceNavigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Lunar\Models\Brand;
use Tests\TestCase;

class ProductBrandTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['store.enabled' => true]);
        Storage::fake(config('filesystems.private'));
        Warehouse::create(['code' => 'BAE', 'name' => 'Baena', 'is_default' => true, 'is_usable' => true, 'is_active' => true]);
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($this->admin);
    }

    private function published(string $sku, string $brand): StoreProductLink
    {
        $product = Product::create([
            'type' => 'product', 'sku' => $sku, 'name' => 'Artículo '.$sku, 'unit_id' => Unit::firstOrFail()->id,
            'tax_rate_id' => TaxRate::where('is_default', true)->firstOrFail()->id, 'sale_price' => 12.5, 'cost_price' => 6,
            'track_stock' => true, 'is_active' => true, 'business_lines' => ['supplies_store'],
        ]);
        $product->forceFill(['brand_id' => ProductBrand::named($brand)->id])->save();

        return app(StoreCatalogPublisher::class)->publish($product, $this->admin)->fresh();
    }

    public function test_brands_are_created_renamed_and_deleted(): void
    {
        $this->post('/catalog/brands', ['name' => ''])->assertSessionHasErrors('name');
        $this->post('/catalog/brands', ['name' => '  Schneider   Electric '])->assertSessionHasNoErrors();
        $this->post('/catalog/brands', ['name' => 'schneider electric'])->assertSessionHasErrors('name');
        $brand = ProductBrand::sole();
        $this->assertSame('Schneider Electric', $brand->name);

        $link = $this->published('A-1', 'Schneider Electric');
        ProductBrand::named('ABB');
        $this->put('/catalog/brands/'.$brand->id, ['name' => 'abb'])->assertSessionHasErrors('name');
        $this->put('/catalog/brands/'.$brand->id, ['name' => 'SCHNEIDER'])->assertSessionHasNoErrors();
        $this->assertSame('SCHNEIDER', $link->lunarProduct()->first()->brand->name);

        $this->get('/catalog/brands?search=schn')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('supply/brands')->has('brands', 1)->has('options', 2)
            ->where('brands.0.name', 'SCHNEIDER')->where('brands.0.products', 1)->where('brands.0.logo', null));

        // Con artículos no se borra; sin ellos, también desaparece de la tienda.
        $this->delete('/catalog/brands/'.$brand->id)->assertSessionHasErrors('brand');
        $this->patch('/catalog/products/'.$link->product_id.'/physical', ['brand' => ''])->assertSessionHasNoErrors();
        $this->delete('/catalog/brands/'.$brand->id)->assertSessionHasNoErrors();
        $this->assertSame(['ABB'], ProductBrand::pluck('name')->all());
        $this->assertSame(0, Brand::count());
    }

    public function test_merging_moves_products_in_arevantes_and_in_the_store(): void
    {
        $wrong = $this->published('A-1', 'Schnieder');
        $right = $this->published('A-2', 'Schneider');
        $source = ProductBrand::named('Schnieder');
        $target = ProductBrand::named('Schneider');
        $this->post('/catalog/brands/'.$source->id.'/logo', ['logo' => UploadedFile::fake()->image('logo.png', 300, 100)])->assertSessionHasNoErrors();
        $path = $source->fresh()->logo_path;

        $this->post('/catalog/brands/'.$source->id.'/merge', ['into' => $source->id])->assertSessionHasErrors('into');
        $this->post('/catalog/brands/'.$source->id.'/merge', ['into' => 9999])->assertSessionHasErrors('into');
        $this->post('/catalog/brands/'.$source->id.'/merge', ['into' => $target->id])->assertSessionHasNoErrors();

        $this->assertSame($target->id, $wrong->product->fresh()->brand_id);
        $this->assertSame($right->lunarProduct()->first()->brand_id, $wrong->lunarProduct()->first()->brand_id);
        $this->assertSame(['Schneider'], Brand::pluck('name')->all());
        $this->assertModelMissing($source);
        // El logotipo pasa a la marca que se queda, que no tenía.
        $this->assertSame($path, $target->fresh()->logo_path);
        Storage::disk(config('filesystems.private'))->assertExists($path);

        // Si la que se queda no estaba en la tienda, hereda la marca de allí.
        $new = ProductBrand::named('Schneider Electric');
        $this->post('/catalog/brands/'.$target->id.'/merge', ['into' => $new->id])->assertSessionHasNoErrors();
        $this->assertSame('Schneider Electric', $wrong->lunarProduct()->first()->brand->name);
        $this->assertSame(1, Brand::count());
    }

    public function test_the_logo_is_kept_in_private_storage_and_shown_in_the_store(): void
    {
        $link = $this->published('A-1', 'Schneider');
        $brand = ProductBrand::sole();
        $url = '/catalog/brands/'.$brand->id.'/logo';
        $disk = Storage::disk(config('filesystems.private'));

        $this->post($url, ['logo' => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>')])->assertSessionHasErrors('logo');
        $this->post($url, ['logo' => UploadedFile::fake()->image('uno.png', 300, 100)])->assertSessionHasNoErrors();
        $first = $brand->fresh();
        $this->post($url, ['logo' => UploadedFile::fake()->image('dos.jpg', 300, 100)])->assertSessionHasNoErrors();
        $second = $brand->fresh();
        $disk->assertMissing($first->logo_path);
        $disk->assertExists($second->logo_path);

        $this->app['auth']->logout();
        $this->get($second->logoUrl())->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get($first->logoUrl())->assertNotFound();
        $this->get('/tienda/productos/'.$link->lunar_product_id)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('product.brand', 'Schneider')->where('product.brand_logo', $second->logoUrl()));

        $this->actingAs($this->admin)->delete($url)->assertSessionHasNoErrors();
        $this->assertNull($brand->fresh()->logoUrl());
        $disk->assertMissing($second->logo_path);
    }

    public function test_the_menu_links_to_brands_under_products(): void
    {
        $links = fn (User $user) => collect(app(WorkspaceNavigation::class)->for($user))->firstWhere('id', 'supply')['children'] ?? [];
        $products = collect($links($this->admin))->firstWhere('id', 'supply.products');
        $this->assertContains(['Marcas', '/catalog/brands'], collect($products['links'])->map(fn ($link) => [$link['title'], $link['href']])->all());

        $technician = User::factory()->create(['role' => 'technician']);
        $this->assertNotContains('/catalog/brands', array_column(app(WorkspaceNavigation::class)->availableLinks($technician), 'href'));
    }

    public function test_only_catalog_managers_manage_brands(): void
    {
        $brand = ProductBrand::named('ABB');
        $this->actingAs(User::factory()->create(['role' => 'technician']));
        $this->get('/catalog/brands')->assertForbidden();
        $this->post('/catalog/brands', ['name' => 'Otra'])->assertForbidden();
        $this->put('/catalog/brands/'.$brand->id, ['name' => 'Otra'])->assertForbidden();
        $this->post('/catalog/brands/'.$brand->id.'/merge', ['into' => $brand->id])->assertForbidden();
        $this->post('/catalog/brands/'.$brand->id.'/logo', ['logo' => UploadedFile::fake()->image('a.png')])->assertForbidden();
        $this->delete('/catalog/brands/'.$brand->id)->assertForbidden();
    }
}
