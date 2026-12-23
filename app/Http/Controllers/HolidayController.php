<?php

namespace App\Http\Controllers;

use App\Models\FiscalYear;
use App\Models\HrCalendarHoliday;
use App\Support\NationalHolidays;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The company's holidays: planning, leave days and administrative deadlines read them. */
class HolidayController extends Controller
{
    public function index(Request $request): Response
    {
        $holidays = HrCalendarHoliday::orderBy('holiday_date')->get()->groupBy(fn (HrCalendarHoliday $holiday) => $holiday->holiday_date->year);

        return Inertia::render('operations/holidays', [
            'canManage' => $request->user()->hasRole('admin'),
            'currentYear' => today()->year,
            'years' => collect($this->years())->merge($holidays->keys())->unique()->sortDesc()->values()->map(function (int $year) use ($holidays) {
                $saved = $holidays->get($year, collect())->map(fn (HrCalendarHoliday $holiday) => ['id' => $holiday->id, 'date' => $holiday->holiday_date->toDateString(), 'name' => $holiday->name]);

                return ['year' => $year, 'holidays' => $saved->values(), 'missing' => $this->missing($year, $saved->pluck('date')->all())];
            }),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeChange($request);
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01'], 'name' => ['required', 'string', 'max:255']]);
        if (HrCalendarHoliday::whereDate('holiday_date', $data['date'])->exists()) {
            throw ValidationException::withMessages(['date' => __('This day is already a holiday.')]);
        }
        HrCalendarHoliday::create(['holiday_date' => $data['date'], 'name' => (string) str($data['name'])->squish()]);

        return back()->with('toast', ['type' => 'success', 'message' => __('Holiday added.')]);
    }

    public function storeNational(Request $request): RedirectResponse
    {
        $this->authorizeChange($request);
        $year = (int) $request->validate(['year' => ['required', 'integer', Rule::in($this->years())]])['year'];
        DB::transaction(function () use ($year) {
            $saved = HrCalendarHoliday::whereYear('holiday_date', $year)->get()->map(fn (HrCalendarHoliday $holiday) => $holiday->holiday_date->toDateString())->all();
            foreach ($this->missing($year, $saved) as $holiday) {
                HrCalendarHoliday::create(['holiday_date' => $holiday['date'], 'name' => $holiday['name']]);
            }
        });

        return back()->with('toast', ['type' => 'success', 'message' => __('National holidays added.')]);
    }

    public function destroy(Request $request, HrCalendarHoliday $holiday): RedirectResponse
    {
        $this->authorizeChange($request);
        $holiday->delete();

        return back()->with('toast', ['type' => 'success', 'message' => __('Holiday removed.')]);
    }

    private function authorizeChange(Request $request): void
    {
        abort_unless($request->user()->hasRole('admin'), 403);
    }

    /** Open fiscal years, the current one and the next. @return list<int> */
    private function years(): array
    {
        $now = CarbonImmutable::today()->year;

        return FiscalYear::where('status', 'open')->where('year', '<=', $now + 1)->pluck('year')
            ->map(fn ($year) => (int) $year)->push($now, $now + 1)->unique()->values()->all();
    }

    /**
     * @param  list<string>  $saved
     * @return list<array{date:string,name:string}>
     */
    private function missing(int $year, array $saved): array
    {
        return collect(NationalHolidays::for($year))->except($saved)->map(fn (string $name, string $date) => ['date' => $date, 'name' => $name])->values()->all();
    }
}
