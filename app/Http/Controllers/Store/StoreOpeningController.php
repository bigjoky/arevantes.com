<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\Store\StoreSetting;
use App\Services\Store\Storefront;
use App\Services\Store\StoreOpeningCheck;
use App\Services\Store\StoreShipping;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Preparación de la apertura: lista de comprobación, tarifas de entrega y textos legales. */
class StoreOpeningController extends Controller
{
    public function show(StoreOpeningCheck $check): Response
    {
        $items = $check->items();
        $settings = StoreSetting::read();

        return Inertia::render('store-admin/opening', [
            'items' => $items,
            'ready' => $check->ready($items),
            'limitConfirmed' => $settings->simplified_limit_confirmed_at !== null,
            'simplifiedLimit' => (float) config('store.simplified_invoice_limit'),
        ]);
    }

    public function shipping(): Response
    {
        $settings = StoreSetting::read();

        return Inertia::render('store-admin/shipping', [
            'rates' => collect(StoreSetting::SHIPPING_FIELDS)->map(fn (string $field, string $key) => [
                'key' => $key,
                'value' => $settings->{$field} === null ? '' : (string) $settings->{$field},
                'server' => is_numeric(config('store.shipping.'.$key)) ? round((float) config('store.shipping.'.$key), 2) : null,
            ])->values()->all(),
            'pickups' => app(StoreShipping::class)->pickupPoints()->pluck('name')->all(),
        ]);
    }

    public function updateShipping(Request $request): RedirectResponse
    {
        $rules = collect(StoreSetting::SHIPPING_FIELDS)->keys()->mapWithKeys(fn (string $key) => [$key => ['nullable', 'numeric', 'min:0', 'max:9999.99']])->all();
        $data = $request->validate($rules);
        StoreSetting::current()->update([
            ...collect(StoreSetting::SHIPPING_FIELDS)->mapWithKeys(fn (string $field, string $key) => [$field => isset($data[$key]) && $data[$key] !== '' ? round((float) $data[$key], 2) : null])->all(),
            'updated_by' => $request->user()->id,
        ]);

        return back()->with('toast', ['type' => 'success', 'message' => __('Delivery rates saved.')]);
    }

    public function legal(Storefront $storefront): Response
    {
        $settings = StoreSetting::read();

        return Inertia::render('store-admin/legal', [
            'terms' => (string) $settings->terms_of_sale,
            'termsUpdatedAt' => $settings->terms_updated_at?->toIso8601String(),
            'withdrawal' => (string) $settings->withdrawal_policy,
            'withdrawalUpdatedAt' => $settings->withdrawal_updated_at?->toIso8601String(),
            'storeBase' => $storefront->base(),
        ]);
    }

    public function updateLegal(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'terms' => ['nullable', 'string', 'max:100000'],
            'withdrawal' => ['nullable', 'string', 'max:100000'],
        ]);
        $settings = StoreSetting::current();
        $terms = trim((string) ($data['terms'] ?? ''));
        $withdrawal = trim((string) ($data['withdrawal'] ?? ''));
        // La fecha cambia solo si cambia el texto: es la versión que acepta el comprador.
        $settings->update([
            'terms_of_sale' => $terms === '' ? null : $terms,
            'terms_updated_at' => $terms === '' ? null : ($terms === trim((string) $settings->terms_of_sale) ? $settings->terms_updated_at : now()),
            'withdrawal_policy' => $withdrawal === '' ? null : $withdrawal,
            'withdrawal_updated_at' => $withdrawal === '' ? null : ($withdrawal === trim((string) $settings->withdrawal_policy) ? $settings->withdrawal_updated_at : now()),
            'updated_by' => $request->user()->id,
        ]);

        return back()->with('toast', ['type' => 'success', 'message' => __('Legal texts saved.')]);
    }

    public function confirmLimit(Request $request): RedirectResponse
    {
        $confirmed = $request->boolean('confirmed');
        StoreSetting::current()->update([
            'simplified_limit_confirmed_at' => $confirmed ? now() : null,
            'simplified_limit_confirmed_by' => $confirmed ? $request->user()->id : null,
        ]);

        return back();
    }
}
