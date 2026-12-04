<?php

namespace App\Http\Middleware;

use App\Models\Opportunity;
use App\Models\PermissionProfile;
use App\Models\User;
use App\Services\Security\PermissionResolver;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class EnsureOwnedOpportunity
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()->hasRole('admin')) {
            return $next($request);
        }
        // These mutations can also alter customers, installations or activities
        // whose assignment and lock order are not yet fully verified.
        abort_if(! $request->isMethodSafe() && ! $request->routeIs('opportunities.restore', 'opportunities.update'), 403);
        $parameter = $request->route('opportunity');
        if ($parameter === null) {
            return $next($request);
        }
        $id = $parameter instanceof Opportunity ? $parameter->getKey() : $parameter;
        abort_unless(is_int($id) || (is_string($id) && ctype_digit($id)), 403);
        $handle = function () use ($request, $next, $parameter, $id): Response {
            $query = Opportunity::withTrashed()->where('owner_user_id', $request->user()->id);
            if (! $request->isMethodSafe()) {
                $query->lockForUpdate();
            }
            $opportunity = $query->find($id);
            abort_unless($opportunity, 403);
            if ($parameter instanceof Opportunity) {
                $request->route()->setParameter('opportunity', $opportunity);
            }

            return $next($request);
        };

        if ($request->isMethodSafe()) {
            return $handle();
        }
        $level = DB::transactionLevel();
        DB::beginTransaction();
        try {
            // Access changes in the application take this same lock first.
            // Keep it until the opportunity transaction commits.
            PermissionProfile::where('slug', 'administrator')->lockForUpdate()->firstOrFail();
            $freshUser = User::findOrFail($request->user()->id);
            abort_unless((new PermissionResolver)->allows($freshUser, 'manage-customers'), 403);
            $response = $handle();
            if ($response->getStatusCode() >= 400) {
                DB::rollBack();
            } else {
                DB::commit();
            }

            return $response;
        } catch (\Throwable $exception) {
            if (DB::transactionLevel() > $level) {
                DB::rollBack();
            }
            throw $exception;
        }
    }
}
