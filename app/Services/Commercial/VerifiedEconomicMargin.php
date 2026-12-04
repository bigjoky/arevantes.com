<?php

namespace App\Services\Commercial;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/** Computes a margin only from independently certified, complete cost categories. */
final class VerifiedEconomicMargin
{
    /**
     * Each category has an explicitly certified amount and evidence reference.
     * Missing categories, amounts or evidence are unknown, not zero.
     *
     * @param  array<string, array{amount: ?string, evidence: ?string}>  $costs
     * @return array{coverage: string, margin: ?string, missing: list<string>}
     */
    public function calculate(?string $revenue, array $costs): array
    {
        $missing = [];
        $total = BigDecimal::zero();
        foreach (['materials', 'labour', 'services', 'other'] as $category) {
            $item = $costs[$category] ?? null;
            if ($item === null || ($item['amount'] ?? null) === null || trim($item['evidence'] ?? '') === '') {
                $missing[] = $category;

                continue;
            }
            $total = $total->plus($this->decimal($item['amount']));
        }

        if ($revenue === null) {
            $missing[] = 'revenue';
        } else {
            $revenue = $this->decimal($revenue);
        }

        return [
            'coverage' => $missing === [] ? 'verified' : (count($missing) === 5 ? 'unknown' : 'partial'),
            'margin' => $missing === [] ? (string) $revenue->minus($total)->toScale(2, RoundingMode::HalfUp) : null,
            'missing' => $missing,
        ];
    }

    private function decimal(string $value): BigDecimal
    {
        if (! preg_match('/\A\d+(?:\.\d+)?\z/', $value)) {
            throw new InvalidArgumentException('Expected a non-negative decimal string.');
        }

        return BigDecimal::of($value);
    }
}
