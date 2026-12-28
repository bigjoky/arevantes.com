<?php

namespace App\Services\Work;

use App\Models\ExternalWorker;
use App\Models\HrCalendarHoliday;
use App\Models\HrEmploymentProfile;
use App\Models\HrLeaveRequest;
use App\Models\Person;
use App\Models\WorkOrder;
use App\Models\WorkOrderCrewMember;
use App\Services\Holidays\HolidayCalendar;
use App\Support\Time\BusinessTime;
use Illuminate\Support\Collection;

/**
 * What is known about people who go to jobs without an account. They have no working hours here, so
 * only what surely prevents them from going is told: other work, absences, contract and holidays.
 */
class OutsiderSchedule
{
    public function __construct(private HolidayCalendar $calendar) {}

    /**
     * @param  array<int, string>  $keys
     * @return array<string, array<int, string>> The reasons against each one; empty when none is known.
     */
    public function blocks(array $keys, mixed $start, mixed $end, ?int $exceptOrderId = null, ?array $facts = null): array
    {
        $none = array_fill_keys($keys, []);
        if ($keys === [] || ! $start || ! $end) {
            return $none;
        }
        $start = BusinessTime::parse($start, 'scheduled_start');
        $end = BusinessTime::parse($end, 'scheduled_end');
        if ($end->lessThanOrEqualTo($start)) {
            return $none;
        }
        $facts ??= $this->facts($keys, $start, $end);
        $firstDay = $start->toDateString();
        $lastDay = $end->copy()->subMicrosecond()->toDateString();
        foreach ($keys as $key) {
            [$kind, $id] = explode(':', $key);
            if ($kind === 'person') {
                $employment = $facts['employments']->get((int) $id);
                if ($employment && ($employment->status !== 'active' || ($employment->start_date && $employment->start_date->toDateString() > $firstDay) || ($employment->end_date && $employment->end_date->toDateString() < $lastDay))) {
                    $none[$key][] = __('This person has no active employment on this date.');
                }
                if ($facts['leaves']->get((int) $id, collect())->contains(fn ($leave) => $leave->start_date->toDateString() <= $lastDay && $leave->end_date->toDateString() >= $firstDay)) {
                    $none[$key][] = __('This person has an approved or pending absence on this date.');
                }
                if (HrCalendarHoliday::among($facts['holidays'], $facts['towns'][(int) $id], $firstDay, $lastDay)) {
                    $none[$key][] = __('The work cannot start or end on a holiday.');
                }
            }
            $conflict = $facts['orders']->first(fn (WorkOrder $order) => $order->id !== $exceptOrderId && in_array($key, $order->outsiders(), true)
                && $order->scheduled_start->lt($end) && $order->scheduled_end->gt($start));
            if ($conflict) {
                $none[$key][] = __('Already goes to :number from :start to :end.', ['number' => $conflict->number,
                    'start' => $conflict->scheduled_start->format('d/m/Y H:i'), 'end' => $conflict->scheduled_end->format('d/m/Y H:i')]);
            }
        }

        return $none;
    }

    /** Everything the rules read about these people in a period, in a fixed number of queries. */
    public function facts(array $keys, $from, $to): array
    {
        $people = $this->ids($keys, 'person');
        $external = $this->ids($keys, 'external');
        [$first, $last] = [$from->toDateString(), $to->toDateString()];

        return [
            'employments' => $people === [] ? collect() : HrEmploymentProfile::whereIn('person_id', $people)->orderByDesc('id')->get()->keyBy('person_id'),
            'leaves' => $people === [] ? collect() : HrLeaveRequest::whereIn('person_id', $people)->whereIn('status', ['pending', 'approved'])
                ->whereDate('start_date', '<=', $last)->whereDate('end_date', '>=', $first)->get(['id', 'person_id', 'start_date', 'end_date'])->groupBy('person_id'),
            'towns' => $people === [] ? [] : $this->calendar->towns($people),
            'holidays' => $people === [] ? collect() : HrCalendarHoliday::between($first, $last)->get(['id', 'holiday_date', 'municipality', 'regions']),
            'orders' => WorkOrder::query()->whereNotIn('status', ['completed', 'cancelled'])
                ->whereInstant('scheduled_start', '<', $to)->whereInstant('scheduled_end', '>', $from)
                ->whereHas('crew', fn ($crew) => $crew->where(fn ($q) => $q->whereIn('person_id', $people)->orWhereIn('external_worker_id', $external)))
                ->with('crew:id,work_order_id,user_id,person_id,external_worker_id')->orderBy('scheduled_start')
                ->get(['id', 'number', 'assigned_user_id', 'scheduled_start', 'scheduled_end']),
        ];
    }

    /**
     * @param  array<int, string>  $keys
     * @return Collection<string, string>
     */
    public function names(array $keys): Collection
    {
        return Person::withTrashed()->whereKey($this->ids($keys, 'person'))->get(['id', 'first_name', 'last_name', 'company_name'])
            ->mapWithKeys(fn (Person $person) => ["person:$person->id" => WorkOrderCrewMember::personName($person)])
            ->union(ExternalWorker::whereKey($this->ids($keys, 'external'))->get()->mapWithKeys(fn (ExternalWorker $worker) => ["external:$worker->id" => $worker->displayName()]))
            ->toBase();
    }

    /** Two jobs saved at once cannot both take the same person. */
    public function lock(array $keys): void
    {
        foreach ([[Person::class, 'person'], [ExternalWorker::class, 'external']] as [$model, $kind]) {
            if ($ids = $this->ids($keys, $kind)) {
                $model::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get(['id']);
            }
        }
    }

    /** @return array<int, int> */
    private function ids(array $keys, string $kind): array
    {
        return collect($keys)->filter(fn (string $key) => str_starts_with($key, "$kind:"))->map(fn (string $key) => (int) substr($key, strlen($kind) + 1))->unique()->sort()->values()->all();
    }
}
