<?php

namespace App\Services\EconomicReview;

use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;

class ReviewDashboard
{
    public function render($query, array $filters, array $options)
    {
        $review = new DocumentReview;
        $all = (clone $query)->orderByDesc('id')->get();
        $review->prime($all);
        $checks = $all->mapWithKeys(fn ($m) => [$m->id => $review->inspect($m)]);
        $active = $all->where('status', '!=', 'discarded');
        $commissionService = new CommissionReview;
        $commissions = $active->where('economic_nature', 'commercial_commission')->mapWithKeys(fn ($m) => [$m->id => $commissionService->inspect($m->attributesToArray())]);
        $advanced = (new AdvancedStatistics)->build($active, $checks, $commissions);
        $pending = $active->filter(fn ($m) => ! $checks[$m->id]['regularization']);
        $duplicateKeys = $active->groupBy(fn ($m) => $m->type.'|'.$m->effective_date->format('Y-m-d').'|'.$m->amount)->filter(fn ($g) => $g->count() > 1)->keys();
        $matches = function ($m, string $bucket) use ($checks, $duplicateKeys, $commissions) {
            $c = $checks[$m->id];

            return match ($bucket) {
                'documentation' => ! $c['documentation'],'reconciliation' => ! $c['reconciliation'],
                'discrepancy' => $c['discrepancy'],'duplicates' => $duplicateKeys->contains($m->type.'|'.$m->effective_date->format('Y-m-d').'|'.$m->amount),
                'accounting' => ! $c['accounting'] && ($m->needs_correction || $m->status === 'accounting'),
                'posted_reference' => ($c['document']['official_posted'] ?? false),
                'unposted_reference' => ! ($c['document']['official_posted'] ?? false),
                'commission_pending' => $m->economic_nature === 'commercial_commission' && ! $c['regularization'],
                'commission_documented' => $m->economic_nature === 'commercial_commission' && $c['documentation'],
                'commission_differences' => isset($commissions[$m->id]) && $commissions[$m->id]['difference'] !== null && abs($commissions[$m->id]['difference']) >= 0.01,
                'commission_unreconciled' => $m->economic_nature === 'commercial_commission' && ! $c['reconciliation'],
                'pending' => ! $c['regularization'],
                'regularized','accredited' => $c['regularization'],'documented' => $c['documentation'],'reconciled' => $c['reconciliation'],'reviewed' => $c['accounting'],default => true
            };
        };
        $counts = [];
        foreach (['documentation', 'reconciliation', 'reconciled', 'discrepancy', 'duplicates', 'accounting', 'regularized'] as $b) {
            $counts[$b] = $active->filter(fn ($m) => $matches($m, $b))->count();
        }
        $stages = [];
        foreach (['registered' => 'Operación registrada', 'documented' => 'Documentación comprobada', 'reconciled' => 'Conciliación verificada', 'reviewed' => 'Revisión contable/fiscal', 'accredited' => 'Regularización acreditada'] as $key => $label) {
            $n = $active->filter(fn ($m) => $matches($m, $key))->count();
            $stages[] = ['key' => $key, 'label' => $label, 'count' => $n, 'total' => $active->count(), 'percent' => $active->count() ? round(100 * $n / $active->count(), 1) : 0];
        }
        $aggregate = (clone $query)->reorder()->where('status', '!=', 'discarded');
        $totals = "SUM(CASE WHEN type = 'in' THEN amount ELSE 0 END) AS incoming, SUM(CASE WHEN type = 'out' THEN amount ELSE 0 END) AS outgoing";
        $month = 'substr(CAST(effective_date AS TEXT),1,7)';
        $monthly = (clone $aggregate)->selectRaw("$month AS month, $totals")->groupByRaw($month)->orderBy('month')->get();
        $methods = (clone $aggregate)->selectRaw("method AS key, COUNT(*) AS count, $totals")->groupBy('method')->get();
        $states = (clone $aggregate)->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');

        $durations = $active->filter(fn ($m) => $checks[$m->id]['reconciliation'])->map(fn ($m) => max(0, $m->created_at->diffInHours(Carbon::parse($checks[$m->id]['evidence']['reconciliation']['at'])) / 24));
        $rows = empty($filters['bucket']) ? $all : $active->filter(fn ($m) => $matches($m, $filters['bucket']));
        $page = max(1, (int) request('page', 1));
        $paginator = new LengthAwarePaginator($rows->forPage($page, 30)->values(), $rows->count(), 30, $page, ['path' => request()->url(), 'query' => request()->query()]);

        return Inertia::render('economic-review/index', [...$options, 'cases' => Schema::hasTable('economic_review_cases') ? app(CaseStatistics::class)->build(array_intersect_key($filters, array_flip(['from', 'to', 'installation_id']))) : null, 'filters' => $filters, 'advanced' => $advanced, 'rows' => $paginator, 'summary' => [
            'incoming' => $active->where('type', 'in')->sum('amount'), 'outgoing' => $active->where('type', 'out')->sum('amount'), 'pending' => $pending->sum('amount'), 'count' => $pending->count(), 'regularized' => $active->filter(fn ($m) => $checks[$m->id]['regularization'])->sum('amount')],
            'dashboard' => ['counts' => $counts, 'stages' => $stages, 'monthly' => $monthly, 'methods' => $methods, 'states' => $states, 'oldestDays' => $pending->isEmpty() ? 0 : (int) $pending->min('created_at')->diffInDays(now()), 'averageDays' => $durations->isEmpty() ? null : round($durations->avg(), 1), 'reconciliationSample' => $durations->count(), 'installations' => $pending->groupBy('installation_id')->map(fn ($g, $id) => ['id' => $id, 'count' => $g->count(), 'amount' => $g->sum('amount')])->sortByDesc('count')->take(5)->values()]]);
    }
}
