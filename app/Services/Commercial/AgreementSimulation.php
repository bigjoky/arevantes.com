<?php

namespace App\Services\Commercial;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/** Calculation only. Approval, effective dates and access must be checked by the caller. */
final class AgreementSimulation
{
    /**
     * @param  array{type: string, rate?: string, amount?: string, tiers?: list<array{from: string, percent: string}>, battery?: string, charger?: string}  $rule
     * @return array{amount: ?string, missing: list<string>}
     */
    public function calculate(array $rule, ?string $base, ?int $batteries, ?int $chargers, string $share = '100'): array
    {
        $result = $this->explain($rule, $base, $batteries, $chargers, $share);

        return ['amount' => $result['amount'], 'missing' => $result['missing']];
    }

    /** Calculates components without intermediate monetary rounding. */
    public function explain(array $rule, ?string $base, ?int $batteries, ?int $chargers, string $share = '100'): array
    {
        $type = $rule['type'] ?? '';
        $total = BigDecimal::zero();
        $missing = [];
        $components = [];
        $amount = $base === null ? null : $this->decimal($base);

        if ($type === 'fixed') {
            $total = $this->decimal($rule['amount'] ?? '');
            $components[] = ['kind' => 'fixed', 'amount_unrounded' => (string) $total];
        } elseif ($type === 'percentage') {
            $rate = $this->rate($rule['rate'] ?? '');
            if ($amount === null) {
                $missing[] = 'base';
            } else {
                $total = $amount->multipliedBy($rate)->multipliedBy('0.01');
                $components[] = ['kind' => 'percentage', 'base' => (string) $amount, 'rate' => (string) $rate, 'amount_unrounded' => (string) $total];
            }
        } elseif ($type === 'progressive') {
            $tiers = $rule['tiers'] ?? [];
            if ($tiers === []) {
                throw new InvalidArgumentException('At least one tier is required.');
            }
            $parsed = [];
            foreach ($tiers as $tier) {
                $from = $this->decimal($tier['from'] ?? '');
                $rate = $this->rate($tier['percent'] ?? '');
                if (($parsed === [] && ! $from->isZero()) || ($parsed !== [] && ! $from->isGreaterThan($parsed[array_key_last($parsed)]['from']))) {
                    throw new InvalidArgumentException('Invalid or overlapping commission tiers.');
                }
                $parsed[] = ['from' => $from, 'rate' => $rate];
            }
            if ($amount === null) {
                $missing[] = 'base';
            } else {
                foreach ($parsed as $index => $tier) {
                    if (! $amount->isGreaterThan($tier['from'])) {
                        break;
                    }
                    $upper = $parsed[$index + 1]['from'] ?? $amount;
                    $portion = BigDecimal::min($amount, $upper)->minus($tier['from']);
                    $contribution = $portion->multipliedBy($tier['rate'])->multipliedBy('0.01');
                    $total = $total->plus($contribution);
                    $components[] = ['kind' => 'tier', 'from' => (string) $tier['from'], 'to' => isset($parsed[$index + 1]) ? (string) $parsed[$index + 1]['from'] : null, 'base' => (string) $portion, 'rate' => (string) $tier['rate'], 'amount_unrounded' => (string) $contribution];
                }
            }
        } else {
            throw new InvalidArgumentException('Unknown agreement rule.');
        }

        foreach (['battery' => $batteries, 'charger' => $chargers] as $key => $count) {
            $incentive = $this->decimal($rule[$key] ?? '0');
            if ($count !== null && $count < 0) {
                throw new InvalidArgumentException('Equipment counts cannot be negative.');
            }
            if ($count === null && ! $incentive->isZero()) {
                $missing[] = $key;
            } elseif ($count !== null) {
                $contribution = $incentive->multipliedBy((string) $count);
                $total = $total->plus($contribution);
                if (! $incentive->isZero()) {
                    $components[] = ['kind' => $key, 'quantity' => $count, 'amount_unrounded' => (string) $contribution];
                }
            }
        }

        $shareRate = $this->rate($share);

        return ['amount' => $missing === [] ? (string) $total->multipliedBy($shareRate)->multipliedBy('0.01')->toScale(2, RoundingMode::HalfUp) : null, 'missing' => $missing, 'components' => $components, 'share' => (string) $shareRate];
    }

    private function decimal(string $value): BigDecimal
    {
        if (! preg_match('/\A\d+(?:\.\d+)?\z/', $value)) {
            throw new InvalidArgumentException('Expected a non-negative decimal string.');
        }

        return BigDecimal::of($value);
    }

    private function rate(string $value): BigDecimal
    {
        $rate = $this->decimal($value);
        if ($rate->isGreaterThan('100')) {
            throw new InvalidArgumentException('Percentage cannot exceed 100.');
        }

        return $rate;
    }
}
