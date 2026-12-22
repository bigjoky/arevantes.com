<?php

namespace App\Services\Tax;

use App\Models\CompanyProfile;
use App\Models\TaxReturn;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * VAT pending compensation from the previous quarter (box 110). Taken only from what was filed: box 87 plus the
 * negative result of that quarter, unless its refund was requested. Nothing is assumed when that filing is not recorded.
 */
final class VatCarryForward
{
    /** @return array{amount: string, known: bool, year: int, quarter: int} */
    public function into(int $year, int $quarter): array
    {
        $previous = CarbonImmutable::create($year, ($quarter - 1) * 3 + 1, 1)->subQuarter();
        $company = CompanyProfile::min('id');
        $filing = $company ? FiledDeclarationRegistry::current((int) $company, $previous->year, $previous->quarter.'T') : null;
        $return = TaxReturn::where(['tax_type' => 'vat', 'year' => $previous->year, 'quarter' => $previous->quarter, 'status' => 'filed'])->first();
        $amount = null;
        if (isset($filing?->boxes['71'])) {
            $result = BigDecimal::of($filing->boxes['71']);
            // Only the last quarter can be refunded, and the receipt boxes do not tell which option was chosen.
            if ($previous->quarter !== 4 || ! $result->isNegative() || $return) {
                $amount = self::out($filing->boxes, $return?->result_option === 'refund');
            }
        } elseif ($return) {
            $amount = $return->carried_out ?? ($return->result_option === 'compensate' ? BigDecimal::of($return->result)->abs() : '0');
        }

        return ['amount' => (string) BigDecimal::of((string) ($amount ?? '0'))->toScale(2), 'known' => $amount !== null,
            'year' => $previous->year, 'quarter' => $previous->quarter];
    }

    /** What a filed 303 leaves for the next period: box 87 plus a negative box 71 that is not refunded. */
    public static function out(array $boxes, bool $refund, string $remaining = '0'): string
    {
        $negative = BigDecimal::max(BigDecimal::zero(), BigDecimal::of($boxes['71'])->negated());

        return (string) BigDecimal::of($boxes['87'] ?? $remaining)->plus($refund ? '0' : $negative)->toScale(2);
    }
}
