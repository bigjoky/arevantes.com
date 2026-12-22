<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\ProductBrand;
use App\Models\Store\StoreProductLink;
use App\Models\Store\StoreSetting;
use App\Services\Store\StoreMargins;
use App\Services\Store\StoreProductPricing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Márgenes de la tienda sobre el precio de compra: general, por marca y artículos que los siguen. */
class StorePricingController extends Controller
{
    private const RULES = ['margin_retail' => StoreMargins::RULE, 'margin_business' => StoreMargins::RULE];

    public function index(StoreProductPricing $pricing): Response
    {
        $settings = StoreSetting::read();
        $linked = StoreProductLink::query()->join('products', 'products.id', '=', 'store_product_links.product_id')
            ->whereNotNull('products.brand_id')->selectRaw('products.brand_id, count(*) as total')->groupBy('products.brand_id')->pluck('total', 'brand_id');

        return Inertia::render('store-pricing/index', [
            'general' => $this->margins($settings),
            'brands' => ProductBrand::orderBy('name')->get()->map(fn (ProductBrand $brand) => [
                'id' => $brand->id, 'name' => $brand->name, 'products' => (int) ($linked[$brand->id] ?? 0), ...$this->margins($brand),
            ]),
            'products' => $pricing->overview(),
        ]);
    }

    public function updateGeneral(Request $request, StoreProductPricing $pricing): RedirectResponse
    {
        $data = $request->validate(self::RULES);
        DB::transaction(function () use ($data, $request, $pricing) {
            StoreSetting::current()->forceFill([...$this->values($data), 'updated_by' => $request->user()->id])->save();
            $pricing->recalculateAll();
        });

        return $this->done(__('Margins saved and prices recalculated.'));
    }

    public function updateBrand(Request $request, ProductBrand $brand, StoreProductPricing $pricing): RedirectResponse
    {
        $data = $request->validate(self::RULES);
        DB::transaction(function () use ($data, $brand, $pricing) {
            $brand->forceFill($this->values($data))->save();
            $pricing->recalculateAll($brand->id);
        });

        return $this->done(__('Margins saved and prices recalculated.'));
    }

    /** Pasa a margen los artículos elegidos, aunque tuvieran un precio puesto a mano. */
    public function apply(Request $request, StoreProductPricing $pricing): RedirectResponse
    {
        $data = $request->validate(['products' => ['required', 'array', 'min:1', 'max:1000'], 'products.*' => ['integer']]);
        $links = StoreProductLink::whereIn('product_id', $data['products'])->with('product.brand')->get();
        $applied = $links->filter(fn (StoreProductLink $link) => $pricing->followMargins($link))->count();
        $skipped = $links->count() - $applied;

        return $skipped === 0
            ? $this->done(__(':count prices calculated with their margin.', ['count' => $applied]))
            : back()->with('toast', ['type' => 'warning', 'message' => __(':count prices calculated. :skipped unchanged because the purchase price or the margin is missing.', ['count' => $applied, 'skipped' => $skipped])]);
    }

    private function margins(StoreSetting|ProductBrand $model): array
    {
        return collect(StoreMargins::GROUPS)->mapWithKeys(fn (string $group) => [
            'margin_'.$group => $model->{'margin_'.$group} === null ? null : (float) $model->{'margin_'.$group},
        ])->all();
    }

    private function values(array $data): array
    {
        return ['margin_retail' => $data['margin_retail'] ?? null, 'margin_business' => $data['margin_business'] ?? null];
    }

    private function done(string $message): RedirectResponse
    {
        return back()->with('toast', ['type' => 'success', 'message' => $message]);
    }
}
