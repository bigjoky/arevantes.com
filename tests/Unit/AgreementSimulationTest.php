<?php

namespace Tests\Unit;

use App\Services\Commercial\AgreementSimulation;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class AgreementSimulationTest extends TestCase
{
    public function test_progressive_breakdown_is_incremental_at_boundaries_and_rounds_at_the_end(): void
    {
        $simulation = new AgreementSimulation;
        $rule = ['type' => 'progressive', 'tiers' => [['from' => '0', 'percent' => '2'], ['from' => '1000', 'percent' => '5']], 'battery' => '10'];
        $atBoundary = $simulation->explain($rule, '1000', 0, 0);
        self::assertSame('20.00', $atBoundary['amount']);
        self::assertCount(1, array_filter($atBoundary['components'], fn ($component) => $component['kind'] === 'tier'));
        $result = $simulation->explain($rule, '1500', 2, 0, '60');
        self::assertSame('39.00', $result['amount']);
        self::assertSame('1000', $result['components'][0]['base']);
        self::assertSame('500', $result['components'][1]['base']);
        self::assertSame('2', $result['components'][0]['rate']);
        self::assertSame('5', $result['components'][1]['rate']);
        self::assertSame('battery', $result['components'][2]['kind']);
        self::assertNotSame('75.00', $simulation->calculate($rule, '1500', 0, 0)['amount']);
    }

    public function test_percentage_fixed_progressive_and_equipment_use_exact_decimals(): void
    {
        $simulation = new AgreementSimulation;
        self::assertSame(['amount' => '57.50', 'missing' => []], $simulation->calculate(['type' => 'percentage', 'rate' => '2.5', 'battery' => '10', 'charger' => '5'], '1500', 2, 0));
        self::assertSame(['amount' => '17.50', 'missing' => []], $simulation->calculate(['type' => 'fixed', 'amount' => '12.50', 'charger' => '5'], null, null, 1));
        self::assertSame(['amount' => '45.00', 'missing' => []], $simulation->calculate(['type' => 'progressive', 'tiers' => [['from' => '0', 'percent' => '2'], ['from' => '1000', 'percent' => '5']]], '1500', 0, 0));
        self::assertSame(['amount' => '0.01', 'missing' => []], $simulation->calculate(['type' => 'percentage', 'rate' => '5'], '0.10', 0, 0));
        self::assertSame(['amount' => '0.00', 'missing' => []], $simulation->calculate(['type' => 'percentage', 'rate' => '5'], '0.10', 0, 0, '50'));
    }

    public function test_missing_inputs_are_not_silently_treated_as_zero(): void
    {
        self::assertSame(['amount' => null, 'missing' => ['base', 'battery']], (new AgreementSimulation)->calculate(['type' => 'percentage', 'rate' => '2.5', 'battery' => '10'], null, null, 0));
    }

    public function test_invalid_tiers_are_rejected_even_without_a_base(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new AgreementSimulation)->calculate(['type' => 'progressive', 'tiers' => [['from' => '0', 'percent' => '2'], ['from' => '0', 'percent' => '5']]], null, 0, 0);
    }

    public function test_invalid_equipment_count_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new AgreementSimulation)->calculate(['type' => 'fixed', 'amount' => '10'], null, -1, 0);
    }
}
