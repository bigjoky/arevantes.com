<?php

namespace App\Http\Controllers;

use App\Models\CompanyProfile;
use App\Models\HrCalendarHoliday;
use App\Models\Municipality;
use App\Services\Holidays\HolidayProposals;
use App\Services\Holidays\OfficialHolidayTable;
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
    public function __construct(private HolidayProposals $proposals) {}

    public function index(Request $request): Response
    {
        $holidays = HrCalendarHoliday::orderBy('holiday_date')->get()->groupBy(fn (HrCalendarHoliday $holiday) => $holiday->holiday_date->year);
        $open = $this->proposals->years();
        $code = $this->proposals->municipality();

        return Inertia::render('operations/holidays', [
            'canManage' => $request->user()->hasRole('admin'),
            'currentYear' => today()->year,
            'municipality' => $code ? $this->place(Municipality::where('code', $code)->first(), $code) : null,
            'suggested' => $code ? null : $this->place($suggested = $this->proposals->suggested(), (string) $suggested?->code),
            'years' => collect($open)->merge($holidays->keys())->unique()->sortDesc()->values()->map(function (int $year) use ($holidays, $open) {
                $saved = $holidays->get($year, collect())->map(fn (HrCalendarHoliday $holiday) => ['id' => $holiday->id, 'date' => $holiday->holiday_date->toDateString(), 'name' => $holiday->name]);

                return ['year' => $year, 'holidays' => $saved->values(), ...in_array($year, $open, true)
                    ? $this->proposals->for($year, $saved->pluck('date')->all())
                    : ['boe' => null, 'local' => false, 'proposed' => []]];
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

    /** Only what the page showed and the person ticked. */
    public function storeProposed(Request $request): RedirectResponse
    {
        $this->authorizeChange($request);
        $year = (int) $request->validate(['year' => ['required', 'integer', Rule::in($this->proposals->years())]])['year'];
        $proposed = collect($this->proposals->for($year, [])['proposed'])->keyBy('date');
        $dates = $request->validate(['dates' => ['required', 'array', 'min:1'], 'dates.*' => ['string', 'distinct', Rule::in($proposed->keys())]])['dates'];
        DB::transaction(function () use ($year, $dates, $proposed) {
            foreach (array_diff($dates, HolidayProposals::saved($year)) as $date) {
                HrCalendarHoliday::create(['holiday_date' => $date, 'name' => $proposed[$date]['name']]);
            }
        });

        return back()->with('toast', ['type' => 'success', 'message' => __('Holidays added.')]);
    }

    public function updateMunicipality(Request $request): RedirectResponse
    {
        $this->authorizeChange($request);
        $code = $request->validate(['municipality' => ['required', 'digits:5', Rule::exists('municipalities', 'code')]])['municipality'];
        abort_unless(HolidayProposals::region($code) !== null, 422);
        CompanyProfile::firstOrFail()->update(['holiday_municipality' => $code]);

        return $this->refresh($request);
    }

    public function refresh(Request $request): RedirectResponse
    {
        $this->authorizeChange($request);
        $failed = $this->proposals->refresh()['failed'];

        return back()->with('toast', $failed === []
            ? ['type' => 'success', 'message' => __('Published holidays checked.')]
            : ['type' => 'error', 'message' => __('Could not read :sources. Try again later or add the holidays by hand.', ['sources' => implode(', ', $failed)])]);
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

    /** @return array{code:string,name:string,province_id:int|null,region:string}|null */
    private function place(?Municipality $municipality, string $code): ?array
    {
        $region = HolidayProposals::region($code);

        return $region ? ['code' => $code, 'name' => $municipality->name ?? $code, 'province_id' => $municipality?->province_id, 'region' => OfficialHolidayTable::REGIONS[$region]] : null;
    }
}
