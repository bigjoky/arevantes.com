<?php

namespace App\Http\Controllers;

use App\Models\CrmActivity;
use App\Models\Installation;
use App\Models\MonitoringReading;
use App\Models\Opportunity;
use App\Models\Person;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Show the dashboard.
     */
    public function __invoke(): Response
    {
        $user = request()->user();
        $installations = null;
        $attention = null;
        $agendaQuery = $this->agendaQuery($user);
        $getInstallations = function () use (&$installations, $user): Collection {
            return $installations ??= $this->installationData($user);
        };
        $getAttention = function () use (&$attention, $getInstallations): Collection {
            return $attention ??= $this->attentionItems($getInstallations());
        };

        return Inertia::render('dashboard', [
            'installations' => fn () => $getInstallations(),
            'dashboardSummary' => fn () => $this->dashboardSummary(
                $getInstallations(),
                $getAttention(),
                $agendaQuery,
                $user,
            ),
            'roleFocus' => fn () => $this->roleFocus($user),
            'production' => fn () => $this->productionTrend($user),
            'attention' => fn () => $getAttention()->take(6)->values(),
            'agenda' => fn () => $this->agendaItems($agendaQuery),
            'dashboardMeta' => [
                'generated_at' => now()->toIso8601String(),
                'refresh_seconds' => 60,
            ],
        ]);
    }

    /** @return Collection<int, array<string, mixed>> */
    private function installationData(User $user): Collection
    {
        return $this->scopeInstallations(Installation::query(), $user)
            ->with('customer:id,first_name,last_name,company_name')
            ->latest()
            ->get()
            ->map(function (Installation $installation) {
                $monitoring = $this->monitoringSummary($installation);

                return [
                    'id' => $installation->id,
                    'person_id' => $installation->person_id,
                    'customer_name' => $installation->customer
                        ? trim($installation->customer->first_name.' '.($installation->customer->last_name ?? ''))
                        : null,
                    'customer_company' => $installation->customer?->company_name,
                    'service_type' => $installation->service_type,
                    'monitoring' => $monitoring,
                    'status' => $installation->status,
                    'project_reference' => $installation->project_reference,
                    'site_name' => $installation->site_name,
                    'site_city' => $installation->site_city,
                    'site_locality' => $installation->site_locality,
                    'site_province_state' => $installation->site_province_state,
                    'site_postal_code' => $installation->site_postal_code,
                    'site_country' => $installation->site_country,
                    'site_latitude' => $installation->site_latitude,
                    'site_longitude' => $installation->site_longitude,
                    'scheduled_date' => $installation->scheduled_date?->toDateString(),
                    'system_power_kw' => $installation->system_power_kw,
                    'charger_power_kw' => $installation->charger_power_kw,
                ];
            });
    }

    /** @return array<string, int|float> */
    private function dashboardSummary(
        Collection $installations,
        Collection $attention,
        Builder $agendaQuery,
        User $user,
    ): array {
        return [
            'customers' => $user->hasRole('technician')
                ? $installations->pluck('person_id')->filter()->unique()->count()
                : Person::where('category', 'customer')->count(),
            'total' => $installations->count(),
            'active' => $installations->whereNotIn('status', ['completed', 'cancelled'])->count(),
            'attention' => $attention->count(),
            'due_today' => (clone $agendaQuery)
                ->where(fn ($query) => $query->whereDate('starts_at', today())->orWhereDate('due_at', today()))
                ->count(),
            'overdue' => (clone $agendaQuery)->whereNotNull('due_at')->where('due_at', '<', today())->count(),
            'current_power_kw' => round($installations->sum(
                fn (array $installation) => (float) ($installation['monitoring']['current_power_kw'] ?? 0)
            ), 2),
            'today_energy_kwh' => round($installations->sum(
                fn (array $installation) => (float) ($installation['monitoring']['today_energy_kwh'] ?? 0)
            ), 2),
            'mapped' => $installations->filter(fn (array $installation) => filled($installation['site_latitude']) && filled($installation['site_longitude']))->count(),
        ];
    }

    private function scopeInstallations(Builder $query, User $user): Builder
    {
        if (! $user->hasRole('technician')) {
            return $query;
        }

        return $query->where(function (Builder $query) use ($user) {
            $query
                ->where('technician_user_id', $user->id)
                ->orWhereHas('workOrders', fn (Builder $workOrders) => $workOrders
                    ->where('assigned_user_id', $user->id)
                    ->whereNotIn('status', ['completed', 'cancelled']));
        });
    }

    private function agendaQuery(User $user): Builder
    {
        return CrmActivity::query()
            ->with(['installation:id,project_reference,site_name', 'assignedUser:id,name'])
            ->whereIn('status', ['pending', 'in_progress'])
            ->where(fn ($query) => $query->whereNull('assigned_user_id')->orWhere('assigned_user_id', $user->id));
    }

    /** @return Collection<int, array<string, mixed>> */
    private function agendaItems(Builder $agendaQuery): Collection
    {
        return (clone $agendaQuery)
            ->where(function ($query) {
                $query
                    ->whereBetween('starts_at', [now()->startOfDay(), now()->addDays(7)->endOfDay()])
                    ->orWhere(fn ($due) => $due->whereNotNull('due_at')->where('due_at', '<=', now()->addDays(7)->endOfDay()));
            })
            ->orderByRaw('coalesce(starts_at, due_at)')
            ->limit(8)
            ->get()
            ->map(fn (CrmActivity $activity) => [
                'id' => $activity->id,
                'type' => $activity->type,
                'title' => $activity->title,
                'priority' => $activity->priority,
                'when' => ($activity->starts_at ?? $activity->due_at)?->toIso8601String(),
                'is_overdue' => $activity->due_at?->isPast() && ! $activity->due_at?->isToday(),
                'installation' => $activity->installation?->project_reference ?? $activity->installation?->site_name,
                'href' => $activity->installation_id
                    ? '/installations/'.$activity->installation_id
                    : '/operations?focus='.$activity->id,
            ]);
    }

    /** @return array<string, mixed> */
    private function productionTrend(User $user): array
    {
        $dailyEnergy = MonitoringReading::query()
            ->when($user->hasRole('technician'), fn (Builder $query) => $query
                ->whereHas('installation', fn (Builder $installations) => $this->scopeInstallations($installations, $user)))
            ->whereNotNull('today_energy_kwh')
            ->where('recorded_at', '>=', today()->subDays(13)->startOfDay())
            ->selectRaw('date(recorded_at) as reading_date, installation_id, max(today_energy_kwh) as energy_kwh')
            ->groupBy('reading_date', 'installation_id')
            ->get()
            ->groupBy('reading_date')
            ->map(fn (Collection $readings) => round($readings->sum(
                fn (MonitoringReading $reading) => (float) $reading->energy_kwh
            ), 2));

        $points = collect(range(6, 0))
            ->map(function (int $daysAgo) use ($dailyEnergy) {
                $date = today()->subDays($daysAgo)->toDateString();

                return [
                    'date' => $date,
                    'energy_kwh' => (float) ($dailyEnergy->get($date) ?? 0),
                ];
            });
        $previousTotal = collect(range(13, 7))->sum(
            fn (int $daysAgo) => (float) ($dailyEnergy->get(today()->subDays($daysAgo)->toDateString()) ?? 0)
        );
        $currentTotal = round($points->sum('energy_kwh'), 2);
        $bestDay = $points->sortByDesc('energy_kwh')->first();
        $hasData = $points->contains(function (array $point) use ($dailyEnergy) {
            return $dailyEnergy->has($point['date']);
        });

        return [
            'points' => $points->values(),
            'has_data' => $hasData,
            'total_kwh' => $currentTotal,
            'daily_average_kwh' => round($currentTotal / 7, 2),
            'change_percent' => $previousTotal > 0
                ? round(($currentTotal - $previousTotal) / $previousTotal * 100, 1)
                : null,
            'best_day' => $hasData ? $bestDay['date'] : null,
            'best_day_kwh' => $hasData ? $bestDay['energy_kwh'] : 0,
        ];
    }

    /** @return array<string, mixed> */
    private function roleFocus(User $user): array
    {
        if ($user->hasRole('technician')) {
            $orders = WorkOrder::query()
                ->where('assigned_user_id', $user->id)
                ->whereNotIn('status', ['completed', 'cancelled']);

            return [
                'eyebrow' => __('Personal workspace'),
                'title' => __('My workday'),
                'description' => __('Your assigned work orders and today’s workload.'),
                'metrics' => [
                    $this->focusMetric(__('Active work orders'), (clone $orders)->count(), __('Assigned to you'), '/work-orders'),
                    $this->focusMetric(__('Scheduled today'), (clone $orders)->whereDate('scheduled_start', today())->count(), __('Today’s route'), '/work-orders'),
                    $this->focusMetric(__('In progress'), (clone $orders)->where('status', 'in_progress')->count(), __('Currently open'), '/work-orders'),
                    $this->focusMetric(__('Unscheduled'), (clone $orders)->whereNull('scheduled_start')->count(), __('Needs planning'), '/work-orders', 'warning'),
                ],
                'actions' => [
                    ['label' => __('Open work orders'), 'href' => '/work-orders'],
                    ['label' => __('View planning'), 'href' => '/operations'],
                ],
            ];
        }

        $opportunities = Opportunity::query()->whereNotIn('stage', ['won', 'lost']);
        if ($user->hasRole('commercial')) {
            $opportunities->where(fn ($query) => $query->whereNull('owner_user_id')->orWhere('owner_user_id', $user->id));
        }
        $pipeline = (clone $opportunities)->get(['estimated_value', 'probability', 'expected_close_on']);

        $orders = WorkOrder::query()->whereNotIn('status', ['completed', 'cancelled']);

        return [
            'eyebrow' => $user->hasRole('commercial') ? __('Personal workspace') : __('Company overview'),
            'title' => $user->hasRole('commercial') ? __('Commercial pulse') : __('Business pulse'),
            'description' => $user->hasRole('commercial')
                ? __('Your portfolio and unassigned opportunities.')
                : __('Sales pipeline and operational capacity at a glance.'),
            'metrics' => [
                $this->focusMetric(__('Open opportunities'), $pipeline->count(), __('Active pipeline'), '/opportunities'),
                $this->focusMetric(__('Pipeline value'), round((float) $pipeline->sum('estimated_value'), 2), __('Before probability'), '/opportunities', 'default', 'currency'),
                $this->focusMetric(__('Weighted forecast'), round((float) $pipeline->sum(
                    fn (Opportunity $opportunity) => (float) $opportunity->estimated_value * $opportunity->probability / 100
                ), 2), __('Probability adjusted'), '/opportunities', 'success', 'currency'),
                $user->hasRole('commercial')
                    ? $this->focusMetric(__('Overdue closes'), $pipeline->filter(fn (Opportunity $opportunity) => $opportunity->expected_close_on?->isPast())->count(), __('Needs follow-up'), '/opportunities', 'warning')
                    : $this->focusMetric(__('Unscheduled orders'), (clone $orders)->whereNull('scheduled_start')->count(), __('Needs planning'), '/work-orders', 'warning'),
            ],
            'actions' => [
                ['label' => __('Open opportunities'), 'href' => '/opportunities'],
                ['label' => __('View work planning'), 'href' => '/work-orders'],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function focusMetric(
        string $label,
        int|float $value,
        string $detail,
        string $href,
        string $tone = 'default',
        string $format = 'number',
    ): array {
        return compact('label', 'value', 'detail', 'href', 'tone', 'format');
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $installations
     * @return Collection<int, array<string, mixed>>
     */
    private function attentionItems(Collection $installations): Collection
    {
        return $installations
            ->filter(function (array $installation) {
                $monitoring = $installation['monitoring'];

                return $monitoring
                    && (in_array($monitoring['status'], ['fault', 'disconnected'], true) || $monitoring['is_stale']);
            })
            ->sortByDesc(fn (array $installation) => $installation['monitoring']['status'] === 'fault')
            ->map(function (array $installation) {
                $monitoring = $installation['monitoring'];
                $label = $installation['project_reference']
                    ?: $installation['site_name']
                    ?: $installation['customer_company']
                    ?: $installation['customer_name']
                    ?: __('Installation #:id', ['id' => $installation['id']]);

                return [
                    'id' => $installation['id'],
                    'title' => $label,
                    'reason' => $monitoring['is_stale'] && $monitoring['status'] === 'healthy'
                        ? __('Monitoring data is out of date.')
                        : $monitoring['message'],
                    'provider' => $monitoring['provider'],
                    'status' => $monitoring['is_stale'] && $monitoring['status'] === 'healthy'
                        ? 'stale'
                        : $monitoring['status'],
                    'synced_at' => $monitoring['synced_at'],
                    'href' => '/installations/'.$installation['id'],
                ];
            })
            ->values();
    }

    /** @return array<string, mixed>|null */
    private function monitoringSummary(Installation $installation): ?array
    {
        $provider = filled($installation->huawei_station_code)
            ? 'huawei'
            : (filled($installation->deye_station_id) ? 'deye' : null);
        if (! $provider) {
            return null;
        }

        $status = $provider === 'huawei' ? $installation->huawei_status : $installation->deye_status;
        $providerMessage = $provider === 'huawei' ? $installation->huawei_status_message : $installation->deye_status_message;
        $syncedAt = $provider === 'huawei' ? $installation->huawei_synced_at : $installation->deye_synced_at;

        return [
            'provider' => $provider,
            'station_name' => $provider === 'huawei' ? $installation->huawei_station_name : $installation->deye_station_name,
            'status' => $status,
            'current_power_kw' => $provider === 'huawei' ? $installation->huawei_current_power_kw : $installation->deye_current_power_kw,
            'today_energy_kwh' => $provider === 'huawei' ? $installation->huawei_today_energy_kwh : $installation->deye_today_energy_kwh,
            'message' => match ($status) {
                'healthy' => __('Operating normally.'),
                'disconnected' => __('Monitoring is disconnected.'),
                'fault' => $providerMessage ?: __('Monitoring reports an active fault.'),
                default => __('Waiting for monitoring data.'),
            },
            'synced_at' => $syncedAt?->toIso8601String(),
            'is_stale' => $syncedAt?->lt(now()->subHours(2)) ?? true,
        ];
    }
}
