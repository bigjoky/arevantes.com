<?php

namespace App\Services\Store;

use App\Models\Store\StoreProductLink;
use Illuminate\Support\Facades\DB;
use Lunar\Models\Collection;
use Lunar\Models\CustomerGroup;
use Lunar\Models\Price;
use Lunar\Models\ProductVariant;

/**
 * Precios web y colecciones de un artículo publicado, desde la ficha de Arevantes.
 * Importes en euros sin IVA; Lunar los guarda en céntimos por grupo de cliente.
 */
class StoreProductPricing
{
    public function __construct(private StoreSetup $setup) {}

    /** @return array{base: ?float, business: ?float, collections: list<int>} */
    public function for(StoreProductLink $link): array
    {
        $business = $this->businessGroup();

        return [
            'base' => $this->price($link, null)?->getRawOriginal('price') / 100 ?: null,
            'business' => $business ? ($this->price($link, $business->id)?->getRawOriginal('price') / 100 ?: null) : null,
            'collections' => $link->lunarProduct()->first()?->collections()->pluck((new Collection)->getTable().'.id')->map(fn ($id) => (int) $id)->all() ?? [],
        ];
    }

    /** @return list<array{id: int, name: string, group: ?string}> */
    public function collections(): array
    {
        return Collection::with('group')->get()
            ->map(fn (Collection $collection) => [
                'id' => $collection->id,
                'name' => (string) ($collection->translateAttribute('name') ?: '#'.$collection->id),
                'group' => $collection->group?->name,
            ])
            ->sortBy(fn (array $collection) => ($collection['group'] ?? '').' '.$collection['name'])
            ->values()->all();
    }

    /**
     * @param  list<int>  $collections
     */
    public function update(StoreProductLink $link, float $base, ?float $business, array $collections): void
    {
        DB::transaction(function () use ($link, $base, $business, $collections) {
            $this->setPrice($link, null, $base);
            $group = $this->businessGroup();
            if ($group) {
                $business === null ? $this->price($link, $group->id)?->delete() : $this->setPrice($link, $group->id, $business);
            }
            $link->lunarProduct()->firstOrFail()->collections()->sync(
                Collection::whereIn('id', $collections)->pluck('id')->mapWithKeys(fn ($id) => [$id => ['position' => 1]])->all()
            );
            // Los packs sin precio propio siguen al precio de la unidad.
            app(StoreFormats::class)->reprice($link);
        });
    }

    private function businessGroup(): ?CustomerGroup
    {
        return CustomerGroup::where('handle', 'business')->first();
    }

    private function price(StoreProductLink $link, ?int $group): ?Price
    {
        return Price::query()
            ->where('priceable_type', (new ProductVariant)->getMorphClass())
            ->where('priceable_id', $link->lunar_variant_id)
            ->where('customer_group_id', $group)
            ->where('min_quantity', 1)
            ->first();
    }

    private function setPrice(StoreProductLink $link, ?int $group, float $euros): void
    {
        $cents = (int) round($euros * 100);
        $price = $this->price($link, $group);
        if ($price) {
            $price->forceFill(['price' => $cents])->save();

            return;
        }
        Price::create([
            'price' => $cents,
            'currency_id' => $this->setup->currency()->id,
            'customer_group_id' => $group,
            'priceable_type' => (new ProductVariant)->getMorphClass(),
            'priceable_id' => $link->lunar_variant_id,
            'min_quantity' => 1,
        ]);
    }
}
