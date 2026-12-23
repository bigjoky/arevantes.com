<?php

namespace App\Services\Work;

use App\Models\Installation;
use App\Models\WorkOrder;
use App\Services\AfterSales\ServiceCycleScheduleWorkflow;
use App\Support\Time\BusinessTime;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WorkOrderRescheduler
{
    public function __construct(private TechnicianSchedule $schedule, private ServiceCycleScheduleWorkflow $serviceCycles, private VehicleAvailability $vehicles) {}

    /** @param array<string, mixed> $changes */
    public function reschedule(WorkOrder $order, array $changes, string $reason, ?int $userId, ?string $batchUuid = null, ?\Closure $authorizeLocked = null, bool $confirmWarnings = false): void
    {
        DB::transaction(function () use ($order, $changes, $reason, $userId, $batchUuid, $authorizeLocked, $confirmWarnings): void {
            Installation::whereKey($order->installation_id)->lockForUpdate()->firstOrFail();
            $lockedOrder = WorkOrder::query()->lockForUpdate()->findOrFail($order->id);
            $authorizeLocked?->__invoke($lockedOrder);
            if (isset($changes['expected_updated_at']) && ! $lockedOrder->updated_at->equalTo(Carbon::parse($changes['expected_updated_at']))) {
                throw ValidationException::withMessages(['expected_updated_at' => __('This work order changed on the server. Refresh it before retrying.')]);
            }
            unset($changes['expected_updated_at']);
            $newOwner = array_key_exists('assigned_user_id', $changes) ? $changes['assigned_user_id'] : $lockedOrder->assigned_user_id;
            $this->schedule->lockTechnicians([$lockedOrder->assigned_user_id, $newOwner, ...$lockedOrder->companions()]);
            $this->schedule->lockOutsiders($lockedOrder->outsiders());
            $this->vehicles->lockVehicles([$lockedOrder->vehicle_id, $changes['vehicle_id'] ?? null]);
            $this->rescheduleLocked($lockedOrder, $changes, $reason, $userId, $batchUuid, $confirmWarnings);
        });
        $order->refresh();
    }

    /** @param array<int, array{work_order_id:int, scheduled_start:string, scheduled_end:string, assigned_user_id?:int|null}> $items */
    public function bulk(array $items, string $reason, ?int $userId, ?\Closure $authorizeLocked = null, bool $confirmWarnings = false): string
    {
        $batch = (string) Str::uuid();
        DB::transaction(function () use ($items, $reason, $userId, $batch, $authorizeLocked, $confirmWarnings): void {
            $orderIds = collect($items)->pluck('work_order_id')->map(fn ($id) => (int) $id)->unique()->sort()->values();
            abort_unless($orderIds->count() === count($items), 422, __('A work order can only appear once in a rescheduling batch.'));
            $installationIds = WorkOrder::whereKey($orderIds)->pluck('installation_id')->unique()->sort()->values();
            Installation::whereKey($installationIds)->orderBy('id')->lockForUpdate()->get(['id']);
            $orders = WorkOrder::query()->with('crew')->whereKey($orderIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            abort_unless($orders->count() === $orderIds->count(), 404);
            foreach ($orders as $order) {
                $authorizeLocked?->__invoke($order);
            }
            $owners = collect($items)->pluck('assigned_user_id')->merge($orders->flatMap(fn (WorkOrder $order) => $order->people()))->all();
            $this->schedule->lockTechnicians($owners);
            $this->schedule->lockOutsiders($orders->flatMap(fn (WorkOrder $order) => $order->outsiders())->all());
            $this->vehicles->lockVehicles(collect($items)->pluck('vehicle_id')->merge($orders->pluck('vehicle_id'))->all());

            foreach ($items as $item) {
                $order = $orders->get((int) $item['work_order_id']);
                $changes = collect($item)->except('work_order_id')->all();
                $changes['scheduled_start'] = BusinessTime::parse($changes['scheduled_start'], 'scheduled_start');
                $changes['scheduled_end'] = BusinessTime::parse($changes['scheduled_end'], 'scheduled_end');
                $this->rescheduleLocked($order, $changes, $reason, $userId, $batch, $confirmWarnings);
            }
        });

        return $batch;
    }

    /** @param array<string, mixed> $changes */
    private function rescheduleLocked(WorkOrder $order, array $changes, string $reason, ?int $userId, ?string $batchUuid, bool $confirmWarnings = false): void
    {
        abort_unless(in_array($order->status, ['planned', 'blocked'], true), 422, __('Only planned or blocked work orders can be rescheduled.'));
        abort_if($order->loadMissing('installation')->installation->dossier_closed_at && in_array($order->kind, ['installation', 'commissioning'], true), 422, 'Reabre el expediente antes de reprogramar la ejecución.');
        abort_if($order->installation->status === 'completed' && in_array($order->kind, ['installation', 'commissioning'], true), 422, __('Completed installations cannot be rescheduled.'));
        $newStart = array_key_exists('scheduled_start', $changes) ? $changes['scheduled_start'] : $order->scheduled_start;
        $newEnd = array_key_exists('scheduled_end', $changes) ? $changes['scheduled_end'] : $order->scheduled_end;
        $newStart = $newStart ? BusinessTime::parse($newStart, 'scheduled_start') : null;
        $newEnd = $newEnd ? BusinessTime::parse($newEnd, 'scheduled_end') : null;
        $newOwner = array_key_exists('assigned_user_id', $changes) ? $changes['assigned_user_id'] : $order->assigned_user_id;
        $newVehicle = array_key_exists('vehicle_id', $changes) ? $changes['vehicle_id'] : $order->vehicle_id;
        $newRequired = array_key_exists('vehicle_required', $changes) ? (bool) $changes['vehicle_required'] : $order->vehicle_required;
        if ((int) $newOwner === (int) $order->assigned_user_id
            && (int) $newVehicle === (int) $order->vehicle_id
            && $newRequired === $order->vehicle_required
            && ($newStart?->toISOString()) === ($order->scheduled_start?->toISOString())
            && ($newEnd?->toISOString()) === ($order->scheduled_end?->toISOString())) {
            return; // A repeated confirmation cannot duplicate the schedule history.
        }
        $commitment = $order->loadMissing('serviceTicket.serviceCycleCommitment')->serviceTicket?->serviceCycleCommitment;
        if ($commitment && $newStart && ($newStart->toDateString() < $commitment->period_starts_on->toDateString() || $newStart->toDateString() > $commitment->period_ends_on->toDateString())) {
            throw ValidationException::withMessages(['scheduled_start' => __('The visit must remain within its approved service cycle.')]);
        }
        $warnings = $this->schedule->assertTeamAvailable(
            $newOwner ? (int) $newOwner : null,
            $order->companions(),
            $newStart,
            $newEnd,
            $order->id,
            $order->required_skills ?? [],
            $order->service_zone,
            acceptWarnings: $confirmWarnings,
            outsiders: $order->outsiders(),
        );

        if (($newVehicle || $newRequired) && $newStart && $newEnd) {
            $warnings = [...$warnings, ...$this->schedule->assertStaffRecord($newOwner ? (int) $newOwner : null, $confirmWarnings)];
        }
        if ($newVehicle || $newStart || $newEnd) {
            $this->vehicles->assertAvailable($newVehicle ? (int) $newVehicle : null, $newStart, $newEnd, $order->id, $newRequired);
        }
        if ($order->vehicle_id || $newVehicle || $order->vehicle_required !== $newRequired) {
            $order->vehicleHistory()->create([
                'old_vehicle_id' => $order->vehicle_id,
                'new_vehicle_id' => $newVehicle,
                'old_assignee_id' => $order->assigned_user_id,
                'new_assignee_id' => $newOwner,
                'old_start_utc' => $order->scheduled_start?->copy()->utc(),
                'old_end_utc' => $order->scheduled_end?->copy()->utc(),
                'new_start_utc' => $newStart?->copy()->utc(),
                'new_end_utc' => $newEnd?->copy()->utc(),
                'old_required' => $order->vehicle_required,
                'new_required' => $newRequired,
                'reason' => $reason,
                'changed_by' => $userId,
            ]);
        }

        $order->reschedules()->create([
            'changed_by' => $userId,
            'old_assigned_user_id' => $order->assigned_user_id,
            'new_assigned_user_id' => $newOwner,
            'old_scheduled_start' => $order->scheduled_start,
            'old_scheduled_end' => $order->scheduled_end,
            'new_scheduled_start' => $newStart,
            'new_scheduled_end' => $newEnd,
            'batch_uuid' => $batchUuid,
            'reason' => $reason,
        ]);
        $order->update($changes);
        $this->schedule->recordConfirmedWarnings($order, $warnings, $reason, $userId);
        app(InstallationWorkOrderSynchronizer::class)->sync($order);
        $this->serviceCycles->recordRevision($order, $reason, $userId);
        $order->activities()->update(['assigned_user_id' => $newOwner, 'starts_at' => $newStart, 'due_at' => $newEnd, 'vehicle_id' => $newVehicle, 'vehicle_required' => $newRequired]);
    }
}
