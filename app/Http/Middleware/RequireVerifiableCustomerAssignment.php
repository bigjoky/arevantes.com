<?php

namespace App\Http\Middleware;

use App\Services\Security\AssignedRecordAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Non-administrators may only act on customers they own: registered by them or
 * linked to their opportunities, installations or quotes. Listings are scoped
 * in the controllers through AssignedRecordAccess.
 */
class RequireVerifiableCustomerAssignment
{
    public function __construct(private readonly AssignedRecordAccess $access) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user, 403);
        $person = $request->route('person');
        if ($person !== null) {
            abort_unless($this->access->ownsCustomer($user, $person), 403);
        }

        return $next($request);
    }
}
