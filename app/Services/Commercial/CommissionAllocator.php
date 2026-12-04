<?php

namespace App\Services\Commercial;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/** Splits a rounded common pool using largest remainders; ties use ascending commercial ID. */
final class CommissionAllocator
{
    /** @param array<int, string> $shares Commercial user ID => percentage. */
    public function allocate(string $total, array $shares): array
    {
        if (! preg_match('/\A\d+(?:\.\d+)?\z/', $total) || $shares === []) {
            throw new InvalidArgumentException('A non-negative total and at least one participant are required.');
        }
        $sum = BigDecimal::zero();
        foreach ($shares as $id => $share) {
            if (! is_int($id) || $id < 1 || ! is_string($share) || ! preg_match('/\A\d+(?:\.\d+)?\z/', $share) || BigDecimal::of($share)->isGreaterThan('100')) {
                throw new InvalidArgumentException('Invalid participant or share.');
            }
            $sum = $sum->plus($share);
        }
        if (! $sum->isEqualTo('100')) {
            throw new InvalidArgumentException('Shares must sum to 100%.');
        }
        $rounded = BigDecimal::of($total)->toScale(2, RoundingMode::HalfUp);
        $cents = $rounded->multipliedBy('100')->toScale(0);
        $assigned = BigDecimal::zero();
        $rows = [];
        foreach ($shares as $id => $share) {
            $exact = $cents->multipliedBy($share)->multipliedBy('0.01');
            $whole = $exact->toScale(0, RoundingMode::Down);
            $assigned = $assigned->plus($whole);
            $rows[] = ['id' => $id, 'cents' => $whole, 'remainder' => $exact->minus($whole)];
        }
        usort($rows, fn ($a, $b) => $b['remainder']->compareTo($a['remainder']) ?: $a['id'] <=> $b['id']);
        $remaining = $cents->minus($assigned)->toInt();
        for ($i = 0; $i < $remaining; $i++) {
            $rows[$i]['cents'] = $rows[$i]['cents']->plus('1');
        }
        $amounts = [];
        foreach ($rows as $row) {
            $amounts[$row['id']] = (string) $row['cents']->multipliedBy('0.01')->toScale(2);
        }
        ksort($amounts);

        return ['total' => (string) $rounded, 'amounts' => $amounts, 'policy' => 'largest_remainder_commercial_id_ascending'];
    }
}
