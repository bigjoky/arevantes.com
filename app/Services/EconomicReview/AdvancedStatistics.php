<?php

namespace App\Services\EconomicReview;

class AdvancedStatistics
{
    public function build($active, $checks, $commissions): array
    {
        $group = function ($rows, $field) use ($checks) {
            return $rows->groupBy(fn ($m) => (string) ($m->$field ?? ($field === 'economic_nature' ? 'unclassified' : '0')))->map(fn ($g, $key) => ['key' => (string) $key, 'count' => $g->count(), 'incoming' => $g->where('type', 'in')->sum('amount'), 'outgoing' => $g->where('type', 'out')->sum('amount'), 'pending' => $g->filter(fn ($m) => ! $checks[$m->id]['regularization'])->sum('amount'), 'reconciled' => $g->filter(fn ($m) => $checks[$m->id]['reconciliation'])->count()])->values();
        };
        $commissionRows = $active->where('economic_nature', 'commercial_commission');
        $commissionPending = $commissionRows->filter(fn ($m) => ! $checks[$m->id]['regularization']);
        $age = [];
        foreach (['0-30' => [0, 30], '31-90' => [31, 90], '91+' => [91, PHP_INT_MAX]] as $key => [$min,$max]) {
            $g = $active->filter(fn ($m) => ! $checks[$m->id]['regularization'] && ($days = (int) $m->created_at->copy()->startOfDay()->diffInDays(now()->startOfDay())) >= $min && $days <= $max);
            $age[] = ['key' => $key, 'count' => $g->count(), 'amount' => $g->sum('amount')];
        }

        return ['accounting' => collect(['posted_reference' => true, 'unposted_reference' => false])->map(fn ($posted, $key) => ['key' => $key, 'count' => $active->filter(fn ($m) => (bool) ($checks[$m->id]['document']['official_posted'] ?? false) === $posted)->count(), 'amount' => $active->filter(fn ($m) => (bool) ($checks[$m->id]['document']['official_posted'] ?? false) === $posted)->sum('amount')])->values(), 'nature' => $group($active, 'economic_nature'), 'installations' => $group($active, 'installation_id'), 'thirdParties' => $group($active, 'third_party'), 'age' => $age, 'commission' => ['count' => $commissionRows->count(), 'amount' => $commissionRows->sum('amount'), 'pendingCount' => $commissionPending->count(), 'pendingAmount' => $commissionPending->sum('amount'), 'documented' => $commissionRows->filter(fn ($m) => $checks[$m->id]['documentation'])->count(), 'differences' => $commissionRows->filter(fn ($m) => ($commissions[$m->id]['difference'] ?? null) !== null && abs($commissions[$m->id]['difference']) >= 0.01)->count(), 'unreconciled' => $commissionRows->filter(fn ($m) => ! $checks[$m->id]['reconciliation'])->count(), 'byCommercial' => $group($commissionRows, 'commercial_user_id'), 'byInstallation' => $group($commissionRows, 'installation_id')]];
    }
}
