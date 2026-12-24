<?php

namespace App\Services\Holidays;

use App\Models\HrCalendarHoliday;
use App\Models\Municipality;
use App\Models\OfficialHolidayList;
use App\Models\WorkOrder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Says when it is a local holiday where the job is. It never prevents planning: the team follows its own calendar. */
class SiteHolidays
{
    /**
     * A fixed number of queries, whatever the orders.
     *
     * @param  Collection<int, WorkOrder>  $orders
     * @return array<int, list<string>>
     */
    public function notices(Collection $orders): array
    {
        $dated = $orders->filter(fn (WorkOrder $order) => $order->scheduled_start && $order->scheduled_end && filled($order->installation?->site_city));
        if ($dated->isEmpty()) {
            return [];
        }
        $first = $dated->min('scheduled_start')->toDateString();
        $last = $dated->max('scheduled_end')->toDateString();
        $saved = HrCalendarHoliday::between($first, $last)->get();
        $everywhere = $saved->where('municipality', '')->map(fn (HrCalendarHoliday $holiday) => $holiday->holiday_date->toDateString())->all();
        $days = [];
        foreach (OfficialHolidayList::where('municipality', '!=', OfficialHolidayList::NATIONAL)->whereBetween('year', [(int) $first, (int) $last])->get() as $list) {
            foreach ($list->days ?? [] as $day) {
                if ($day['date'] >= $first && $day['date'] <= $last && ! in_array($day['date'], $everywhere, true)) {
                    $days[$list->municipality][$day['date']] = ['name' => $day['name'], 'confirmed' => false];
                }
            }
        }
        foreach ($saved->where('municipality', '!=', '') as $holiday) {
            $days[$holiday->municipality][$holiday->holiday_date->toDateString()] = ['name' => $holiday->name, 'confirmed' => true];
        }
        if ($days === []) {
            return [];
        }
        $towns = Municipality::whereIn('code', array_map('strval', array_keys($days)))->with('localities:id,municipality_id,name')->get(['id', 'code', 'name']);

        return $dated->mapWithKeys(function (WorkOrder $order) use ($towns, $days): array {
            $town = $this->town($towns, $order->installation->site_city, $order->installation->site_postal_code);
            $from = $order->scheduled_start->toDateString();
            $to = $order->scheduled_end->copy()->subMicrosecond()->toDateString();

            return [$order->id => collect($town ? $days[$town->code] : [])->filter(fn (array $day, string $date) => $date >= $from && $date <= $to)->sortKeys()
                ->map(fn (array $day, string $date) => __($day['confirmed'] ? 'Local holiday in :town on :date: :name.' : 'Possible local holiday in :town on :date: :name. Check it.', [
                    'town' => $town->name, 'date' => CarbonImmutable::parse($date)->format('d/m/Y'), 'name' => $day['name'],
                ]))->values()->all()];
        })->filter()->all();
    }

    private function town(Collection $towns, string $city, ?string $postalCode): ?Municipality
    {
        $name = TownLookup::names($city)[0];
        $province = TownLookup::province($postalCode);
        $near = $towns->when($province, fn (Collection $towns) => $towns->filter(fn (Municipality $town) => str_starts_with($town->code, $province)));
        $found = $near->filter(fn (Municipality $town) => in_array($name, TownLookup::names($town->name), true));
        if ($found->isEmpty() && $province) {
            $found = $near->filter(fn (Municipality $town) => $town->localities->contains(fn ($locality) => in_array($name, TownLookup::names($locality->name), true)));
        }

        return $found->count() === 1 ? $found->first() : null;
    }
}
