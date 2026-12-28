<?php

namespace App\Services\Finance;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;

/**
 * Concepts of a received invoice without a purchase order. They say what was bought and must add up
 * to the taxable bases, which remain the only source for VAT, accounting and payments. No stock moves.
 */
final class ExpenseLines
{
    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        return [
            'lines' => ['nullable', 'array', 'max:200'],
            'lines.*.reference' => ['nullable', 'string', 'max:100'],
            'lines.*.description' => ['required', 'string', 'max:2000'],
            'lines.*.quantity' => ['required', 'numeric', 'decimal:0,3', 'gt:0', 'max:999999'],
            // A discount or a returned container comes as a negative line.
            'lines.*.unit_price' => ['required', 'numeric', 'decimal:0,4', 'between:-99999999,99999999'],
            'lines.*.discount_percent' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,100'],
            'lines.*.tax_rate' => ['required', 'numeric', 'decimal:0,3', 'between:0,100'],
        ];
    }

    /**
     * Rows ready to be saved, once they add up to the base of each VAT rate.
     *
     * @param  array<int, array<string, mixed>>  $lines
     * @param  iterable<int, array<string, mixed>>  $taxLines
     * @return list<array<string, mixed>>
     */
    public static function prepare(array $lines, iterable $taxLines): array
    {
        $rows = [];
        foreach (array_values($lines) as $index => $line) {
            $discount = (string) ($line['discount_percent'] ?? '') ?: '0';
            $rows[] = ['position' => $index + 1, 'reference' => trim((string) ($line['reference'] ?? '')) ?: null, 'description' => trim((string) $line['description']),
                'quantity' => (string) $line['quantity'], 'unit_price' => (string) $line['unit_price'], 'discount_percent' => $discount, 'tax_rate' => self::rate($line['tax_rate']),
                'subtotal' => (string) BigDecimal::of((string) $line['quantity'])->multipliedBy((string) $line['unit_price'])
                    ->multipliedBy(BigDecimal::of(100)->minus($discount))->dividedBy(100, 2, RoundingMode::HALF_UP)];
        }
        if ($rows === []) {
            return [];
        }
        $lineBases = self::totals($rows, 'subtotal');
        $bases = self::bases($taxLines);
        // Suppliers round the total, not each line: up to half a cent for every line.
        $margin = BigDecimal::of('0.01')->multipliedBy(max(2, count($rows)));
        foreach (array_unique([...array_keys($bases), ...array_keys($lineBases)]) as $rate) {
            $base = $bases[$rate] ?? BigDecimal::zero();
            $sum = $lineBases[$rate] ?? BigDecimal::zero();
            if ($sum->minus($base)->abs()->isGreaterThan($margin)) {
                throw ValidationException::withMessages(['lines' => __('The items at :rate% VAT add up to :sum, but the taxable base of the invoice is :base.', [
                    'rate' => rtrim(rtrim((string) $rate, '0'), '.'), 'sum' => (string) $sum->toScale(2), 'base' => (string) $base->toScale(2, RoundingMode::HALF_UP)])]);
            }
        }

        return $rows;
    }

    /**
     * The same rows in euros; the last one of each rate takes the cents, so that they still add up to the converted base.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  iterable<int, array<string, mixed>>  $taxLines  Already in euros.
     * @return list<array<string, mixed>>
     */
    public static function toEuros(array $rows, iterable $taxLines, string $exchangeRate): array
    {
        $left = self::bases($taxLines);
        $last = [];
        foreach ($rows as $index => $row) {
            $last[$row['tax_rate']] = $index;
        }
        foreach ($rows as $index => &$row) {
            $rate = $row['tax_rate'];
            $row['unit_price'] = (string) BigDecimal::of($row['unit_price'])->dividedBy($exchangeRate, 4, RoundingMode::HALF_UP);
            $subtotal = BigDecimal::of($row['subtotal'])->dividedBy($exchangeRate, 2, RoundingMode::HALF_UP);
            $remaining = $left[$rate] ?? $subtotal;
            $row['subtotal'] = (string) ($last[$rate] === $index ? $remaining->toScale(2) : $subtotal);
            $left[$rate] = $remaining->minus($subtotal);
        }

        return $rows;
    }

    /** @param iterable<int, array<string, mixed>> $taxLines @return array<string, BigDecimal> */
    private static function bases(iterable $taxLines): array
    {
        return self::totals(collect($taxLines)->where('kind', 'vat')->map(fn ($line) => ['tax_rate' => self::rate($line['tax_rate']), 'base' => (string) $line['taxable_base']])->all(), 'base');
    }

    /** @param array<int, array<string, mixed>> $rows @return array<string, BigDecimal> */
    private static function totals(array $rows, string $field): array
    {
        $totals = [];
        foreach ($rows as $row) {
            $totals[$row['tax_rate']] = ($totals[$row['tax_rate']] ?? BigDecimal::zero())->plus($row[$field]);
        }

        return $totals;
    }

    /** Always with three decimals, so that it never becomes an integer key. */
    private static function rate(mixed $rate): string
    {
        return (string) BigDecimal::of((string) $rate)->toScale(3, RoundingMode::HALF_UP);
    }
}
