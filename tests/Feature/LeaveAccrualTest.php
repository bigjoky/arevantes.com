<?php

namespace Tests\Feature;

use App\Models\HrEmploymentProfile;
use App\Models\HrLeavePolicy;
use App\Models\Person;
use App\Services\HumanResources\LeaveBalanceCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Monthly accrual: the months of joining and leaving count for the days worked. Synthetic people. */
class LeaveAccrualTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string, ?string, ?string, int, float}> */
    public static function contracts(): array
    {
        return [
            'joins and leaves within months' => ['2026-12-28', '2026-09-21', '2026-11-18', 2026, 3.54],
            'the year after leaving' => ['2026-12-28', '2026-09-21', '2026-11-18', 2027, 0],
            'the year before joining' => ['2026-12-28', '2026-09-21', null, 2025, 0],
            'joins and leaves in the same month' => ['2026-12-28', '2026-06-11', '2026-06-20', 2026, 0.61],
            'joins on the first and leaves on the last day' => ['2026-12-28', '2026-06-01', '2026-06-30', 2026, 1.83],
            'the current month counts whole' => ['2026-06-10', '2024-01-01', null, 2026, 11],
            'joins this month' => ['2026-06-20', '2026-06-16', null, 2026, 0.92],
            'joins later this year' => ['2026-06-10', '2026-09-01', null, 2026, 0],
            'leaves later this year' => ['2026-02-10', '2024-01-01', '2026-06-15', 2026, 10.08],
            'leaves in another year' => ['2026-12-28', '2024-01-01', '2028-03-10', 2027, 22],
            'whole leap year' => ['2028-12-28', '2024-01-01', null, 2028, 22],
            'without dates' => ['2026-12-28', null, null, 2026, 22],
        ];
    }

    #[DataProvider('contracts')]
    public function test_accrual_follows_the_days_of_the_contract(string $today, ?string $start, ?string $end, int $year, float $expected): void
    {
        $this->travelTo("$today 10:00");
        $person = Person::create(['category' => 'staff', 'first_name' => 'Persona', 'last_name' => 'Sintética']);
        HrEmploymentProfile::create(['person_id' => $person->id, 'employee_number' => 'SINT-1', 'employment_type' => 'permanent', 'status' => 'active', 'start_date' => $start, 'end_date' => $end]);
        $policy = HrLeavePolicy::updateOrCreate(['type' => 'vacation'], ['name' => 'Vacaciones', 'annual_allowance_days' => 22, 'accrual_method' => 'monthly', 'is_active' => true]);

        $this->assertEqualsWithDelta($expected, app(LeaveBalanceCalculator::class)->calculate($person->fresh(), $policy->fresh(), $year)['accrued'], 0.001);
    }
}
