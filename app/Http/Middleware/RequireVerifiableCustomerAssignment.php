<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireVerifiableCustomerAssignment
{
    public function handle(Request $request, Closure $next): Response
    {
        // Customer records have no authorized, verifiable user assignment yet.
        abort_unless($request->user()?->hasRole('admin'), 403);

        return $next($request);
    }
}
