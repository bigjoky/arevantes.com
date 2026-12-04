<?php

namespace App\Services\Commercial;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/** Arithmetic only: eligibility, authorisation and settlement are separate concerns. */
final class CommissionCalculation
{
    /** Returns null when the base is unknown. Inputs and output are decimal strings. */
    public function percentage(?string $base, string $percent): ?string
    {
        $rate = $this->nonNegative($percent);
        if ($rate->isGreaterThan('100')) {
            throw new InvalidArgumentException('Percentage cannot exceed 100.');
        }

        if ($base === null) {
            return null;
        }

        return (string) $this->nonNegative($base)->multipliedBy($rate)
            ->dividedBy('100', 2, RoundingMode::HalfUp);
    }

    /**
     * Progressive tiers, each with an inclusive lower bound and a percentage.
     * The first tier must start at zero; the last tier has no upper bound.
     * Rounding occurs once, after adding all unrounded tiers and the fixed amount.
     *
     * @param  list<array{from: string, percent: string}>  $tiers
     */
    public function progressive(?string $base, array $tiers, string $fixed = '0'): ?string
    {
        $total = $this->nonNegative($fixed);
        if ($tiers === []) {
            throw new InvalidArgumentException('At least one tier is required.');
        }

        $parsed = [];
        foreach ($tiers as $tier) {
            $from = $this->nonNegative($tier['from']);
            $rate = $this->nonNegative($tier['percent']);
            if ($rate->isGreaterThan('100') || ($parsed === [] && ! $from->isZero()) || ($parsed !== [] && ! $from->isGreaterThan($parsed[array_key_last($parsed)]['from']))) {
                throw new InvalidArgumentException('Invalid or overlapping commission tiers.');
            }
            $parsed[] = ['from' => $from, 'percent' => $rate];
        }

        if ($base === null) {
            return null;
        }

        $amount = $this->nonNegative($base);
        foreach ($parsed as $index => $tier) {
            if (! $amount->isGreaterThan($tier['from'])) {
                break;
            }
            $upper = $parsed[$index + 1]['from'] ?? $amount;
            $portion = BigDecimal::min($amount, $upper)->minus($tier['from']);
            $total = $total->plus($portion->multipliedBy($tier['percent'])->multipliedBy('0.01'));
        }

        return (string) $total->toScale(2, RoundingMode::HalfUp);
    }

    private function nonNegative(string $value): BigDecimal
    {
        if (! preg_match('/\A\d+(?:\.\d+)?\z/', $value)) {
            throw new InvalidArgumentException('Expected a non-negative decimal string.');
        }

        return BigDecimal::of($value);
    }
}
