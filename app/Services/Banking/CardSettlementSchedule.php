<?php

namespace App\Services\Banking;

use App\Models\BankFinancialProduct;
use Carbon\CarbonImmutable;

class CardSettlementSchedule
{
    /** @return array{closingOn: CarbonImmutable, paymentOn: CarbonImmutable} */
    public function next(BankFinancialProduct $creditPool, ?CarbonImmutable $asOf = null): array
    {
        $asOf ??= CarbonImmutable::today();
        $closingDay = $creditPool->billing_day ?? 31;
        $paymentDay = $creditPool->payment_day ?? 5;
        $closingOn = $this->dayInMonth($asOf, $closingDay);

        if ($asOf->isAfter($closingOn)) {
            $closingOn = $this->dayInMonth($asOf->addMonthNoOverflow(), $closingDay);
        }

        $paymentMonth = $closingOn->addMonthNoOverflow()->startOfMonth();

        return [
            'closingOn' => $closingOn,
            'paymentOn' => $this->dayInMonth($paymentMonth, $paymentDay),
        ];
    }

    /** A charge due on a holiday may be booked a little before its day. */
    public const EARLY_DAYS = 3;

    /**
     * Purchases a bill booked on a date pays for: those of the closing before its payment day.
     *
     * @return array{from: CarbonImmutable, closingOn: CarbonImmutable, paymentOn: CarbonImmutable, nextPaymentOn: CarbonImmutable}
     */
    public function charged(BankFinancialProduct $creditPool, CarbonImmutable $bookedOn): array
    {
        $closingDay = $creditPool->billing_day ?? 31;
        $paymentDay = $creditPool->payment_day ?? 5;
        $limit = $bookedOn->addDays(self::EARLY_DAYS);
        $paymentOn = $this->dayInMonth($limit, $paymentDay);
        if ($paymentOn->isAfter($limit)) {
            $paymentOn = $this->dayInMonth($limit->subMonthNoOverflow(), $paymentDay);
        }

        return [
            'from' => $this->dayInMonth($paymentOn->subMonthsNoOverflow(2), $closingDay)->addDay(),
            'closingOn' => $this->dayInMonth($paymentOn->subMonthNoOverflow(), $closingDay),
            'paymentOn' => $paymentOn,
            'nextPaymentOn' => $this->dayInMonth($paymentOn->addMonthNoOverflow(), $paymentDay),
        ];
    }

    private function dayInMonth(CarbonImmutable $month, int $day): CarbonImmutable
    {
        return $month->startOfMonth()->day(min($day, $month->daysInMonth));
    }
}
