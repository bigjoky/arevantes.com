<?php

namespace App\Services\Finance;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Converts a received document to euros at registration, so that books, accounting, payments and models only ever add
 * euros. The original currency, amount and rate stay on the expense. The rate is always typed by the person: LIVA
 * art. 79.Once takes the Bank of Spain selling rate of the accrual date, which the application does not consult.
 */
final class ForeignCurrency
{
    /**
     * @param  array<string, mixed>  $data  Expense attributes in the document currency
     * @param  list<array<string, mixed>>  $taxLines
     * @return array{0: array<string, mixed>, 1: list<array<string, mixed>>}
     */
    public static function toEuros(array $data, array $taxLines, string $rate): array
    {
        $euros = fn (mixed $amount) => (string) BigDecimal::of((string) ($amount ?? '0'))->dividedBy($rate, 2, RoundingMode::HALF_UP);
        $original = BigDecimal::of((string) $data['subtotal'])->plus((string) $data['tax_amount'])->minus((string) ($data['withholding_amount'] ?? '0'));
        $taxLines = array_map(function (array $line) use ($euros) {
            $tax = $euros($line['tax_amount']);

            return [...$line, 'taxable_base' => $euros($line['taxable_base']), 'tax_amount' => $tax,
                'deductible_amount' => (string) BigDecimal::of($tax)->multipliedBy((string) $line['deductible_percent'])->dividedBy(100, 2, RoundingMode::HALF_UP)];
        }, $taxLines);
        // Totals are the sum of the converted lines: the document always adds up to the cent.
        $sum = fn (array $lines, string $field) => (string) array_reduce($lines, fn (BigDecimal $total, array $line) => $total->plus($line[$field]), BigDecimal::zero()->toScale(2));

        return [[...$data, 'subtotal' => $sum(array_filter($taxLines, fn ($line) => $line['kind'] === 'vat'), 'taxable_base'),
            'tax_amount' => $sum($taxLines, 'tax_amount'), 'withholding_amount' => $euros($data['withholding_amount'] ?? '0'),
            'currency_code' => 'EUR', 'original_currency_code' => $data['currency_code'], 'exchange_rate' => $rate,
            'original_amount' => (string) $original->toScale(2, RoundingMode::HALF_UP)], $taxLines];
    }
}
