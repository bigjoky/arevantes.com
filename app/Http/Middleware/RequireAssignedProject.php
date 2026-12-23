<?php

namespace App\Http\Middleware;

use App\Services\Security\AssignedRecordAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Anyone who may consult projects sees them all, but only administrators, the
 * commercial or technician of the project and whoever handles its customer
 * may change it.
 */
class RequireAssignedProject
{
    public function __construct(private readonly AssignedRecordAccess $access) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user, 403);
        $installation = $request->route('installation');
        abort_if($installation !== null && ! $this->access->ownsInstallation($user, $installation), 403, 'Este proyecto lo lleva otra persona. Puedes consultarlo, pero no modificarlo.');

        return $next($request);
    }
}
