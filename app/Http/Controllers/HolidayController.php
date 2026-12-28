<?php

namespace App\Http\Controllers;

use App\Models\HrCalendarHoliday;
use App\Services\Holidays\HolidayCalendar;
use App\Services\Holidays\HolidayProposals;
use App\Services\Holidays\OfficialHolidayTable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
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
        $all = HrCalendarHoliday::orderBy('holiday_date')->orderBy('municipality')->get();
        $holidays = $all->groupBy(fn (HrCalendarHoliday $holiday) => $holiday->holiday_date->year);
        $places = HolidayCalendar::places($all->pluck('municipality')->all());
        $open = $this->proposals->years();
        $towns = $this->proposals->towns();

        return Inertia::render('operations/holidays', [
            'canManage' => $request->user()->hasRole('admin'),
            'currentYear' => today()->year,
            'towns' => $towns->map(fn (array $town) => [...$town, 'region' => OfficialHolidayTable::REGIONS[$town['region']]])->values(),
            'unlocated' => HolidayCalendar::centers()->reject(fn ($center) => $towns->has((string) $center->municipality_code))->pluck('name')->values(),
            'years' => collect($open)->merge($holidays->keys())->unique()->sortDesc()->values()->map(function (int $year) use ($holidays, $open, $places, $towns) {
                $saved = $holidays->get($year, collect());

                return ['year' => $year, 'holidays' => $saved->map(fn (HrCalendarHoliday $holiday) => ['id' => $holiday->id, 'date' => $holiday->holiday_date->toDateString(), 'name' => $holiday->name,
                    'town' => $holiday->municipality === '' ? $this->regions($holiday, $towns) : ($places[$holiday->municipality] ?? $holiday->municipality)])->values(), ...in_array($year, $open, true)
                    ? $this->proposals->for($year, $this->proposals->keys($saved))
                    : ['boe' => null, 'missing' => [], 'proposed' => []]];
            }),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeChange($request);
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01'], 'name' => ['required', 'string', 'max:255'],
            'town' => ['nullable', 'string', Rule::in($this->proposals->towns()->pluck('code'))]]);
        $town = $data['town'] ?? '';
        if (HrCalendarHoliday::between($data['date'], $data['date'])->in($town)->exists()) {
            throw ValidationException::withMessages(['date' => __('This day is already a holiday.')]);
        }
        HrCalendarHoliday::create(['holiday_date' => $data['date'], 'name' => (string) str($data['name'])->squish(), 'municipality' => $town]);

        return back()->with('toast', ['type' => 'success', 'message' => __('Holiday added.')]);
    }

    /** Only what the page showed and the person ticked. */
    public function storeProposed(Request $request): RedirectResponse
    {
        $this->authorizeChange($request);
        $year = (int) $request->validate(['year' => ['required', 'integer', Rule::in($this->proposals->years())]])['year'];
        $proposed = collect($this->proposals->for($year, [])['proposed'])->keyBy('key');
        $days = $request->validate(['days' => ['required', 'array', 'min:1'], 'days.*' => ['string', 'distinct', Rule::in($proposed->keys())]])['days'];
        DB::transaction(function () use ($year, $days, $proposed) {
            foreach (array_diff($days, HolidayProposals::saved($year)) as $key) {
                HrCalendarHoliday::create(['holiday_date' => $proposed[$key]['date'], 'name' => $proposed[$key]['name'], 'municipality' => $proposed[$key]['town']['code'] ?? '', 'regions' => $proposed[$key]['regions'] ?? null]);
            }
        });

        return back()->with('toast', ['type' => 'success', 'message' => __('Holidays added.')]);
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

    /** Where a regional holiday counts, only when someone is in another region. */
    private function regions(HrCalendarHoliday $holiday, Collection $towns): ?string
    {
        $here = $towns->pluck('region')->unique();
        $regions = $holiday->regions === null ? $here : $here->intersect($holiday->regions);

        return $regions->count() === $here->count() ? null : $regions->map(fn (string $region) => OfficialHolidayTable::REGIONS[$region])->join(', ');
    }

    private function authorizeChange(Request $request): void
    {
        abort_unless($request->user()->hasRole('admin'), 403);
    }
}
