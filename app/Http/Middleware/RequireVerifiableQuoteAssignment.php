<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireVerifiableQuoteAssignment
{
    public function handle(Request $request, Closure $next): Response
    {
        // Quotes and templates do not currently have an authorized assignment rule.
        abort_unless($request->user()?->hasRole('admin'), 403);

        return $next($request);
    }
}
