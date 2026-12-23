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
use App\Support\TechnicianSkills;
use App\Support\Time\BusinessTime;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class TechnicianSchedule
{
    /**
     * A read-only decision; unknown must never be advertised as confirmed availability.
     *
     * unavailable: a blocking rule fails and nobody can confirm it.
     * warning: outside hours or over capacity; it can be confirmed with a recorded reason.
     * unknown: data is missing to decide; it can also be confirmed with a recorded reason.
     */
    public function availability(?int $userId, mixed $start, mixed $end, ?int $exceptOrderId = null, array $requiredSkills = [], ?string $serviceZone = null, ?int $exceptActivityId = null): array
    {
        try {
            $result = $this->assess($userId, $start, $end, $exceptOrderId, $requiredSkills, $serviceZone, $exceptActivityId);
        } catch (ValidationException $exception) {
            $result = ['blocks' => array_map(fn ($message) => ['message' => $message], array_merge(...array_values($exception->errors()))), 'warnings' => [], 'daily_load' => []];
        }
        $profile = $userId ? FieldServiceProfile::where('user_id', $userId)->first() : null;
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
     * @param  array<int, string>  $requiredSkills
     * @return array{blocks: array<int, array{field:string,message:string}>, warnings: array<int, array{type:string,field:string,message:string}>, daily_load: array<int, array<string, mixed>>}
     */
    private function assess(?int $userId, mixed $start, mixed $end, ?int $exceptOrderId, array $requiredSkills, ?string $serviceZone, ?int $exceptActivityId): array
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

        $profile = FieldServiceProfile::where('user_id', $userId)->first();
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

        $personId = User::whereKey($userId)->value('person_id');
        if ($personId) {
            $employment = HrEmploymentProfile::where('person_id', $personId)->first();
            if ($employment && ($employment->status !== 'active' || ($employment->start_date && $employment->start_date->gt($start->copy()->startOfDay())) || ($employment->end_date && $employment->end_date->lt($start->copy()->startOfDay())))) {
                $block('assigned_user_id', 'El técnico no tiene una relación laboral activa para esta fecha.');
            }
            if (HrLeaveRequest::where('person_id', $personId)->whereIn('status', ['pending', 'approved'])->whereDate('start_date', '<=', $end->copy()->subSecond()->toDateString())->whereDate('end_date', '>=', $start->toDateString())->exists()) {
                $block('assigned_user_id', 'El técnico tiene una ausencia aprobada o pendiente de resolver para esta fecha.');
            }
        }
        if (HrCalendarHoliday::whereDate('holiday_date', '>=', $start->toDateString())->whereDate('holiday_date', '<=', $end->copy()->subMicrosecond()->toDateString())->exists()) {
            $block('scheduled_start', __('The selected period includes a non-working holiday.'));
        }

        $dayStart = $start->copy()->startOfDay();
        $dayEnd = $end->copy()->subMicrosecond()->endOfDay()->addMicrosecond();
        $orders = WorkOrder::where('assigned_user_id', $userId)->whereNotIn('status', ['completed', 'cancelled'])
            ->when($exceptOrderId, fn ($q) => $q->whereKeyNot($exceptOrderId));
        $activities = CrmActivity::where('assigned_user_id', $userId)->whereNull('work_order_id')->whereNotIn('status', ['completed', 'cancelled'])
            ->when($exceptActivityId, fn ($q) => $q->whereKeyNot($exceptActivityId));
        $dated = (clone $orders)->whereInstant('scheduled_start', '<', $dayEnd)->whereInstant('scheduled_end', '>', $dayStart)
            ->orderBy('scheduled_start')->get(['id', 'number', 'scheduled_start', 'scheduled_end']);
        $visits = (clone $activities)->whereInstant('starts_at', '<', $dayEnd)->whereInstant('due_at', '>', $dayStart)->get(['id', 'starts_at', 'due_at']);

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
        $halfDated = fn ($query, string $from, string $to) => $query->where(fn ($q) => $q
            ->where(fn ($q) => $q->whereNull($to)->whereInstant($from, '>=', $dayStart)->whereInstant($from, '<', $dayEnd))
            ->orWhere(fn ($q) => $q->whereNull($from)->whereInstant($to, '>', $dayStart)->whereInstant($to, '<=', $dayEnd)));
        $incomplete = $halfDated(clone $orders, 'scheduled_start', 'scheduled_end')->exists()
            || $halfDated((clone $activities)->where(fn ($q) => $q->whereNotNull('starts_at')->orWhereIn('type', ['visit', 'meeting'])), 'starts_at', 'due_at')->exists();
        if ($incomplete) {
            $warn('unknown', 'scheduled_start', __('An existing assignment has an incomplete schedule. Availability cannot be confirmed.'));
        }

        if ($profile) {
            $exceeded = false;
            for ($day = $dayStart->copy(); $day->lt($end); $day->addDay()) {
                $occupied = $dated->sum(fn ($order) => $this->workingMinutes($profile, $order->scheduled_start, $order->scheduled_end, $day))
                    + $visits->sum(fn ($visit) => $this->workingMinutes($profile, $visit->starts_at, $visit->due_at, $day));
                $proposed = $this->workingMinutes($profile, $start, $end, $day);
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
    public function recordConfirmedWarnings(WorkOrder $order, array $warnings, string $reason, ?int $userId): void
    {
        if ($warnings === []) {
            return;
        }
        AuditLog::create(['user_id' => $userId, 'event' => 'schedule_warning_confirmed', 'auditable_type' => $order->getMorphClass(), 'auditable_id' => $order->id,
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

    /** @return array<int, true> */
    public function conflictIds(Collection $orders): array
    {
        $conflicts = [];
        $orders->whereNotIn('status', ['completed', 'cancelled'])
            ->filter(fn (WorkOrder $order) => $order->assigned_user_id && $order->scheduled_start && $order->scheduled_end)
            ->groupBy('assigned_user_id')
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
        $conflicts = $this->conflictIds($orders);
        foreach (array_keys($conflicts) as $orderId) {
            $issues[$orderId][] = ['type' => 'overlap', 'severity' => 'critical', 'message' => __('Schedule overlap')];
        }
        $profiles = FieldServiceProfile::whereIn('user_id', $orders->pluck('assigned_user_id')->filter()->unique())->get()->keyBy('user_id');
        $orders->filter(fn (WorkOrder $order) => $order->assigned_user_id && $order->scheduled_start)->groupBy(fn (WorkOrder $order) => $order->assigned_user_id.'-'.$order->scheduled_start->toDateString())
            ->each(function (Collection $dayOrders) use (&$issues, $profiles): void {
                $profile = $profiles->get($dayOrders->first()->assigned_user_id);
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
