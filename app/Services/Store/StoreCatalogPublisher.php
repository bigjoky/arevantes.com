<?php

namespace App\Services\Store;

use App\Models\Product;
use App\Models\Store\StoreProductLink;
use App\Models\TaxRate;
use App\Models\User;
use App\Support\BusinessLineCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lunar\FieldTypes\Text;
use Lunar\FieldTypes\TranslatedText;
use Lunar\Models\Brand;
use Lunar\Models\CustomerGroup;
use Lunar\Models\Price;
use Lunar\Models\Product as LunarProduct;
use Lunar\Models\ProductVariant;

/**
 * Publica o retira artículos de Arevantes en la tienda.
 *
 * Al publicar por primera vez se crea la ficha de Lunar con el nombre, la
 * descripción y el PVP de Arevantes como punto de partida; desde entonces la
 * ficha y el precio web se gestionan en el panel de la tienda. La referencia,
 * el IVA y el stock siguen siempre a Arevantes.
 */
class StoreCatalogPublisher
{
    public function __construct(private StoreSetup $setup, private StoreStockSync $stock) {}

    /** @return list<string> Motivos por los que no se puede publicar (vacío si se puede). */
    public function blockers(Product $product): array
    {
        // La relación puede venir cargada con columnas parciales: se consulta entera.
        $taxRate = TaxRate::find($product->tax_rate_id);

        return array_values(array_filter([
            in_array(BusinessLineCatalog::STORE_LINE, $product->business_lines ?? [], true) ? null : __('Add the Suministros Arevantes store area to the product.'),
            $product->is_active ? null : __('The product is inactive.'),
            $product->type === 'product' ? null : __('Only physical products can be sold in the store.'),
            $product->track_stock ? null : __('The product must track stock so the store does not oversell.'),
            filled($product->sku) ? null : __('The product needs a reference (SKU).'),
            $taxRate?->is_active && in_array($taxRate->kind, ['vat', 'exempt'], true) ? null : __('The product needs an active VAT rate.'),
        ]));
    }

    public function publish(Product $product, User $user): StoreProductLink
    {
        if ($blockers = $this->blockers($product)) {
            throw ValidationException::withMessages(['store' => $blockers]);
        }

        $link = DB::transaction(function () use ($product, $user): StoreProductLink {
            Product::whereKey($product->id)->lockForUpdate()->first();
            $this->setup->ensure();

            $link = StoreProductLink::where('product_id', $product->id)->first();
            if (! $link) {
                $link = $this->create($product);
                // Si ya hay margen y coste, nace con el precio calculado; si no, con el PVP de Arevantes.
                app(StoreProductPricing::class)->followMargins($link->fresh());
                $link->refresh();
            }
            $this->followArevantes($product, $link);
            $link->lunarProduct()->first()?->forceFill(['status' => 'published'])->save();
            $link->forceFill(['published_by' => $user->id, 'published_at' => now(), 'withdrawn_by' => null, 'withdrawn_at' => null])->save();

            return $link;
        });

        $this->stock->sync($link);

        return $link->fresh();
    }

    public function withdraw(Product $product, ?User $user): ?StoreProductLink
    {
        return DB::transaction(function () use ($product, $user): ?StoreProductLink {
            $link = StoreProductLink::where('product_id', $product->id)->lockForUpdate()->first();
            if (! $link || ! $link->isPublished()) {
                return $link;
            }
            $link->lunarProduct()->first()?->forceFill(['status' => 'draft'])->save();
            $link->forceFill(['withdrawn_by' => $user?->id, 'withdrawn_at' => now()])->save();

            return $link;
        });
    }

    /**
     * Mantiene en Lunar lo que manda Arevantes (referencia e IVA). Si el artículo
     * deja de cumplir los requisitos (inactivo, sin el área de la tienda…), se retira.
     */
    public function followArevantes(Product $product, ?StoreProductLink $link = null): void
    {
        $link ??= StoreProductLink::where('product_id', $product->id)->first();
        if (! $link) {
            return;
        }

        $variant = $link->variant()->withTrashed()->first();
        $taxRate = TaxRate::find($product->tax_rate_id);
        $taxClass = $taxRate ? $this->setup->taxClassFor($taxRate) : null;
        if ($variant) {
            StoreStockSync::write(fn () => $variant->forceFill(array_filter([
                'sku' => $product->sku,
                'tax_class_id' => $taxClass?->id,
            ], fn ($value) => $value !== null))->save());
        }

        $this->followBrand($product, $link);
        // Con margen, el precio sigue al coste y a la marca del artículo.
        app(StoreProductPricing::class)->applyMargins($link->setRelation('product', $product));
        app(StoreFormats::class)->sync($link);

        if ($link->isPublished() && $this->blockers($product) !== []) {
            $this->withdraw($product, null);
        }
    }

    /** La marca del artículo es la misma en la tienda: se crea allí la primera vez. */
    private function followBrand(Product $product, StoreProductLink $link): void
    {
        $lunarProduct = $link->lunarProduct()->first();
        if (! $lunarProduct) {
            return;
        }
        $brand = $product->brand()->first();
        $lunarBrandId = null;
        if ($brand) {
            $lunarBrand = $brand->lunar_brand_id ? Brand::find($brand->lunar_brand_id) : null;
            $lunarBrand ??= Brand::where('name', $brand->name)->first() ?? Brand::create(['name' => $brand->name]);
            if ($lunarBrand->name !== $brand->name) {
                $lunarBrand->forceFill(['name' => $brand->name])->save();
            }
            $brand->forceFill(['lunar_brand_id' => $lunarBrand->id])->save();
            $lunarBrandId = $lunarBrand->id;
        }
        if ($lunarProduct->brand_id !== $lunarBrandId) {
            $lunarProduct->forceFill(['brand_id' => $lunarBrandId])->save();
        }
    }

    private function create(Product $product): StoreProductLink
    {
        $lunarProduct = LunarProduct::create([
            'product_type_id' => $this->setup->productType()->id,
            'status' => 'draft',
            'attribute_data' => collect(array_filter([
                'name' => new TranslatedText(collect(['es' => new Text($product->name)])),
                'description' => filled($product->description) ? new TranslatedText(collect(['es' => new Text(e($product->description))])) : null,
            ])),
        ]);

        $variant = StoreStockSync::write(fn () => ProductVariant::create([
            'product_id' => $lunarProduct->id,
            'tax_class_id' => $this->setup->taxClassFor(TaxRate::findOrFail($product->tax_rate_id))->id,
            'sku' => $product->sku,
            'unit_quantity' => 1,
            'shippable' => true,
            'stock' => 0,
            'backorder' => 0,
            'purchasable' => 'in_stock',
        ]));

        // PVP inicial en céntimos sin IVA; desde aquí el precio web se gestiona en Lunar.
        Price::create([
            'price' => (int) round((float) $product->sale_price * 100),
            'currency_id' => $this->setup->currency()->id,
            'priceable_type' => $variant->getMorphClass(),
            'priceable_id' => $variant->id,
            'min_quantity' => 1,
        ]);

        $lunarProduct->scheduleChannel($this->setup->channel());
        $lunarProduct->scheduleCustomerGroup(CustomerGroup::all(), pivotData: ['visible' => true, 'purchasable' => true]);

        return StoreProductLink::create([
            'product_id' => $product->id,
            'lunar_product_id' => $lunarProduct->id,
            'lunar_variant_id' => $variant->id,
        ]);
    }
}
