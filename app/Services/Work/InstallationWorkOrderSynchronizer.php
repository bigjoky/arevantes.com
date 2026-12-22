<?php

namespace App\Services\Work;

use App\Models\Installation;
use App\Models\WorkOrder;
use Illuminate\Support\Collection;

class InstallationWorkOrderSynchronizer
{
    public function sync(WorkOrder $order): void
    {
        if (! in_array($order->kind, ['survey', 'installation', 'commissioning'], true)) {
            return;
        }
        $order->loadMissing('installation');
        $installation = $order->installation;
        if ($installation->status === 'cancelled') {
            return;
        }
        $execution = $this->execution($installation);
        if ($execution->isNotEmpty()) {
            $updates = $this->executionState($execution);
        } elseif ($order->kind === 'survey' && in_array($installation->status, ['in_progress', 'completed'], true)) {
            return; // A later survey does not undo started or finished work.
        } elseif ($order->kind === 'survey') {
            $updates = ['status' => $order->status === 'completed' ? 'approved' : ($order->scheduled_start ? 'survey_booked' : 'approved')];
        } else {
            $updates = ['status' => 'approved', 'completed_date' => null];
        }
        // Administrative closure is intentionally unaffected by physical execution status.
        $installation->update([...$updates, ...$this->dates($installation)]);
    }

    /** @return Collection<int, WorkOrder> */
    public function execution(Installation $installation): Collection
    {
        return WorkOrder::where('installation_id', $installation->id)
            ->whereIn('kind', ['installation', 'commissioning'])->where('status', '!=', 'cancelled')
            ->get(['status', 'scheduled_start', 'completed_at']);
    }

    /**
     * State that the recorded work supports, without looking at the current one.
     *
     * @return array{status: string, completed_date: ?string}
     */
    public function derived(Installation $installation): array
    {
        $execution = $this->execution($installation);
        if ($execution->isNotEmpty()) {
            return $this->executionState($execution);
        }
        $surveys = $installation->workOrders()->where('kind', 'survey')->where('status', '!=', 'cancelled')->get(['status', 'scheduled_start']);
        $status = match (true) {
            $surveys->contains(fn ($survey) => $survey->status !== 'completed' && $survey->scheduled_start !== null) => 'survey_booked',
            $surveys->isNotEmpty(), $installation->quotes()->where('status', 'accepted')->exists() => 'approved',
            $installation->quotes()->where('status', 'sent')->exists() => 'quoted',
            default => 'lead',
        };

        return ['status' => $status, 'completed_date' => null];
    }

    /**
     * Dates that the orders already give. A missing one keeps what the project had.
     *
     * @return array<string, string>
     */
    public function dates(Installation $installation): array
    {
        $first = fn (array $kinds) => WorkOrder::where('installation_id', $installation->id)->whereIn('kind', $kinds)
            ->where('status', '!=', 'cancelled')->whereNotNull('scheduled_start')->orderBy('scheduled_start')->first(['id', 'scheduled_start'])?->scheduled_start->toDateString();

        return array_filter(['survey_date' => $first(['survey']), 'scheduled_date' => $first(['installation', 'commissioning'])]);
    }

    /**
     * @param  Collection<int, WorkOrder>  $execution
     * @return array{status: string, completed_date: ?string}
     */
    private function executionState(Collection $execution): array
    {
        $status = match (true) {
            $execution->contains('status', 'in_progress') => 'in_progress',
            $execution->every(fn ($item) => $item->status === 'completed') => 'completed',
            $execution->where('status', '!=', 'completed')->contains(fn ($item) => $item->scheduled_start !== null) => 'scheduled',
            default => 'approved',
        };

        return ['status' => $status, 'completed_date' => $status === 'completed' ? $execution->max('completed_at')?->toDateString() : null];
    }
}
