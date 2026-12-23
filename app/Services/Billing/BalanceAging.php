<?php

namespace App\Services\Billing;

use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * Open balances by days overdue, from the same documents as Cobros y pagos › Pendientes,
 * so both tabs add up to the same amount.
 */
class BalanceAging
{
    public const BUCKETS = ['current', 'days_1_30', 'days_31_60', 'days_61_90', 'over_90', 'undated'];

    public function __construct(private BillingWorkspace $workspace) {}

    /** @return array{buckets: array<string, string>, total: string, review: int} */
    public function build(string $side, ?string $asOf = null, ?BillingWorkspace $workspace = null): array
    {
        $workspace ??= $this->workspace;
        $reference = CarbonImmutable::parse($asOf ?? today()->toDateString())->startOfDay();
        $buckets = array_fill_keys(self::BUCKETS, BigDecimal::zero());
        $total = BigDecimal::zero();
        $rows = $side === 'suppliers' ? $workspace->payables($asOf) : $workspace->invoices($side, $asOf);
        $review = (clone $rows)->where('balance_review_required', 1)->count();

        foreach ($rows->where('balance', '>', 0)->get(['due_date', 'balance']) as $row) {
            $amount = BillingWorkspace::decimal($row->balance);
            $key = $this->bucket($row->due_date, $reference);
            $buckets[$key] = $buckets[$key]->plus($amount);
            $total = $total->plus($amount);
        }

        return ['buckets' => array_map(BillingWorkspace::decimal(...), $buckets), 'total' => BillingWorkspace::decimal($total), 'review' => $review];
    }

    private function bucket(?string $dueDate, CarbonImmutable $reference): string
    {
        if (! $dueDate) {
            return 'undated';
        }
        $days = (int) CarbonImmutable::parse($dueDate)->startOfDay()->diffInDays($reference, false);

        return match (true) {
            $days <= 0 => 'current',
            $days <= 30 => 'days_1_30',
            $days <= 60 => 'days_31_60',
            $days <= 90 => 'days_61_90',
            default => 'over_90',
        };
    }
}
