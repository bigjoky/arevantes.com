<?php

namespace App\Http\Middleware;

use App\Services\Store\StorePanelAccess;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * El panel de Lunar solo se usa con una sesión de Arevantes que tenga permisos
 * de tienda. La cuenta «staff» se enlaza y sus permisos se recalculan al cargar
 * cada página; las peticiones de Livewire solo comprueban que el acceso siga vigente.
 */
class EnsureStorePanelAccess
{
    public function __construct(private StorePanelAccess $access) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('web')->user();

        if (! $user || ! $this->access->allows($user)) {
            Auth::guard('staff')->logout();

            if (! $user && ! $request->hasHeader('X-Livewire')) {
                return redirect()->guest(route('login'));
            }

            abort(403);
        }

        $staff = Auth::guard('staff')->user();
        $isPageLoad = $request->isMethod('GET') && ! $request->hasHeader('X-Livewire');

        if (! $staff || $staff->getAttribute('user_id') !== $user->getKey() || $isPageLoad) {
            Auth::guard('staff')->login($this->access->staffFor($user));
        }

        return $next($request);
    }
}
