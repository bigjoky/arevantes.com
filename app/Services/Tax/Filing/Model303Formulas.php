<?php

namespace App\Services\Tax\Filing;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Result boxes of the 303 computed as the record layout itself states them in each box description, e.g.
 * "Resultado ( [69] - [70] + [109] - [112] ) [71]". Box 66 is box 64 times the percentage in box 65. Box 78 (prior
 * compensation applied) is proposed as the smaller of box 110 and the positive result before compensation. A blank
 * box counts as zero, as on the AEAT form.
 */
final class Model303Formulas
{
    /** @return array<string, list<array{0: string, 1: string}>> result box => [[sign, box], ...] in layout order */
    public static function formulas(array $layout): array
    {
        $formulas = [];
        foreach ($layout['writable'] as $page) {
            foreach ($layout['pages'][$page] as $field) {
                if (isset($field['box']) && preg_match('/\(([^()]*\[\d+\][^()]*)\)[^()\[]*\[(\d+)\]\s*$/', $field['desc'], $match)
                    && $match[2] === $field['box']) {
                    preg_match_all('/([+-])?\s*\[(\d+)\]/', $match[1], $terms, PREG_SET_ORDER);
                    $formulas[$field['box']] = array_map(fn ($term) => [$term[1] ?: '+', $term[2]], $terms);
                }
            }
        }

        return $formulas;
    }

    /** Fills the derived boxes the person has not typed. */
    public static function apply(array $layout, array $fields): array
    {
        // By reference: each result uses the results computed before it.
        $value = function (string $box) use (&$fields, $layout): BigDecimal {
            return BigDecimal::of($fields[AeatLayout::boxKey($layout, $box) ?? '']['value'] ?? '0' ?: '0');
        };
        $put = function (string $box, BigDecimal $amount) use (&$fields, $layout): void {
            $key = AeatLayout::boxKey($layout, $box);
            if ($key && ($fields[$key]['origin'] ?? null) !== 'manual') {
                $fields[$key] = ['value' => (string) $amount->toScale(2), 'origin' => 'derived'];
            }
        };
        $formulas = self::formulas($layout);
        foreach (['27', '45', '46', '64'] as $box) {
            $put($box, self::sum($formulas[$box], $value));
        }
        $put('66', $value('64')->multipliedBy($value('65'))->dividedBy(100, 2, RoundingMode::HALF_UP));
        $beforeCompensation = $value('66')->plus($value('77'))->plus($value('68'))->plus($value('108'));
        $put('78', BigDecimal::min($value('110'), BigDecimal::max(BigDecimal::zero(), $beforeCompensation)));
        foreach (['87', '69', '71'] as $box) {
            $put($box, self::sum($formulas[$box], $value));
        }

        return $fields;
    }

    /** Derived boxes whose typed value does not follow the layout formula. */
    public static function mismatches(array $layout, array $fields): array
    {
        $value = fn (string $box) => BigDecimal::of($fields[AeatLayout::boxKey($layout, $box) ?? '']['value'] ?? '0' ?: '0');
        $formulas = self::formulas($layout);
        $expected = [];
        foreach (['27', '45', '46', '64', '87', '69', '71'] as $box) {
            $expected[$box] = self::sum($formulas[$box], $value);
        }
        $expected['66'] = $value('64')->multipliedBy($value('65'))->dividedBy(100, 2, RoundingMode::HALF_UP);
        $mismatches = [];
        foreach ($expected as $box => $amount) {
            if (! $value((string) $box)->isEqualTo($amount)) {
                $mismatches[(string) $box] = ['declared' => (string) $value((string) $box)->toScale(2), 'expected' => (string) $amount->toScale(2)];
            }
        }
        if ($value('78')->isGreaterThan($value('110'))) {
            $mismatches['78'] = ['declared' => (string) $value('78')->toScale(2), 'expected' => '≤ [110]'];
        }

        return $mismatches;
    }

    private static function sum(array $terms, \Closure $value): BigDecimal
    {
        return array_reduce($terms, fn ($sum, $term) => $term[0] === '-' ? $sum->minus($value($term[1])) : $sum->plus($value($term[1])), BigDecimal::zero());
    }
}
