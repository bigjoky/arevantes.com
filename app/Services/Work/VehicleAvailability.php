<?php

namespace App\Services\Work;

use App\Models\CrmActivity;
use App\Models\OperationalVehicle;
use App\Models\OperationalVehicleBlock;
use App\Models\WorkOrder;
use App\Support\Time\BusinessTime;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class VehicleAvailability
{
    /** Acquire after installation, work order and technician locks, sorted across bulk operations. */
    public function lockVehicles(array $ids): void
    {
        OperationalVehicle::whereKey(collect($ids)->filter()->map(fn ($id) => (int) $id)->unique()->sort()->values())
            ->orderBy('id')->lockForUpdate()->get(['id']);
    }

    public function decision(?int $id, mixed $start, mixed $end, ?int $exceptOrderId = null, bool $required = false, ?int $exceptActivityId = null, ?array $facts = null): array
    {
        try {
            $this->assertAvailable($id, $start, $end, $exceptOrderId, $required, $exceptActivityId, $facts);

            return ['status' => $id ? 'available' : 'not_required', 'issues' => []];
        } catch (ValidationException $e) {
            $issues = array_merge(...array_values($e->errors()));
            $status = fn () => $facts ? $facts['vehicles']->get($id)?->status : OperationalVehicle::whereKey($id)->value('status');
            $unknown = $id && (! $start || ! $end) && $status() === 'available';

            return ['status' => $unknown ? 'unknown' : 'unavailable', 'issues' => $issues];
        }
    }

    /**
     * The same decision for every order of a calendar, reading the vehicles' data once.
     *
     * @param  Collection<int, WorkOrder>  $orders
     * @return array<int, array{status:string,issues:array<int,string>}>
     */
    public function decisionsFor(Collection $orders): array
    {
        $ids = $orders->pluck('vehicle_id')->filter()->unique()->values()->all();
        $dated = $orders->filter(fn (WorkOrder $order) => $order->vehicle_id && $order->scheduled_start && $order->scheduled_end);
        $facts = $ids === [] ? null : $this->facts($ids, $dated->min('scheduled_start'), $dated->max('scheduled_end'));

        return $orders->mapWithKeys(fn (WorkOrder $order) => [$order->id => $this->decision($order->vehicle_id, $order->scheduled_start, $order->scheduled_end, $order->id, (bool) $order->vehicle_required, facts: $facts)])->all();
    }

    /** What occupies these vehicles between two instants; half-dated visits block them at any time. */
    private function facts(array $ids, mixed $start, mixed $end): array
    {
        $dated = $start && $end;

        return [
            'vehicles' => OperationalVehicle::whereKey($ids)->get()->keyBy('id'),
            'blocks' => ! $dated ? collect() : OperationalVehicleBlock::whereIn('vehicle_id', $ids)->whereNull('cancelled_at_utc')
                ->where('starts_at_utc', '<', $end->copy()->utc())->where('ends_at_utc', '>', $start->copy()->utc())->get()->groupBy('vehicle_id'),
            'orders' => ! $dated ? collect() : WorkOrder::whereIn('vehicle_id', $ids)->whereNotIn('status', ['completed', 'cancelled'])
                ->whereInstant('scheduled_start', '<', $end)->whereInstant('scheduled_end', '>', $start)->get(['id', 'vehicle_id', 'scheduled_start', 'scheduled_end'])->groupBy('vehicle_id'),
            'activities' => CrmActivity::whereIn('vehicle_id', $ids)->whereNull('work_order_id')->whereNotIn('status', ['completed', 'cancelled'])
                ->where(fn ($q) => $q->whereNull('starts_at')->orWhereNull('due_at')
                    ->when($dated, fn ($q) => $q->orWhere(fn ($q) => $q->whereInstant('starts_at', '<', $end)->whereInstant('due_at', '>', $start))))
                ->get(['id', 'vehicle_id', 'starts_at', 'due_at'])->groupBy('vehicle_id'),
        ];
    }

    public function assertAvailable(?int $id, mixed $start, mixed $end, ?int $exceptOrderId = null, bool $required = false, ?int $exceptActivityId = null, ?array $facts = null): void
    {
        if (! $id) {
            if ($required) {
                throw ValidationException::withMessages(['vehicle_id' => __('Select a vehicle required for this intervention.')]);
            }

            return;
        }
        $vehicle = $facts ? $facts['vehicles']->get($id) : OperationalVehicle::findOrFail($id);
        if ($vehicle->status !== 'available') {
            throw ValidationException::withMessages(['vehicle_id' => __('This vehicle is in maintenance or out of service.')]);
        }
        if (! $start || ! $end) {
            throw ValidationException::withMessages(['vehicle_id' => __('A vehicle assignment requires a complete schedule.')]);
        }
        $start = BusinessTime::parse($start, 'scheduled_start');
        $end = BusinessTime::parse($end, 'scheduled_end');
        if ($end->lessThanOrEqualTo($start)) {
            throw ValidationException::withMessages(['scheduled_end' => __('The scheduled end must be after the scheduled start.')]);
        }
        $facts ??= $this->facts([$id], $start, $end);
        // The columns hold UTC without an offset, so they are read as such and not in the business zone.
        $utc = fn ($block, string $column) => Carbon::parse($block->getRawOriginal($column), 'UTC');
        if ($facts['blocks']->get($id, collect())->contains(fn ($block) => $utc($block, 'starts_at_utc')->lt($end) && $utc($block, 'ends_at_utc')->gt($start))) {
            throw ValidationException::withMessages(['vehicle_id' => __('This vehicle is blocked during the selected period.')]);
        }
        $activities = $facts['activities']->get($id, collect())->where('id', '!=', $exceptActivityId);
        $incomplete = $activities->contains(fn ($activity) => ! $activity->starts_at || ! $activity->due_at);
        $conflict = $facts['orders']->get($id, collect())->where('id', '!=', $exceptOrderId)->contains(fn ($order) => $order->scheduled_start->lt($end) && $order->scheduled_end->gt($start));
        $activityConflict = $activities->contains(fn ($activity) => $activity->starts_at && $activity->due_at && $activity->starts_at->lt($end) && $activity->due_at->gt($start));
        if ($incomplete) {
            throw ValidationException::withMessages(['vehicle_id' => __('An existing vehicle assignment has an incomplete schedule.')]);
        }
        if ($conflict || $activityConflict) {
            throw ValidationException::withMessages(['vehicle_id' => __('This vehicle is already assigned during the selected period.')]);
        }
    }
}
