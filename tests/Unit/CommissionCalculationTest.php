<?php

namespace Tests\Unit;

use App\Services\Commercial\CommissionCalculation;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class CommissionCalculationTest extends TestCase
{
    public function test_percentage_uses_decimal_arithmetic_and_explicit_rounding(): void
    {
        $calculator = new CommissionCalculation;

        self::assertSame('0.01', $calculator->percentage('0.10', '5'));
        self::assertSame('123.46', $calculator->percentage('1234.56', '10'));
        self::assertSame('0.00', $calculator->percentage('0', '10'));
    }

    public function test_unknown_base_does_not_become_zero(): void
    {
        self::assertNull((new CommissionCalculation)->percentage(null, '5'));
    }

    public function test_invalid_rate_is_rejected_even_if_base_is_unknown(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new CommissionCalculation)->percentage(null, '101');
    }

    public function test_negative_base_requires_an_explicit_adjustment_workflow(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new CommissionCalculation)->percentage('-100', '5');
    }

    public function test_progressive_tiers_add_fixed_amount_and_round_only_at_the_end(): void
    {
        $tiers = [['from' => '0', 'percent' => '2'], ['from' => '1000', 'percent' => '5']];
        self::assertSame('55.00', (new CommissionCalculation)->progressive('1500', $tiers, '10'));
        self::assertNull((new CommissionCalculation)->progressive(null, $tiers));
        self::assertSame('0.01', (new CommissionCalculation)->progressive('0.10', [['from' => '0', 'percent' => '5']]));
    }

    public function test_tiers_must_be_strictly_ordered_even_for_unknown_base(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new CommissionCalculation)->progressive(null, [['from' => '0', 'percent' => '5'], ['from' => '0', 'percent' => '10']]);
    }
}
