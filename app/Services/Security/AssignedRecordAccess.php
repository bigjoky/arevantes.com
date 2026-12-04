<?php

namespace App\Services\Security;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class AssignedRecordAccess
{
    public function scope(Builder $query, User $user, string $assignmentColumn): Builder
    {
        return $query->when(! $user->hasRole('admin'), fn (Builder $query) => $query->where($assignmentColumn, $user->getKey()));
    }

    public function authorize(User $user, Model $record, string $assignmentColumn): void
    {
        abort_unless($user->hasRole('admin') || ($record->getAttribute($assignmentColumn) !== null && (string) $record->getAttribute($assignmentColumn) === (string) $user->getKey()), 403);
    }
}
