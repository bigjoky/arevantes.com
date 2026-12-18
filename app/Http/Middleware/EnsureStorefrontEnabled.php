<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** El escaparate público no existe mientras la tienda no se active (STORE_ENABLED). */
class EnsureStorefrontEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('store.enabled'), 404);

        return $next($request);
    }
}
