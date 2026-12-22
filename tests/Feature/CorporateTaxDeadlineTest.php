<?php

namespace Tests\Feature;

use App\Models\FiscalYear;
use App\Services\Accounting\CorporateTaxCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CorporateTaxDeadlineTest extends TestCase
{
    use RefreshDatabase;

    public static function deadlines(): array
    {
        return [
            'Friday' => ['2024-12-31', '2025-07-25'],
            'Saturday moves to Monday' => ['2025-12-31', '2026-07-27'],
            'Sunday moves to Monday' => ['2026-12-31', '2027-07-26'],
            'Tuesday' => ['2027-12-31', '2028-07-25'],
            'Wednesday' => ['2028-12-31', '2029-07-25'],
            'Thursday' => ['2029-12-31', '2030-07-25'],
            'year ending in June' => ['2027-06-30', '2028-01-25'],
        ];
    }

    #[DataProvider('deadlines')]
    public function test_modelo_200_deadline_is_the_25th_or_the_next_working_day(string $endsOn, string $deadline): void
    {
        $year = new FiscalYear(['year' => (int) substr($endsOn, 0, 4), 'ends_on' => $endsOn]);
        $data = ['regime' => 'general', ...array_fill_keys(['permanent_positive', 'permanent_negative', 'temporary_positive', 'temporary_negative', 'loss_carryforward', 'deductions', 'withholdings', 'instalment_payments'], 0)];

        $this->assertSame($deadline, app(CorporateTaxCalculator::class)->calculate($year, $data)['deadline']);
    }
}
