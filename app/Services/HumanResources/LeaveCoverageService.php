<?php

namespace App\Services\HumanResources;

use App\Models\HrLeaveRequest;
use App\Models\Person;
use App\Models\WorkOrder;
use App\Services\Security\AssignedRecordAccess;
use App\Services\Work\WorkOrderCrew;
use App\Services\Work\WorkOrderRescheduler;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class LeaveCoverageService
{
    /** @return Collection<int, WorkOrder> */
    public function conflicts(HrLeaveRequest $leave): Collection
    {
        $userId = $leave->person->user?->id;

        return WorkOrder::query()
            ->where(fn ($query) => $query->whereHas('crew', fn ($crew) => $crew->where('person_id', $leave->person_id))
                ->when($userId, fn ($query) => $query->orWhere(fn ($query) => $query->involving($userId))))
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->where('scheduled_start', '<=', $leave->end_date->endOfDay())
            ->where(function ($query) use ($leave) {
                $query->whereNull('scheduled_end')
                    ->orWhere('scheduled_end', '>=', $leave->start_date->startOfDay());
            })
            ->orderBy('scheduled_start')
            ->get();
    }

    public function assertSubstituteAvailable(Person $substitute, HrLeaveRequest $leave): void
    {
        if (! $substitute->user) {
            throw ValidationException::withMessages([
                'substitute_person_id' => __('The substitute needs an active system account before work can be reassigned.'),
            ]);
        }
        if ($substitute->employmentProfile && $substitute->employmentProfile->status !== 'active') {
            throw ValidationException::withMessages([
                'substitute_person_id' => __('The selected substitute does not have an active employment profile.'),
            ]);
        }
        $overlaps = $substitute->leaveRequests()
            ->whereIn('status', ['pending', 'approved'])
            ->whereDate('start_date', '<=', $leave->end_date)
            ->whereDate('end_date', '>=', $leave->start_date)
            ->exists();
        if ($overlaps) {
            throw ValidationException::withMessages([
                'substitute_person_id' => __('The selected substitute is not available for the full absence period.'),
            ]);
        }
    }

    /** @param Collection<int, WorkOrder> $orders */
    public function reassign(Collection $orders, Person $substitute, ?Person $absent = null): void
    {
        if ($orders->isEmpty()) {
            return;
        }
        $actor = auth()->user();
        abort_unless($actor && $actor->can('manage-installations'), 403);
        [$orders, $asTeam] = $orders->partition(fn (WorkOrder $order) => $absent === null || ($absent->user && $order->assigned_user_id === $absent->user->id));
        foreach ($asTeam as $order) {
            app(WorkOrderCrew::class)->replace($order, ["person:$absent->id", 'user:'.$absent->user?->id], $substitute->user->id, $actor->id);
        }
        if ($orders->isEmpty()) {
            return;
        }
        $snapshot = $orders->keyBy('id');
        app(WorkOrderRescheduler::class)->bulk($orders->map(fn (WorkOrder $order) => [
            'work_order_id' => $order->id,
            'assigned_user_id' => $substitute->user->id,
            'scheduled_start' => $order->scheduled_start?->toIso8601String(),
            'scheduled_end' => $order->scheduled_end?->toIso8601String(),
        ])->all(), __('Reassignment for an approved absence.'), $actor->id, function (WorkOrder $locked) use ($actor, $snapshot): void {
            app(AssignedRecordAccess::class)->authorize($actor, $locked, 'assigned_user_id');
            $original = $snapshot->get($locked->id);
            if (! $original || ! $locked->updated_at->equalTo($original->updated_at)
                || $locked->assigned_user_id !== $original->assigned_user_id
                || $locked->scheduled_start?->toISOString() !== $original->scheduled_start?->toISOString()
                || $locked->scheduled_end?->toISOString() !== $original->scheduled_end?->toISOString()) {
                throw ValidationException::withMessages(['status' => __('Scheduled work changed while this absence was being reviewed. Refresh and review its coverage.')]);
            }
        });
    }
}
