<?php

namespace App\Services\Security;

use App\Models\Installation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Commercials work on the after-sales of their own projects: the ones they lead and
 * those of their customers. Administrators and technicians keep their own rules.
 */
class AfterSalesAccess
{
    public function __construct(private readonly AssignedRecordAccess $records) {}

    /** Purchasing and finance profiles never open after-sales: they only decide on what reaches them. */
    public function isLimited(User $user): bool
    {
        return $user->hasRole('commercial') && $user->can('manage-operations');
    }

    /** @param string|null $relation path from the record to the one that holds the installation */
    public function scope(Builder $query, User $user, ?string $relation = null): Builder
    {
        if (! $this->isLimited($user)) {
            return $query;
        }
        $own = fn (Builder $query) => $query->whereIn($query->qualifyColumn('installation_id'), $this->installations(Installation::query(), $user)->select('installations.id'));

        return $relation === null ? $own($query) : $query->whereHas($relation, $own);
    }

    public function installations(Builder $query, User $user): Builder
    {
        return $this->isLimited($user) ? $this->records->installations($query, $user) : $query;
    }
}
