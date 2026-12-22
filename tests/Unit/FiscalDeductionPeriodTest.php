<?php

namespace Tests\Unit;

use App\Services\Tax\FiscalDeductionPeriod;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FiscalDeductionPeriodTest extends TestCase
{
    public static function reviews(): array
    {
        return [
            'same quarter' => ['2026-09-15', 2026, 3, true],
            'later quarter of the same year' => ['2026-07-01', 2026, 4, true],
            'received in January, deducted in the next year' => ['2027-01-10', 2027, 1, true],
            'registered in 2026, deducted in a later 2027 quarter' => ['2026-12-28', 2027, 2, true],
            'earlier quarter of the same year' => ['2026-09-15', 2026, 2, false],
            'earlier year than registration' => ['2027-01-10', 2026, 4, false],
            'registered in 2024, deducted in 2025' => ['2024-12-20', 2025, 1, true],
            'registered in 2025, deducted in 2026' => ['2025-12-29', 2026, 1, true],
            'year without an official design' => ['2023-12-01', 2023, 4, false],
            'unsupported year' => ['2027-12-01', 2028, 1, false],
            'unsupported quarter' => ['2026-09-15', 2026, 5, false],
        ];
    }

    #[DataProvider('reviews')]
    public function test_explicit_period_never_precedes_registration_and_may_cross_supported_years(string $registered, int $year, int $quarter, bool $expected): void
    {
        $review = (object) ['registered_on' => CarbonImmutable::parse($registered), 'deduction_year' => $year, 'deduction_quarter' => $quarter];

        $this->assertSame($expected, (new FiscalDeductionPeriod)->explicit($review));
    }

    public function test_missing_registration_is_never_explicit(): void
    {
        $review = (object) ['registered_on' => null, 'deduction_year' => 2026, 'deduction_quarter' => 3];

        $this->assertFalse((bool) (new FiscalDeductionPeriod)->explicit($review));
    }
}
