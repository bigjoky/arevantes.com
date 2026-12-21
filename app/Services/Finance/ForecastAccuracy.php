<?php

namespace App\Services\Finance;

use App\Models\FinancialForecastItem;
use Illuminate\Support\Collection;

/** How close settled forecasts came to their original amount and date. */
class ForecastAccuracy
{
    /** @param Collection<int, FinancialForecastItem> $items */
    public function build(Collection $items): array
    {
        if ($items->isEmpty()) {
            return [
                'settledCount' => 0,
                'plannedTotal' => 0,
                'actualTotal' => 0,
                'amountVariance' => 0,
                'meanAbsolutePercentageError' => null,
                'averageDaysVariance' => null,
            ];
        }

        $plannedTotal = (float) $items->sum(fn (FinancialForecastItem $item) => (float) ($item->baseline_amount ?? $item->amount));
        $actualTotal = (float) $items->sum(fn (FinancialForecastItem $item) => (float) $item->actual_amount);
        $percentageErrors = $items->map(function (FinancialForecastItem $item) {
            $baseline = (float) ($item->baseline_amount ?? $item->amount);

            return $baseline > 0 ? abs((float) $item->actual_amount - $baseline) / $baseline * 100 : null;
        })->filter(fn (?float $value) => $value !== null);
        $dayVariances = $items->map(fn (FinancialForecastItem $item) => ($item->baseline_due_on ?? $item->due_on)->diffInDays($item->settled_on, false));

        return [
            'settledCount' => $items->count(),
            'plannedTotal' => round($plannedTotal, 2),
            'actualTotal' => round($actualTotal, 2),
            'amountVariance' => round($actualTotal - $plannedTotal, 2),
            'meanAbsolutePercentageError' => $percentageErrors->isEmpty() ? null : round((float) $percentageErrors->average(), 1),
            'averageDaysVariance' => round((float) $dayVariances->average(), 1),
        ];
    }
}
