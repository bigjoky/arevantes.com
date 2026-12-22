<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Store\StoreSetting;
use App\Services\Store\Storefront;
use Inertia\Inertia;
use Inertia\Response;

/** Condiciones de venta y desistimiento, con el texto que se escribe en Arevantes. */
class LegalController extends Controller
{
    public function __construct(private Storefront $storefront) {}

    public function terms(): Response
    {
        $settings = StoreSetting::read();
        abort_unless($settings->hasTerms(), 404);

        return $this->render('Condiciones de venta', $settings->terms_of_sale, $settings->terms_updated_at);
    }

    public function withdrawal(): Response
    {
        $settings = StoreSetting::read();
        abort_unless($settings->hasWithdrawal(), 404);

        return $this->render('Desistimiento y devoluciones', $settings->withdrawal_policy, $settings->withdrawal_updated_at, true);
    }

    private function render(string $title, string $text, $updatedAt, bool $withdraw = false): Response
    {
        return Inertia::render('store/legal', [
            'store' => $this->storefront->shared(),
            'title' => $title,
            'text' => $text,
            'updatedAt' => $updatedAt?->toIso8601String(),
            'withdraw' => $withdraw,
        ]);
    }
}
