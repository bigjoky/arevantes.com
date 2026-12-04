<?php

namespace App\Services\Platform;

use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Aggregates the recorded usage and lists the named screens and actions nobody reached. */
class PlatformUsageReport
{
    private const IGNORED_PREFIXES = ['api.', 'login', 'logout', 'password.', 'verification.', 'two-factor.', 'passkeys.', 'register', 'public.', 'legal.', 'sitemap', 'portal.', 'documents.shared', 'contact.', 'arevia.', 'user-', 'appearance', 'web-vitals', 'locale', 'storage.', 'sanctum.', 'home'];

    public function __construct(private Router $router) {}

    /** @return array{since: ?string, until: string, days: int, routes: list<array<string, mixed>>, unused: list<array<string, mixed>>, modules: list<array<string, mixed>>} */
    public function build(int $days): array
    {
        $from = now()->subDays($days - 1)->toDateString();
        $rows = DB::table('platform_usage_days')->where('day', '>=', $from)
            ->selectRaw('route_name, method, sum(hits) as hits, count(distinct user_id) as users, count(distinct day) as active_days, max(day) as last_day')
            ->groupBy('route_name', 'method')->get();
        $roles = DB::table('platform_usage_days')->where('day', '>=', $from)->select('route_name', 'method', 'role')->distinct()->get()
            ->groupBy(fn ($row) => $row->route_name.'|'.$row->method)->map(fn (Collection $group) => $group->pluck('role')->filter()->unique()->sort()->values()->all());
        $routes = $this->routes();

        $used = $rows->map(fn ($row) => [
            'route' => $row->route_name,
            'method' => $row->method,
            'uri' => $routes->get($row->route_name)?->uri(),
            'module' => $this->module($routes->get($row->route_name)?->uri() ?? $row->route_name),
            'kind' => $row->method === 'GET' ? 'screen' : 'action',
            'hits' => (int) $row->hits,
            'users' => (int) $row->users,
            'activeDays' => (int) $row->active_days,
            'lastDay' => (string) $row->last_day,
            'roles' => $roles->get($row->route_name.'|'.$row->method, []),
        ])->sortByDesc('hits')->values();

        $usedNames = $used->pluck('route')->flip();
        $unused = $routes->reject(fn (Route $route, string $name) => $usedNames->has($name))
            ->map(fn (Route $route, string $name) => [
                'route' => $name,
                'uri' => $route->uri(),
                'module' => $this->module($route->uri()),
                'kind' => in_array('GET', $route->methods(), true) ? 'screen' : 'action',
            ])->sortBy(['module', 'uri'])->values();

        $modules = $used->groupBy('module')->map(fn (Collection $group, string $module) => [
            'module' => $module,
            'hits' => $group->sum('hits'),
            'screensUsed' => $group->where('kind', 'screen')->pluck('route')->unique()->count(),
            'actionsUsed' => $group->where('kind', 'action')->pluck('route')->unique()->count(),
            'unused' => $unused->where('module', $module)->count(),
        ])->merge($unused->groupBy('module')->reject(fn ($group, $module) => $used->contains('module', $module))
            ->map(fn (Collection $group, string $module) => ['module' => $module, 'hits' => 0, 'screensUsed' => 0, 'actionsUsed' => 0, 'unused' => $group->count()]))
            ->sortByDesc('hits')->values();

        return [
            'since' => DB::table('platform_usage_days')->min('day'),
            'until' => now()->toDateString(),
            'days' => $days,
            'routes' => $used->all(),
            'unused' => $unused->all(),
            'modules' => $modules->all(),
        ];
    }

    /** @return Collection<string, Route> named, authenticated web screens and actions */
    private function routes(): Collection
    {
        return collect($this->router->getRoutes()->getRoutes())
            ->filter(fn (Route $route) => $route->getName() && in_array('auth', $route->gatherMiddleware(), true))
            ->reject(fn (Route $route) => Str::startsWith($route->getName(), self::IGNORED_PREFIXES) || Str::startsWith($route->getName(), config('usage.excluded_prefixes', [])))
            ->keyBy(fn (Route $route) => $route->getName());
    }

    private function module(string $uri): string
    {
        return Str::before(ltrim($uri, '/'), '/') ?: 'inicio';
    }
}
