<?php

namespace App\Services\EconomicReview;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CaseStatistics
{
    public function filters(Request $r): array
    {
        return $r->validate(['from' => 'nullable|date', 'to' => 'nullable|date|after_or_equal:from', 'status' => ['nullable', Rule::in([...array_keys(CaseWorkflow::STATES), 'attention'])], 'kind' => ['nullable', Rule::in(array_keys(CaseWorkflow::KINDS))], 'installation_id' => 'nullable|integer|exists:installations,id', 'responsible_id' => 'nullable|integer|exists:users,id', 'age_band' => ['nullable', Rule::in(['0-30', '31-90', '91+'])]]);
    }

    public function query(array $f)
    {
        return app(CaseWorkflow::class)->visible()->when($f['from'] ?? null, fn ($q, $v) => $q->whereDate('opened_at', '>=', $v))->when($f['to'] ?? null, fn ($q, $v) => $q->whereDate('opened_at', '<=', $v))->when($f['kind'] ?? null, fn ($q, $v) => $q->where('kind', $v))->when($f['installation_id'] ?? null, fn ($q, $v) => $q->whereHas('movements', fn ($q) => $q->where('economic_reviews.installation_id', $v)))->when($f['age_band'] ?? null, function ($q, $band) {
            [$min,$max] = match ($band) {
                '0-30' => [0, 30],'31-90' => [31, 90],default => [91, null]
            };
            $q->where('opened_at', '<=', now()->subDays($min));
            if ($max !== null) {
                $q->where('opened_at', '>', now()->subDays($max + 1));
            }
        })->when($f['responsible_id'] ?? null, fn ($q, $v) => $q->where('responsible_id', $v))->when(($f['status'] ?? null) && $f['status'] !== 'attention', fn ($q) => $q->where('status', $f['status']));
    }

    public function build(array $f): array
    {
        $flow = app(CaseWorkflow::class);
        $cases = $this->query($f)->with(['movements', 'responsible:id,name'])->get();
        $valid = $cases->filter(fn ($c) => $flow->accredited($c));
        $pending = $cases->reject(fn ($c) => $c->status === 'closed_no_adjustment' || $valid->contains('id', $c->id));
        $selectedMovements = fn ($c) => $c->movements->when($f['installation_id'] ?? null, fn ($rows, $id) => $rows->where('installation_id', (int) $id));
        $pendingIds = $pending->flatMap(fn ($c) => $selectedMovements($c)->pluck('id'))->unique();
        $regularIds = $valid->flatMap(fn ($c) => $selectedMovements($c)->pluck('id'))->unique()->diff($pendingIds);
        $all = $cases->flatMap(fn ($c) => $selectedMovements($c))->unique('id');
        $counts = [];
        foreach (CaseWorkflow::STATES as $key => $label) {
            $counts[$key] = $cases->where('status', $key)->count();
        }

        return ['counts' => $counts, 'open_amount' => round($all->whereIn('id', $pendingIds)->sum('amount'), 2), 'accredited_amount' => round($all->whereIn('id', $regularIds)->sum('amount'), 2), 'open_movements' => $pendingIds->count(), 'stale_closures' => $cases->where('status', 'regularized')->count() - $valid->count(), 'oldest_days' => $pending->isEmpty() ? 0 : (int) $pending->min('opened_at')->diffInDays(now()), 'age_bands' => collect(['0-30' => [0, 30], '31-90' => [31, 90], '91+' => [91, PHP_INT_MAX]])->map(fn ($range) => $pending->filter(fn ($c) => ($days = (int) $c->opened_at->diffInDays(now())) >= $range[0] && $days <= $range[1])->count()), 'monthly' => $cases->groupBy(fn ($c) => $c->opened_at->format('Y-m'))->map(fn ($g, $month) => ['month' => $month, 'opened' => $g->count(), 'regularized' => $g->filter(fn ($c) => $valid->contains('id', $c->id))->count()])->sortKeys()->values(), 'kinds' => $cases->groupBy('kind')->map->count(), 'installations' => $pending->flatMap(fn ($c) => $selectedMovements($c))->unique('id')->groupBy('installation_id')->map(fn ($g, $id) => ['id' => $id, 'count' => $g->count(), 'amount' => $g->sum('amount')])->sortByDesc('amount')->values(), 'attention' => $pending->sortBy('opened_at')->take(8)->map(fn ($c) => ['id' => $c->id, 'reference' => $c->reference, 'status' => $c->status, 'responsible' => $c->responsible?->name])->values()];
    }
}
