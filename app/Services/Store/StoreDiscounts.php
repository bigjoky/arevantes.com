<?php

namespace App\Services\Store;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Lunar\DiscountTypes\AmountOff;
use Lunar\Models\Collection;
use Lunar\Models\CustomerGroup;
use Lunar\Models\Discount;

/**
 * Promociones de la tienda desde Arevantes: descuentos automáticos sobre el
 * carrito (porcentaje o importe fijo), por grupo de cliente y, si se quiere,
 * limitados a colecciones. Los importes se reciben en euros sin IVA.
 */
class StoreDiscounts
{
    public function __construct(private StoreSetup $setup) {}

    public function list(): array
    {
        $groups = CustomerGroup::pluck('name', 'id');

        return Discount::with(['customerGroups', 'collections'])->latest('id')->get()
            ->map(function (Discount $discount) use ($groups) {
                $data = $discount->data ?? [];
                $fixed = (bool) ($data['fixed_value'] ?? false);

                return [
                    'id' => $discount->id,
                    'name' => $discount->name,
                    'type' => $discount->type === AmountOff::class ? ($fixed ? 'fixed' : 'percentage') : 'other',
                    'value' => $fixed ? (($data['fixed_values']['EUR'] ?? 0) / 100) : (float) ($data['percentage'] ?? 0),
                    'min_spend' => isset($data['min_prices']['EUR']) && $data['min_prices']['EUR'] ? $data['min_prices']['EUR'] / 100 : null,
                    'coupon' => $discount->coupon ?: null,
                    'status' => $discount->status,
                    'starts_at' => $discount->starts_at?->toDateString(),
                    'ends_at' => $discount->ends_at?->toDateString(),
                    'uses' => (int) $discount->uses,
                    'max_uses' => $discount->max_uses,
                    'groups' => $discount->customerGroups->where('pivot.enabled', true)->map(fn ($group) => $groups[$group->id] ?? $group->name)->values()->all(),
                    'collections' => $discount->collections->where('pivot.type', 'limitation')->map(fn ($collection) => (string) $collection->translateAttribute('name'))->values()->all(),
                    'panel_url' => StorePanelAccess::link('discounts/'.$discount->id.'/edit'),
                ];
            })->all();
    }

    /**
     * @param  array{name: string, type: string, value: float|string, min_spend?: float|string|null, groups: list<string>, collections?: list<int>, starts_at: string, ends_at?: ?string, max_uses?: int|string|null}  $data
     */
    public function create(array $data): Discount
    {
        return DB::transaction(function () use ($data) {
            $startsAt = Carbon::parse($data['starts_at'], 'Europe/Madrid')->startOfDay();
            $endsAt = filled($data['ends_at'] ?? null) ? Carbon::parse($data['ends_at'], 'Europe/Madrid')->endOfDay() : null;
            $fixed = $data['type'] === 'fixed';
            $minSpend = filled($data['min_spend'] ?? null) ? (int) round((float) $data['min_spend'] * 100) : 0;

            $discount = Discount::create([
                'name' => $data['name'],
                'handle' => $this->handle($data['name']),
                'type' => AmountOff::class,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'max_uses' => filled($data['max_uses'] ?? null) ? (int) $data['max_uses'] : null,
                'priority' => 1,
                'stop' => false,
                'data' => [
                    'fixed_value' => $fixed,
                    'percentage' => $fixed ? null : (float) $data['value'],
                    'fixed_values' => $fixed ? ['EUR' => (int) round((float) $data['value'] * 100)] : [],
                    'min_prices' => ['EUR' => $minSpend],
                ],
            ]);

            $discount->scheduleChannel($this->setup->channel());
            $groups = CustomerGroup::whereIn('handle', $data['groups'])->pluck('id');
            $discount->customerGroups()->sync($groups->mapWithKeys(fn ($id) => [$id => ['enabled' => true, 'visible' => true, 'starts_at' => $startsAt, 'ends_at' => $endsAt]])->all());
            $collections = Collection::whereIn('id', $data['collections'] ?? [])->pluck('id');
            $discount->collections()->sync($collections->mapWithKeys(fn ($id) => [$id => ['type' => 'limitation']])->all());

            return $discount;
        });
    }

    /** Termina la promoción ahora. No se borra: queda el historial de pedidos que la usaron. */
    public function end(Discount $discount): void
    {
        $discount->forceFill(['ends_at' => now()])->save();
    }

    private function handle(string $name): string
    {
        $base = Str::slug($name) ?: 'descuento';
        $handle = $base;
        for ($i = 2; Discount::where('handle', $handle)->exists(); $i++) {
            $handle = $base.'-'.$i;
        }

        return $handle;
    }
}
