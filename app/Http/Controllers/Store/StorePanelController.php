<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class StorePanelController extends Controller
{
    /** El panel de Lunar no es una página Inertia: se abre con navegación completa. */
    public function __invoke(): Response
    {
        abort_unless(config('store.panel.enabled'), 404);

        return Inertia::location(url(config('store.panel.path')));
    }
}
