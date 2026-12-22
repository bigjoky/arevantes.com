<?php

namespace App\Services\Projects;

use App\Models\AuditLog;
use App\Models\Installation;
use App\Models\User;
use App\Services\Work\InstallationWorkOrderSynchronizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Work orders move the state of a project. By hand it is only cancelled or reopened, always with a reason. */
class ProjectState
{
    public function __construct(private InstallationWorkOrderSynchronizer $orders) {}

    /**
     * The decision that applies now, if any, and what prevents taking it.
     *
     * @return array{action: 'cancel'|'reopen', blocker: string|null}|null
     */
    public function decision(Installation $installation): ?array
    {
        $closed = $installation->dossier_closed_at ? 'El expediente está cerrado. Reábrelo antes de cambiar el estado del proyecto.' : null;
        if ($installation->status === 'cancelled') {
            return ['action' => 'reopen', 'blocker' => $closed];
        }
        if ($installation->status === 'completed') {
            // Finished by its orders: only new work can move it.
            return $this->orders->execution($installation)->isEmpty() ? ['action' => 'reopen', 'blocker' => $closed] : null;
        }
        $open = $installation->workOrders()->whereNotIn('status', ['completed', 'cancelled'])->orderBy('id')->pluck('number');

        return ['action' => 'cancel', 'blocker' => $closed ?? ($open->isEmpty() ? null : 'Cancela o termina antes sus órdenes abiertas: '.$open->join(', ').'.')];
    }

    public function record(Installation $installation, User $actor, string $action, string $reason): void
    {
        DB::transaction(function () use ($installation, $actor, $action, $reason): void {
            $locked = Installation::lockForUpdate()->findOrFail($installation->id);
            $decision = $this->decision($locked);
            if ($decision === null || $decision['action'] !== $action) {
                throw ValidationException::withMessages(['action' => 'El estado del proyecto ha cambiado. Recarga antes de continuar.']);
            }
            if ($decision['blocker']) {
                throw ValidationException::withMessages(['action' => $decision['blocker']]);
            }
            $before = ['status' => $locked->status, 'completed_date' => $locked->completed_date?->toDateString()];
            $locked->update($action === 'cancel' ? ['status' => 'cancelled'] : $this->orders->derived($locked));
            AuditLog::create([
                'user_id' => $actor->id, 'event' => $action === 'cancel' ? 'project_cancelled' : 'project_reopened',
                'auditable_type' => $locked->getMorphClass(), 'auditable_id' => $locked->id, 'old_values' => $before,
                'new_values' => ['status' => $locked->status, 'completed_date' => $locked->completed_date?->toDateString(), 'reason' => $reason],
            ]);
        });
    }

    /** Why a cancelled project was cancelled; older ones have no recorded reason. */
    public function cancellationReason(Installation $installation): ?string
    {
        if ($installation->status !== 'cancelled') {
            return null;
        }

        return AuditLog::where('auditable_type', $installation->getMorphClass())->where('auditable_id', $installation->id)
            ->where('event', 'project_cancelled')->latest('id')->first()?->new_values['reason'] ?? null;
    }
}
