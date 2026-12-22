<?php

namespace App\Services\Tax;

use App\Models\AccountingPeriod;
use App\Models\FiscalYear;
use App\Models\TaxReturn;
use App\Services\Accounting\AccountingPeriodManager;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

/**
 * Shared rules for reviewed received invoices; callers hold the source fiscal-year lock.
 *
 * LIVA art. 99: the deduction is exercised in the period in which the invoice is
 * received/registered or in a later one, which may belong to a later supported
 * fiscal year (e.g. a December 2026 invoice received in January 2027). Earlier
 * periods are never accepted.
 */
class FiscalDeductionPeriod
{
    public function explicit(mixed $review): bool
    {
        return $review && $review->registered_on
            && $this->supports((int) $review->deduction_year, (int) $review->deduction_quarter)
            && $this->index((int) $review->registered_on->year, (int) $review->registered_on->quarter)
                <= $this->index((int) $review->deduction_year, (int) $review->deduction_quarter);
    }

    public function validate(CarbonInterface $invoiceDate, array $data): array
    {
        if (! filled($data['registered_on'] ?? null) || ! isset($data['deduction_year'], $data['deduction_quarter'])) {
            $this->fail('Confirm the registration date and deduction period before reviewing.');
        }
        $registered = CarbonImmutable::parse($data['registered_on']);
        $year = (int) $data['deduction_year'];
        $quarter = (int) $data['deduction_quarter'];
        if (! $this->supports($year, $quarter)
            || $registered->lt($invoiceDate->copy()->startOfDay())
            || $registered->startOfDay()->gt(today())
            || $this->index($year, $quarter) < $this->index($registered->year, $registered->quarter)) {
            $this->fail('Only supported deduction periods on or after registration are available.');
        }

        return ['registered_on' => $registered->toDateString(), 'deduction_year' => $year, 'deduction_quarter' => $quarter];
    }

    /**
     * Locks the fiscal year holding the deduction quarter when it differs from the
     * already locked source year. Lock order stays ascending: the deduction period
     * is never earlier than the invoice date.
     */
    public function lockTargetYear(?array $period, FiscalYear $source): void
    {
        if (! $period) {
            return;
        }
        [$start, $end] = $this->bounds($period);
        if ($source->starts_on->toDateString() <= $start->toDateString() && $source->ends_on->toDateString() >= $end->toDateString()) {
            return;
        }
        $target = FiscalYear::whereKeyNot($source->id)->whereDate('starts_on', '<=', $start)
            ->whereDate('ends_on', '>=', $end)->orderBy('starts_on')->lockForUpdate()->first();
        if (! $target || $target->status !== 'open') {
            $this->fail('The deduction period must belong to an open fiscal year.');
        }
    }

    public function supports(int $year, int $quarter): bool
    {
        // Years with an official 303 design in Model303Design, plus 2027 for deductions deferred from 2026.
        return in_array($year, [2024, 2025, 2026, 2027], true) && in_array($quarter, [1, 2, 3, 4], true);
    }

    public function stored(mixed $review): ?array
    {
        return $review?->deduction_year && $review?->deduction_quarter ? [
            'registered_on' => $review->registered_on?->toDateString(),
            'deduction_year' => $review->deduction_year, 'deduction_quarter' => $review->deduction_quarter,
        ] : null;
    }

    public function protectionIssues(?array $period): array
    {
        if (! $period) {
            return [];
        }
        [$start, $end] = $this->bounds($period);
        $registered = $period['registered_on'] ? CarbonImmutable::parse($period['registered_on']) : null;
        if (FiscalYear::whereDate('starts_on', '<=', $start)->whereDate('ends_on', '>=', $end)->where('status', '!=', 'open')->exists()
            || AccountingPeriod::where('year', $period['deduction_year'])->whereBetween('month', [$start->month, $end->month])->where('status', 'closed')->exists()
            || ($registered && AccountingPeriod::where('year', $registered->year)->where('month', $registered->month)->where('status', 'closed')->exists())
            || TaxReturn::where('tax_type', 'vat')->whereIn('status', ['prepared', 'filed'])
                ->whereDate('period_from', '<=', $end)->whereDate('period_to', '>=', $start)->exists()) {
            return ['The previous or selected deduction period is protected.'];
        }

        return [];
    }

    public function assertOpen(?array $period): void
    {
        if (! $period) {
            return;
        }
        if ($period['registered_on']) {
            app(AccountingPeriodManager::class)->assertOpen($period['registered_on']);
        }
        if ($this->protectionIssues($period) !== []) {
            $this->fail('The previous or selected deduction period is protected.');
        }
    }

    private function index(int $year, int $quarter): int
    {
        return $year * 4 + $quarter;
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function bounds(array $period): array
    {
        $start = CarbonImmutable::create((int) $period['deduction_year'], ((int) $period['deduction_quarter'] - 1) * 3 + 1, 1)->startOfDay();

        return [$start, $start->endOfQuarter()];
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['operation_class' => __($message)]);
    }
}
