<?php

namespace App\Services\Work;

use App\Models\AuditLog;
use App\Models\CrmActivity;
use App\Models\FieldServiceProfile;
use App\Models\HrCalendarHoliday;
use App\Models\HrEmploymentProfile;
use App\Models\HrLeaveRequest;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderCrewMember;
use App\Services\Holidays\HolidayCalendar;
use App\Support\TechnicianSkills;
use App\Support\Time\BusinessTime;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class TechnicianSchedule
{
    public function __construct(private OutsiderSchedule $outsiders, private HolidayCalendar $calendar) {}

    /**
     * A read-only decision; unknown must never be advertised as confirmed availability.
     *
     * unavailable: a blocking rule fails and nobody can confirm it.
     * warning: outside hours or over capacity; it can be confirmed with a recorded reason.
     * unknown: data is missing to decide; it can also be confirmed with a recorded reason.
     */
    public function availability(?int $userId, mixed $start, mixed $end, ?int $exceptOrderId = null, array $requiredSkills = [], ?string $serviceZone = null, ?int $exceptActivityId = null, ?array $facts = null): array
    {
        try {
            $result = $this->assess($userId, $start, $end, $exceptOrderId, $requiredSkills, $serviceZone, $exceptActivityId, $facts);
        } catch (ValidationException $exception) {
            $result = ['blocks' => array_map(fn ($message) => ['message' => $message], array_merge(...array_values($exception->errors()))), 'warnings' => [], 'daily_load' => []];
        }
        $profile = $this->profile($userId, $facts);
        $blocks = array_column($result['blocks'], 'message');
        $warnings = $result['warnings'];
        if ($blocks === [] && $warnings === [] && (! $userId || ! $start || ! $end || $profile?->weekly_schedule === null)) {
            $warnings[] = ['type' => 'unknown', 'message' => __('Working hours are not configured. Availability cannot be confirmed.')];
        }
        $status = match (true) {
            $blocks !== [] => 'unavailable',
            $warnings === [] => 'available',
            collect($warnings)->contains('type', 'limit') => 'warning',
            default => 'unknown',
        };

        return ['status' => $status, 'issues' => [...$blocks, ...array_column($warnings, 'message')], 'timezone' => BusinessTime::zone(),
            'daily_capacity_minutes' => $profile?->daily_capacity_minutes, 'daily_load' => $result['daily_load'],
            'required_skills' => array_map(TechnicianSkills::label(...), $requiredSkills)];
    }

    /**
     * The same decision for every dated and assigned order of a calendar, reading the data once
     * for all of them so the number of queries does not grow with the orders.
     *
     * @param  Collection<int, WorkOrder>  $orders
     * @return array<int, array<string, mixed>>
     */
    public function availabilityForMany(Collection $orders): array
    {
        (new EloquentCollection($orders))->loadMissing(WorkOrderCrewMember::NAMES);
        $dated = $orders->filter(fn (WorkOrder $order) => $order->team() !== [] && $order->scheduled_start && $order->scheduled_end);
        if ($dated->isEmpty()) {
            return [];
        }
        $userIds = $dated->flatMap(fn (WorkOrder $order) => $order->people())->unique()->values()->all();
        [$from, $to] = [$dated->min('scheduled_start')->copy()->startOfDay(), $dated->max('scheduled_end')->copy()->endOfDay()->addMicrosecond()];
        $outsiders = $dated->flatMap(fn (WorkOrder $order) => $order->outsiders())->unique()->values()->all();
        $outsiderFacts = $outsiders === [] ? null : $this->outsiders->facts($outsiders, $from, $to);
        $facts = [
            ...$this->facts($userIds, $from, $to),
            'profiles' => FieldServiceProfile::whereIn('user_id', $userIds)->get()->keyBy('user_id'),
        ];

        return $dated->mapWithKeys(function (WorkOrder $order) use ($facts, $outsiderFacts): array {
            // The required skills are asked of the person in charge; the rest only need to be free.
            $decision = $order->assigned_user_id
                ? $this->availability($order->assigned_user_id, $order->scheduled_start, $order->scheduled_end, $order->id, $order->required_skills ?? [], $order->service_zone, facts: $facts)
                : ['status' => 'available', 'issues' => []];
            foreach ($order->companions() as $userId) {
                $other = $this->availability($userId, $order->scheduled_start, $order->scheduled_end, $order->id, [], $order->service_zone, facts: $facts);
                $name = $order->crew->firstWhere('user_id', $userId)?->user?->name;
                $decision['issues'] = [...$decision['issues'], ...array_map(fn (string $issue) => "$name: $issue", $other['issues'])];
                $decision['status'] = self::worst($decision['status'], $other['status']);
            }
            foreach ($this->outsiders->blocks($order->outsiders(), $order->scheduled_start, $order->scheduled_end, $order->id, $outsiderFacts) as $key => $blocks) {
                $name = $order->crew->firstWhere('key', $key)?->name;
                $decision['issues'] = [...$decision['issues'], ...array_map(fn (string $issue) => "$name: $issue", $blocks)];
                $decision['status'] = self::worst($decision['status'], $blocks === [] ? 'available' : 'unavailable');
            }

            return [$order->id => $decision];
        })->all();
    }

    /**
     * Who could go along to a job in that period; the required skills are only asked of the person in charge.
     *
     * People without an account are "free" when nothing against is known: their hours are not kept here.
     *
     * @return array<int, array{key:string,name:string,status:string,issues:array<int, string>}>
     */
    public function companionDecisions(mixed $start, mixed $end, ?string $serviceZone = null, ?int $exceptOrderId = null): array
    {
        $candidates = WorkOrderCrew::candidates();
        $blocks = $this->outsiders->blocks(array_values(array_filter(array_column($candidates, 'key'), fn (string $key) => ! str_starts_with($key, 'user:'))), $start, $end, $exceptOrderId);

        return array_map(fn (array $person): array => ['key' => $person['key'], 'name' => $person['name'], ...isset($blocks[$person['key']])
            ? ['status' => $blocks[$person['key']] === [] ? 'free' : 'unavailable', 'issues' => $blocks[$person['key']]]
            : array_intersect_key($this->availability((int) substr($person['key'], 5), $start, $end, $exceptOrderId, [], $serviceZone), ['status' => 1, 'issues' => 1])], $candidates);
    }

    private static function worst(string $one, string $other): string
    {
        $order = ['available', 'unknown', 'warning', 'unavailable'];

        return $order[max(array_search($one, $order, true), array_search($other, $order, true))];
    }

    private function profile(?int $userId, ?array $facts): ?FieldServiceProfile
    {
        return match (true) {
            ! $userId => null,
            $facts !== null => $facts['profiles']->get($userId),
            default => FieldServiceProfile::where('user_id', $userId)->first(),
        };
    }

    /** Everything the availability rules read about these people between two whole days. */
    private function facts(array $userIds, $from, $to): array
    {
        $persons = User::whereKey($userIds)->pluck('person_id', 'id');
        $personIds = $persons->filter()->values();
        $lastDay = $to->copy()->subMicrosecond()->toDateString();
        // Dated work that touches the period, plus half-dated work whose only date falls in it.
        $inPeriod = fn ($query, string $start, string $end) => $query->where(fn ($q) => $q
            ->where(fn ($q) => $q->whereInstant($start, '<', $to)->whereInstant($end, '>', $from))
            ->orWhere(fn ($q) => $q->whereNull($end)->whereInstant($start, '>=', $from)->whereInstant($start, '<', $to))
            ->orWhere(fn ($q) => $q->whereNull($start)->whereInstant($end, '>', $from)->whereInstant($end, '<=', $to)));

        return [
            'persons' => $persons,
            'employments' => $personIds->isEmpty() ? collect() : HrEmploymentProfile::whereIn('person_id', $personIds)->orderByDesc('id')->get()->keyBy('person_id'),
            'leaves' => $personIds->isEmpty() ? collect() : HrLeaveRequest::whereIn('person_id', $personIds)->whereIn('status', ['pending', 'approved'])
                ->whereDate('start_date', '<=', $lastDay)->whereDate('end_date', '>=', $from->toDateString())->get(['id', 'person_id', 'start_date', 'end_date'])->groupBy('person_id'),
            'towns' => $this->calendar->towns($personIds),
            'holidays' => HrCalendarHoliday::between($from->toDateString(), $lastDay)->get(['id', 'holiday_date', 'municipality', 'regions']),
            'orders' => $this->byPerson($inPeriod(WorkOrder::involving($userIds)->whereNotIn('status', ['completed', 'cancelled']), 'scheduled_start', 'scheduled_end')
                ->with('crew:id,work_order_id,user_id')->orderBy('scheduled_start')->get(['id', 'number', 'assigned_user_id', 'scheduled_start', 'scheduled_end'])),
            'activities' => $inPeriod(CrmActivity::whereIn('assigned_user_id', $userIds)->whereNull('work_order_id')->whereNotIn('status', ['completed', 'cancelled']), 'starts_at', 'due_at')
                ->get(['id', 'type', 'assigned_user_id', 'starts_at', 'due_at'])->groupBy('assigned_user_id'),
        ];
    }

    /**
     * The orders of each user, so work done as part of a team counts like work in charge; with
     * everyone, also those of people without an account, each one under their key.
     *
     * @param  Collection<int, WorkOrder>  $orders
     * @return Collection<int|string, Collection<int, WorkOrder>>
     */
    private function byPerson(Collection $orders, bool $everyone = false): Collection
    {
        $people = [];
        foreach ($orders as $order) {
            foreach ($everyone ? $order->team() : $order->people() as $person) {
                $people[$person][] = $order;
            }
        }

        return collect($people)->map(fn (array $items) => collect($items));
    }

    public function vehicleAwareAvailability(?int $userId, mixed $start, mixed $end, ?int $exceptOrderId = null, array $requiredSkills = [], ?string $serviceZone = null, ?int $exceptActivityId = null): array
    {
        $decision = $this->availability($userId, $start, $end, $exceptOrderId, $requiredSkills, $serviceZone, $exceptActivityId);
        if ($decision['status'] !== 'unavailable' && ! $this->hasStaffRecord($userId)) {
            $decision['status'] = $decision['status'] === 'available' ? 'unknown' : $decision['status'];
            $decision['issues'][] = $this->missingStaffRecordMessage();
        }

        return $decision;
    }

    /**
     * Blocking rules always throw. Warnings throw too unless the caller has a person's explicit
     * confirmation; accepted warnings are returned so the caller can record them with the reason.
     *
     * @param  array<int, string>  $requiredSkills
     * @return array<int, string>
     */
    public function assertAvailable(?int $userId, mixed $start, mixed $end, ?int $exceptOrderId = null, array $requiredSkills = [], ?string $serviceZone = null, ?int $exceptActivityId = null, bool $acceptWarnings = false): array
    {
        $result = $this->assess($userId, $start, $end, $exceptOrderId, $requiredSkills, $serviceZone, $exceptActivityId);
        $byField = fn (array $issues): array => collect($issues)->groupBy('field')->map(fn ($items) => $items->pluck('message')->all())->all();
        if ($result['blocks'] !== []) {
            throw ValidationException::withMessages($byField($result['blocks']));
        }
        if ($result['warnings'] !== [] && ! $acceptWarnings) {
            throw ScheduleWarningException::withMessages($byField($result['warnings']));
        }

        return array_column($result['warnings'], 'message');
    }

    /**
     * Runs every check before asking, so a person confirms all the warnings and not only the first.
     *
     * @param  \Closure(): array<int, string>  ...$checks
     * @return array<int, string>
     */
    public function assertAll(\Closure ...$checks): array
    {
        $accepted = [];
        $warnings = [];
        foreach ($checks as $check) {
            try {
                array_push($accepted, ...$check());
            } catch (ScheduleWarningException $exception) {
                $warnings = array_merge_recursive($warnings, $exception->errors());
            }
        }
        if ($warnings !== []) {
            throw ScheduleWarningException::withMessages($warnings);
        }

        return array_values(array_unique($accepted));
    }

    /**
     * The same check for the person in charge and the rest of the team, telling everything at once.
     * Only the person in charge needs the required skills.
     *
     * @param  array<int, int>  $companions
     * @param  array<int, string>  $requiredSkills
     * @param  array<int, string>  $outsiders  Keys of those who go without an account.
     * @return array<int, string>
     */
    public function assertTeamAvailable(?int $responsible, array $companions, mixed $start, mixed $end, ?int $exceptOrderId = null, array $requiredSkills = [], ?string $serviceZone = null, bool $acceptWarnings = false, ?int $exceptActivityId = null, array $outsiders = []): array
    {
        $names = $companions === [] ? collect() : User::whereKey($companions)->pluck('name', 'id');
        $blocks = [];
        $warnings = [];
        $accepted = [];
        foreach ([$responsible, ...array_diff($companions, [$responsible])] as $userId) {
            $named = fn (array $messages) => array_map(fn (string $message) => $userId === $responsible ? $message : $names->get($userId).': '.$message, $messages);
            try {
                array_push($accepted, ...$named($this->assertAvailable($userId, $start, $end, $exceptOrderId, $userId === $responsible ? $requiredSkills : [], $serviceZone, $exceptActivityId, $acceptWarnings)));
            } catch (ScheduleWarningException $exception) {
                $warnings = array_merge_recursive($warnings, array_map($named, $exception->errors()));
            } catch (ValidationException $exception) {
                $blocks = array_merge_recursive($blocks, array_map($named, $exception->errors()));
            }
        }
        $outsiderNames = $outsiders === [] ? collect() : $this->outsiders->names($outsiders);
        foreach ($this->outsiders->blocks($outsiders, $start, $end, $exceptOrderId) as $key => $messages) {
            foreach ($messages as $message) {
                $blocks['scheduled_start'][] = $outsiderNames->get($key).': '.$message;
            }
        }
        if ($blocks !== []) {
            throw ValidationException::withMessages($blocks);
        }
        if ($warnings !== []) {
            throw ScheduleWarningException::withMessages($warnings);
        }

        return $accepted;
    }

    /**
     * @param  array<int, string>  $requiredSkills
     * @return array{blocks: array<int, array{field:string,message:string}>, warnings: array<int, array{type:string,field:string,message:string}>, daily_load: array<int, array<string, mixed>>}
     */
    private function assess(?int $userId, mixed $start, mixed $end, ?int $exceptOrderId, array $requiredSkills, ?string $serviceZone, ?int $exceptActivityId, ?array $facts = null): array
    {
        $blocks = [];
        $warnings = [];
        $dailyLoad = [];
        $result = function () use (&$blocks, &$warnings, &$dailyLoad): array {
            return ['blocks' => $blocks, 'warnings' => $warnings, 'daily_load' => $dailyLoad];
        };
        $block = function (string $field, string $message) use (&$blocks): void {
            $blocks[] = ['field' => $field, 'message' => $message];
        };
        $warn = function (string $type, string $field, string $message) use (&$warnings): void {
            $warnings[] = ['type' => $type, 'field' => $field, 'message' => $message];
        };
        if (! $userId) {
            return $result();
        }

        $profile = $this->profile($userId, $facts);
        if ($profile && ! $profile->is_available) {
            $block('assigned_user_id', __('This technician is not available for field service.'));
        }
        $missingSkills = array_values(array_diff($requiredSkills, $profile?->skills ?? []));
        if ($missingSkills !== []) {
            $block('assigned_user_id', __('Technician lacks required skills: :skills.', ['skills' => implode(', ', array_map(TechnicianSkills::label(...), $missingSkills))]));
        }
        if ($serviceZone && filled($profile?->service_zones) && ! in_array($serviceZone, $profile->service_zones, true)) {
            $block('assigned_user_id', __('Technician does not cover service zone :zone.', ['zone' => $serviceZone]));
        }

        if (! $start && ! $end) {
            return $result();
        }
        if (! $start || ! $end) {
            $block('scheduled_start', __('The assignment must include both a start and an end.'));

            return $result();
        }

        $start = BusinessTime::parse($start, 'scheduled_start');
        $end = BusinessTime::parse($end, 'scheduled_end');
        if ($end->lessThanOrEqualTo($start)) {
            $block('scheduled_end', __('The scheduled end must be after the scheduled start.'));

            return $result();
        }
        if ($start->diffInDays($end) > 31) {
            $block('scheduled_end', __('An intervention cannot exceed 31 days.'));

            return $result();
        }

        $dayStart = $start->copy()->startOfDay();
        $dayEnd = $end->copy()->subMicrosecond()->endOfDay()->addMicrosecond();
        $facts ??= $this->facts([$userId], $dayStart, $dayEnd);
        $firstDay = $start->toDateString();
        $personId = $facts['persons']->get($userId);
        if ($personId) {
            $employment = $facts['employments']->get($personId);
            if ($employment && ($employment->status !== 'active' || ($employment->start_date && $employment->start_date->gt($dayStart)) || ($employment->end_date && $employment->end_date->lt($dayStart)))) {
                $block('assigned_user_id', 'El técnico no tiene una relación laboral activa para esta fecha.');
            }
            $lastLeaveDay = $end->copy()->subSecond()->toDateString();
            if ($facts['leaves']->get($personId, collect())->contains(fn ($leave) => $leave->start_date->toDateString() <= $lastLeaveDay && $leave->end_date->toDateString() >= $firstDay)) {
                $block('assigned_user_id', 'El técnico tiene una ausencia aprobada o pendiente de resolver para esta fecha.');
            }
        }
        $lastDay = $end->copy()->subMicrosecond()->toDateString();
        $town = $facts['towns'][$personId ?? 0];
        // A holiday in the middle is a day off, like a weekend; nobody starts or finishes a job on one.
        if (HrCalendarHoliday::among($facts['holidays'], $town, $firstDay, $lastDay)) {
            $block('scheduled_start', __('The work cannot start or end on a holiday.'));
        }

        $orders = $facts['orders']->get($userId, collect())->where('id', '!=', $exceptOrderId);
        $activities = $facts['activities']->get($userId, collect())->where('id', '!=', $exceptActivityId);
        $dated = $orders->filter(fn ($order) => $order->scheduled_start && $order->scheduled_end && $order->scheduled_start->lt($dayEnd) && $order->scheduled_end->gt($dayStart));
        $visits = $activities->filter(fn ($visit) => $visit->starts_at && $visit->due_at && $visit->starts_at->lt($dayEnd) && $visit->due_at->gt($dayStart));

        $conflict = $dated->first(fn ($order) => $order->scheduled_start->lt($end) && $order->scheduled_end->gt($start));
        if ($conflict) {
            $block('scheduled_start', __('This technician is already assigned to :number from :start to :end.', [
                'number' => $conflict->number,
                'start' => $conflict->scheduled_start->format('d/m/Y H:i'),
                'end' => $conflict->scheduled_end->format('d/m/Y H:i'),
            ]));
        }
        if ($visits->contains(fn ($visit) => $visit->starts_at->lt($end) && $visit->due_at->gt($start))) {
            $block('scheduled_start', __('This technician has another scheduled visit or activity during this period.'));
        }

        // Work without any date says nothing about these days; only a half-dated assignment on them does.
        $halfDated = fn ($from, $to): bool => $from ? ! $to && $from->gte($dayStart) && $from->lt($dayEnd) : $to && $to->gt($dayStart) && $to->lte($dayEnd);
        $incomplete = $orders->contains(fn ($order) => $halfDated($order->scheduled_start, $order->scheduled_end))
            || $activities->contains(fn ($visit) => ($visit->starts_at || in_array($visit->type, ['visit', 'meeting'], true)) && $halfDated($visit->starts_at, $visit->due_at));
        if ($incomplete) {
            $warn('unknown', 'scheduled_start', __('An existing assignment has an incomplete schedule. Availability cannot be confirmed.'));
        }

        if ($profile) {
            $exceeded = false;
            for ($day = $dayStart->copy(); $day->lt($end); $day->addDay()) {
                $holiday = HrCalendarHoliday::among($facts['holidays'], $town, $day->toDateString());
                $occupied = $holiday ? 0 : $dated->sum(fn ($order) => $this->workingMinutes($profile, $order->scheduled_start, $order->scheduled_end, $day))
                    + $visits->sum(fn ($visit) => $this->workingMinutes($profile, $visit->starts_at, $visit->due_at, $day));
                $proposed = $holiday ? 0 : $this->workingMinutes($profile, $start, $end, $day);
                $dailyLoad[] = ['date' => $day->toDateString(), 'occupied_minutes' => (int) round($occupied), 'proposed_minutes' => (int) round($proposed), 'capacity_minutes' => $profile->daily_capacity_minutes];
                $exceeded = $exceeded || ($proposed > 0 && $occupied + $proposed > $profile->daily_capacity_minutes);
            }
            if ($exceeded) {
                $warn('limit', 'scheduled_start', __('Assignment exceeds the technician daily capacity of :minutes minutes.', ['minutes' => $profile->daily_capacity_minutes]));
            }
        }
        if ($profile?->weekly_schedule === null) {
            $warn('unknown', 'assigned_user_id', __('Working hours are not configured. Availability cannot be confirmed.'));
        } elseif (! $this->startsAndEndsInWorkingHours($profile, $start, $end)) {
            $warn('limit', 'scheduled_start', __('The selected period is outside configured working hours.'));
        }

        return $result();
    }

    /** Nights, breaks and rest days between both ends are not work, so only the ends must fall in a shift. */
    private function startsAndEndsInWorkingHours(FieldServiceProfile $profile, $start, $end): bool
    {
        $starts = collect($this->shifts($profile, $start->copy()->startOfDay()))->contains(fn ($shift) => $start->gte($shift[0]) && $start->lt($shift[1]));
        $ends = collect($this->shifts($profile, $end->copy()->subMicrosecond()->startOfDay()))->contains(fn ($shift) => $end->gt($shift[0]) && $end->lte($shift[1]));

        return $starts && $ends;
    }

    /** Minutes of an assignment that count as work on a day: those inside the shifts configured for it. */
    private function workingMinutes(FieldServiceProfile $profile, $start, $end, $day): float
    {
        $minutes = fn ($from, $to) => max(0, $start->max($from)->diffInMinutes($end->min($to), false));
        if ($profile->weekly_schedule === null) {
            // Without shifts the night cannot be told from work; never count more than one full day.
            return min($profile->daily_capacity_minutes, $minutes($day, $day->copy()->addDay()));
        }

        return collect($this->shifts($profile, $day))->sum(fn ($shift) => $minutes($shift[0], $shift[1]));
    }

    /** @return array<int, array{0:mixed,1:mixed}> */
    private function shifts(FieldServiceProfile $profile, $day): array
    {
        $shifts = [];
        foreach ($profile->weekly_schedule[(string) $day->isoWeekday()] ?? [] as $slot) {
            // Enumerate DST boundaries explicitly; ambiguous or nonexistent boundaries are unsafe.
            $opens = BusinessTime::candidates($day->toDateString().' '.$slot['start']);
            $closes = BusinessTime::candidates($slot['end'] === '24:00' ? $day->copy()->addDay()->toDateString().' 00:00' : $day->toDateString().' '.$slot['end']);
            if (count($opens) === 1 && count($closes) === 1) {
                $shifts[] = [$opens[0], $closes[0]];
            }
        }

        return $shifts;
    }

    /** @return array<int, string> Accepted warnings, to be recorded by the caller. */
    public function assertStaffRecord(?int $userId, bool $acceptWarnings = false): array
    {
        if (! $userId || $this->hasStaffRecord($userId)) {
            return [];
        }
        if (! $acceptWarnings) {
            throw ScheduleWarningException::withMessages(['assigned_user_id' => $this->missingStaffRecordMessage()]);
        }

        return [$this->missingStaffRecordMessage()];
    }

    private function hasStaffRecord(?int $userId): bool
    {
        return ! $userId || User::whereKey($userId)->whereHas('staffProfile', fn ($q) => $q->where('category', 'staff'))->exists();
    }

    private function missingStaffRecordMessage(): string
    {
        return __('The assignee has no linked staff record. Absences cannot be checked.');
    }

    /**
     * Who confirmed what, and why: the only trace of planning beyond a warning.
     *
     * @param  array<int, string>  $warnings
     */
    public function recordConfirmedWarnings(WorkOrder|CrmActivity $planned, array $warnings, string $reason, ?int $userId): void
    {
        if ($warnings === []) {
            return;
        }
        AuditLog::create(['user_id' => $userId, 'event' => 'schedule_warning_confirmed', 'auditable_type' => $planned->getMorphClass(), 'auditable_id' => $planned->id,
            'new_values' => ['reason' => $reason, 'warnings' => array_values(array_unique($warnings))]]);
    }

    /** @param array<int, int|null|string> $userIds */
    public function lockTechnicians(array $userIds): void
    {
        User::query()
            ->whereKey(collect($userIds)->filter()->map(fn ($id) => (int) $id)->unique()->sort()->values())
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id']);
    }

    /** @param array<int, string> $keys */
    public function lockOutsiders(array $keys): void
    {
        $this->outsiders->lock($keys);
    }

    /** @return array<int, true> */
    public function conflictIds(Collection $orders): array
    {
        $conflicts = [];
        $this->byPerson($orders->whereNotIn('status', ['completed', 'cancelled'])
            ->filter(fn (WorkOrder $order) => $order->scheduled_start && $order->scheduled_end), true)
            ->each(function (Collection $technicianOrders) use (&$conflicts): void {
                $items = $technicianOrders->sortBy('scheduled_start')->values();
                foreach ($items as $position => $order) {
                    foreach ($items->slice($position + 1) as $candidate) {
                        if ($candidate->scheduled_start >= $order->scheduled_end) {
                            break;
                        }
                        if ($candidate->scheduled_end > $order->scheduled_start) {
                            $conflicts[$order->id] = true;
                            $conflicts[$candidate->id] = true;
                        }
                    }
                }
            });

        return $conflicts;
    }

    /** @return array<int, array<int, array{type:string,severity:string,message:string}>> */
    public function planningIssues(Collection $orders): array
    {
        $issues = [];
        (new EloquentCollection($orders))->loadMissing('crew');
        $conflicts = $this->conflictIds($orders);
        foreach (array_keys($conflicts) as $orderId) {
            $issues[$orderId][] = ['type' => 'overlap', 'severity' => 'critical', 'message' => __('Schedule overlap')];
        }
        $profiles = FieldServiceProfile::whereIn('user_id', $orders->flatMap(fn (WorkOrder $order) => $order->people())->unique())->get()->keyBy('user_id');
        $this->byPerson($orders->filter(fn (WorkOrder $order) => (bool) $order->scheduled_start))
            ->flatMap(fn (Collection $own, int $userId) => $own->groupBy(fn (WorkOrder $order) => $order->scheduled_start->toDateString())->map(fn (Collection $day) => [$userId, $day])->values())
            ->each(function (array $personDay) use (&$issues, $profiles): void {
                [$userId, $dayOrders] = $personDay;
                $profile = $profiles->get($userId);
                if (! $profile) {
                    return;
                }
                $day = $dayOrders->first()->scheduled_start->copy()->startOfDay();
                $minutes = $dayOrders->sum(fn (WorkOrder $order) => $order->scheduled_end ? $this->workingMinutes($profile, $order->scheduled_start, $order->scheduled_end, $day) : ($order->estimated_duration_minutes ?? 0));
                if ($minutes > $profile->daily_capacity_minutes) {
                    foreach ($dayOrders as $order) {
                        $issues[$order->id][] = ['type' => 'capacity', 'severity' => 'warning', 'message' => __('Daily capacity exceeded')];
                    }
                }
                $dayOrders->sortBy('scheduled_start')->values()->each(function (WorkOrder $order, int $index) use ($dayOrders, $profile, &$issues): void {
                    if ($index === 0) {
                        return;
                    }
                    $previous = $dayOrders->sortBy('scheduled_start')->values()->get($index - 1);
                    $distance = $this->distanceKm($previous->installation, $order->installation);
                    if ($distance !== null && $distance > $profile->max_travel_km) {
                        $message = __('Excessive travel: :distance km between consecutive jobs', ['distance' => round($distance)]);
                        $issues[$previous->id][] = ['type' => 'travel', 'severity' => 'warning', 'message' => $message];
                        $issues[$order->id][] = ['type' => 'travel', 'severity' => 'warning', 'message' => $message];
                    }
                });
            });
        foreach ($orders as $order) {
            $profile = $profiles->get($order->assigned_user_id);
            $missing = array_values(array_diff($order->required_skills ?? [], $profile?->skills ?? []));
            if ($missing !== []) {
                $issues[$order->id][] = ['type' => 'skills', 'severity' => 'critical', 'message' => __('Missing skills: :skills', ['skills' => implode(', ', array_map(TechnicianSkills::label(...), $missing))])];
            }
            if ($order->installation?->materialRequirements?->isNotEmpty() && $order->stockReservations?->where('status', 'active')->isEmpty()) {
                $issues[$order->id][] = ['type' => 'materials', 'severity' => 'warning', 'message' => __('Materials pending')];
            }
        }

        return $issues;
    }

    private function distanceKm(mixed $from, mixed $to): ?float
    {
        if (! $from?->site_latitude || ! $from?->site_longitude || ! $to?->site_latitude || ! $to?->site_longitude) {
            return null;
        }
        $earthRadius = 6371;
        $latitudeDelta = deg2rad((float) $to->site_latitude - (float) $from->site_latitude);
        $longitudeDelta = deg2rad((float) $to->site_longitude - (float) $from->site_longitude);
        $a = sin($latitudeDelta / 2) ** 2
            + cos(deg2rad((float) $from->site_latitude)) * cos(deg2rad((float) $to->site_latitude)) * sin($longitudeDelta / 2) ** 2;

        return $earthRadius * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
