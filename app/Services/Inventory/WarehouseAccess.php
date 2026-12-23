<?php

namespace App\Services\Inventory;

use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\Gate;

/**
 * Regla única de traslados: con manage-catalog, entre cualesquiera; el responsable de una
 * furgoneta, entre ella y cualquier almacén que no sea la furgoneta de otra persona.
 */
class WarehouseAccess
{
    public function ownVan(User $user): ?Warehouse
    {
        return Warehouse::where('kind', 'van')->where('responsible_user_id', $user->id)->first();
    }

    /** Si puede ser uno de los dos extremos de un traslado del usuario. */
    public function canUse(User $user, Warehouse $warehouse, ?Warehouse $ownVan): bool
    {
        if (! $warehouse->is_active || ! $warehouse->is_usable) {
            return false;
        }
        if (Gate::forUser($user)->allows('manage-catalog') || $warehouse->isVanOf($user)) {
            return true;
        }

        return $ownVan !== null && $ownVan->is_active && $ownVan->is_usable
            && ($warehouse->kind !== 'van' || $warehouse->responsible_user_id === null);
    }

    public function canTransfer(User $user, Warehouse $source, Warehouse $destination): bool
    {
        if (Gate::forUser($user)->allows('manage-catalog')) {
            return true;
        }
        if ($source->isVanOf($user) === $destination->isVanOf($user)) {
            return false;
        }
        $other = $source->isVanOf($user) ? $destination : $source;

        return $other->kind !== 'van' || $other->responsible_user_id === null;
    }
}
