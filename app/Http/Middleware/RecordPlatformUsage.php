<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Counts, per day, which named routes each signed-in user reaches. It runs after
 * the response is sent and never interrupts a request if counting fails.
 */
class RecordPlatformUsage
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! config('usage.enabled') || $response->getStatusCode() >= 400) {
            return;
        }
        $user = $request->user();
        $route = $request->route()?->getName();
        if (! $user || ! $route || Str::startsWith($route, config('usage.excluded_prefixes', []))) {
            return;
        }
        if ($request->header('X-Inertia-Partial-Data') !== null || $request->isMethod('HEAD') || $request->isMethod('OPTIONS')) {
            return;
        }

        try {
            DB::table('platform_usage_days')->upsert(
                [[
                    'day' => now()->toDateString(),
                    'route_name' => Str::limit($route, 150, ''),
                    'method' => $request->method(),
                    'user_id' => $user->getKey(),
                    'role' => Str::limit((string) $user->role, 40, ''),
                    'hits' => 1,
                ]],
                ['day', 'route_name', 'method', 'user_id'],
                ['hits' => DB::raw('platform_usage_days.hits + 1')],
            );
        } catch (Throwable $exception) {
            Log::debug('Platform usage could not be recorded.', ['route' => $route, 'error' => $exception->getMessage()]);
        }
    }
}
