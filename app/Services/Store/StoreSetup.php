<?php

namespace App\Services\Store;

use App\Models\Store\StoreTaxClassLink;
use App\Models\TaxRate;
use Illuminate\Support\Facades\DB;
use Lunar\FieldTypes\TranslatedText;
use Lunar\Models\Attribute;
use Lunar\Models\AttributeGroup;
use Lunar\Models\Channel;
use Lunar\Models\Collection;
use Lunar\Models\CollectionGroup;
use Lunar\Models\Country;
use Lunar\Models\Currency;
use Lunar\Models\CustomerGroup;
use Lunar\Models\Language;
use Lunar\Models\Product;
use Lunar\Models\ProductType;
use Lunar\Models\TaxClass;
use Lunar\Models\TaxRate as LunarTaxRate;
use Lunar\Models\TaxRateAmount;
use Lunar\Models\TaxZone;

/**
 * Datos base de la tienda en Lunar, idempotentes: español, euro, canal web,
 * grupos de cliente, atributos de ficha y el IVA derivado de Arevantes.
 * Sustituye a `lunar:install`, que crearía inglés, dólar y un administrador propio.
 */
class StoreSetup
{
    public const CHANNEL = 'webstore';

    public const PRODUCT_TYPE = 'Suministro';

    public function ensure(): void
    {
        DB::transaction(function (): void {
            $this->language();
            $this->currency();
            $this->channel();
            $this->customerGroups();
            $this->collectionGroup();
            $this->attributes();
            $this->productType();
            $this->taxes();
        });
    }

    public function channel(): Channel
    {
        return Channel::where('handle', self::CHANNEL)->first() ?? Channel::create([
            'name' => config('store.name'),
            'handle' => self::CHANNEL,
            'default' => ! Channel::where('default', true)->exists(),
            'url' => config('store.domain') ? 'https://'.config('store.domain') : url(config('store.path')),
        ]);
    }

    public function currency(): Currency
    {
        return Currency::where('code', 'EUR')->first() ?? Currency::create([
            'code' => 'EUR', 'name' => 'Euro', 'exchange_rate' => 1, 'decimal_places' => 2,
            'default' => ! Currency::where('default', true)->exists(), 'enabled' => true,
        ]);
    }

    public function productType(): ProductType
    {
        $type = ProductType::where('name', self::PRODUCT_TYPE)->first();
        if (! $type) {
            $type = ProductType::create(['name' => self::PRODUCT_TYPE]);
            $type->mappedAttributes()->attach(Attribute::where('attribute_type', Product::morphName())->pluck('id'));
        }

        return $type;
    }

    /** IVA de la tienda: una clase de Lunar por cada tipo activo de Arevantes, en la zona España. */
    public function taxes(): void
    {
        $zone = TaxZone::where('name', 'España')->first() ?? TaxZone::create([
            'name' => 'España',
            'zone_type' => 'country',
            'price_display' => 'tax_inclusive',
            'default' => ! TaxZone::where('default', true)->exists(),
            'active' => true,
        ]);
        $spain = $this->spain();
        if (! $zone->countries()->where('country_id', $spain->id)->exists()) {
            $zone->countries()->create(['country_id' => $spain->id]);
        }
        $vat = LunarTaxRate::where('tax_zone_id', $zone->id)->where('name', 'IVA')->first()
            ?? LunarTaxRate::create(['tax_zone_id' => $zone->id, 'name' => 'IVA', 'priority' => 1]);

        foreach (TaxRate::whereIn('kind', ['vat', 'exempt'])->where('is_active', true)->orderBy('id')->get() as $rate) {
            $link = StoreTaxClassLink::where('tax_rate_id', $rate->id)->first();
            $class = $link?->taxClass ?? TaxClass::create(['name' => $rate->name, 'default' => false]);
            $class->forceFill(['name' => $rate->name, 'default' => (bool) $rate->is_default])->save();
            $link ??= StoreTaxClassLink::create(['tax_rate_id' => $rate->id, 'lunar_tax_class_id' => $class->id]);

            TaxRateAmount::updateOrCreate(
                ['tax_rate_id' => $vat->id, 'tax_class_id' => $class->id],
                ['percentage' => (float) $rate->rate],
            );
        }

        // Una sola clase por defecto: la del IVA por defecto de Arevantes.
        $defaultClassId = StoreTaxClassLink::whereHas('taxRate', fn ($query) => $query->where('is_default', true))->value('lunar_tax_class_id');
        if ($defaultClassId) {
            TaxClass::whereKeyNot($defaultClassId)->where('default', true)->update(['default' => false]);
        }
    }

    public function taxClassFor(TaxRate $rate): ?TaxClass
    {
        return StoreTaxClassLink::where('tax_rate_id', $rate->id)->first()?->taxClass;
    }

    private function language(): void
    {
        if (! Language::where('code', 'es')->exists()) {
            Language::create(['code' => 'es', 'name' => 'Español', 'default' => ! Language::where('default', true)->exists()]);
        }
    }

    private function customerGroups(): void
    {
        if (! CustomerGroup::where('handle', 'retail')->exists()) {
            CustomerGroup::create(['name' => 'Particulares', 'handle' => 'retail', 'default' => ! CustomerGroup::where('default', true)->exists()]);
        }
        if (! CustomerGroup::where('handle', 'business')->exists()) {
            CustomerGroup::create(['name' => 'Empresas', 'handle' => 'business', 'default' => false]);
        }
    }

    private function collectionGroup(): void
    {
        if (! CollectionGroup::where('handle', 'main')->exists()) {
            CollectionGroup::create(['name' => 'Catálogo', 'handle' => 'main']);
        }
    }

    private function attributes(): void
    {
        foreach ([Product::morphName() => 'details', Collection::morphName() => 'collection_details'] as $type => $groupHandle) {
            $group = AttributeGroup::where('handle', $groupHandle)->first() ?? AttributeGroup::create([
                'attributable_type' => $type, 'name' => collect(['es' => 'Detalles']), 'handle' => $groupHandle, 'position' => 1,
            ]);
            foreach ([['name', 'Nombre', true, false], ['description', 'Descripción', false, true]] as $position => [$handle, $label, $required, $richText]) {
                if (Attribute::where('attribute_type', $type)->where('handle', $handle)->exists()) {
                    continue;
                }
                Attribute::create([
                    'attribute_type' => $type, 'attribute_group_id' => $group->id, 'position' => $position + 1,
                    'name' => ['es' => $label], 'handle' => $handle, 'section' => 'main', 'type' => TranslatedText::class,
                    'required' => $required, 'default_value' => null, 'configuration' => ['richtext' => $richText],
                    'system' => $handle === 'name', 'description' => ['es' => ''],
                ]);
            }
        }
    }

    /** Lunar importa países desde una URL externa; aquí solo hace falta España. */
    public function spain(): Country
    {
        return Country::where('iso2', 'ES')->first() ?? Country::create([
            'name' => 'Spain', 'iso3' => 'ESP', 'iso2' => 'ES', 'phonecode' => '34', 'capital' => 'Madrid',
            'currency' => 'EUR', 'native' => 'España', 'emoji' => '🇪🇸', 'emoji_u' => 'U+1F1EA U+1F1F8',
        ]);
    }
}
