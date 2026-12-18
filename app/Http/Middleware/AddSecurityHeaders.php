<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AddSecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        // El panel de la tienda se muestra dentro de Arevantes (/store/admin), y solo ahí:
        // se permite enmarcarlo desde el mismo origen, nunca desde otro sitio.
        $panel = trim((string) config('store.panel.path'), '/');
        $sameOriginFrame = config('store.panel.enabled') && $panel !== '' && $request->is($panel, $panel.'/*');

        $defaults = [
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => $request->routeIs('commercial-field.index')
                ? 'camera=(), microphone=(), geolocation=(self)'
                : 'camera=(), microphone=(), geolocation=()',
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => $sameOriginFrame ? 'SAMEORIGIN' : 'DENY',
        ];

        foreach ($defaults as $header => $value) {
            if (! $response->headers->has($header)) {
                $response->headers->set($header, $value);
            }
        }

        if ($request->routeIs('commercial-field.*', 'login', 'login.store', 'logout')) {
            $response->headers->set('Cache-Control', 'private, no-store');
        }

        if (app()->environment('production')) {
            $response->headers->set(
                'Content-Security-Policy',
                "default-src 'self'; base-uri 'self'; connect-src 'self' https: wss:; font-src 'self' data:; form-action 'self'; frame-ancestors ".($sameOriginFrame ? "'self'" : "'none'")."; frame-src 'self'; img-src 'self' data: blob: https:; media-src 'self' blob: https:; object-src 'none'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; worker-src 'self' blob:",
            );

            if ($request->isSecure()) {
                $response->headers->set(
                    'Strict-Transport-Security',
                    'max-age=31536000; includeSubDomains',
                );
            }
        }

        return $response;
    }
}
