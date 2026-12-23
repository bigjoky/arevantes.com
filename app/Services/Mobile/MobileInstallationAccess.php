<?php

namespace App\Services\Mobile;

use App\Models\CrmActivity;
use App\Models\Installation;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Security\AssignedRecordAccess;
use Illuminate\Database\Eloquent\Builder;

/**
 * Regla única de acceso a instalaciones y órdenes desde la API móvil. El equipo de una orden
 * cuenta igual que su responsable.
 */
class MobileInstallationAccess
{
    public function __construct(private AssignedRecordAccess $records) {}

    /**
     * Las órdenes que vienen de un ciclo de servicio solo son visibles en móvil
     * con la agenda confirmada.
     *
     * @param  Builder<WorkOrder>  $query
     * @return Builder<WorkOrder>
     */
    public static function withConfirmedSchedule(Builder $query): Builder
    {
        return $query->where(fn (Builder $query) => $query
            ->whereDoesntHave('serviceTicket.serviceCycleCommitment')
            ->orWhereHas('serviceTicket.serviceCycleCommitment', fn (Builder $query) => $query->where('schedule_status', 'confirmed')));
    }

    /**
     * Órdenes para las que el usuario puede pedir o llevar material.
     *
     * @return Builder<WorkOrder>
     */
    public function workOrders(User $user): Builder
    {
        $query = self::withConfirmedSchedule(WorkOrder::query());

        return $user->hasRole('technician') ? $query->involving($user->id) : $this->records->workOrders($query, $user);
    }

    /**
     * Instalaciones cuya ficha puede abrir el usuario en el móvil; la misma regla que allows().
     *
     * @return Builder<Installation>
     */
    public function visible(User $user): Builder
    {
        $query = Installation::query();
        if ($user->hasRole('admin')) {
            return $query;
        }

        return $query->where(fn (Builder $visible) => $visible
            ->where('technician_user_id', $user->id)
            ->orWhere('commercial_user_id', $user->id)
            ->orWhereIn('id', self::withConfirmedSchedule(WorkOrder::query())->involving($user->id)->whereNotNull('installation_id')->select('installation_id'))
            ->orWhereIn('id', CrmActivity::query()->where('assigned_user_id', $user->id)->whereNotNull('installation_id')->select('installation_id')));
    }

    public function allows(User $user, Installation $installation): bool
    {
        return $this->visible($user)->whereKey($installation->id)->exists();
    }

    public function authorize(User $user, Installation $installation): void
    {
        abort_unless($this->allows($user, $installation), 403);
    }
}
