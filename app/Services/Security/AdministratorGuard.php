<?php

namespace App\Services\Security;

use App\Models\PermissionProfile;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class AdministratorGuard
{
    public function run(\Closure $operation): mixed
    {
        try {
            return DB::transaction(function () use ($operation) {
                $profile = PermissionProfile::query()->where('slug', 'administrator')->lockForUpdate()->firstOrFail();

                return $operation($profile);
            });
        } catch (QueryException $exception) {
            $code = (int) ($exception->errorInfo[1] ?? 0);
            if (DB::getDriverName() === 'sqlite' && in_array($code & 0xFF, [5, 6], true)) {
                abort(409, __('Another access change is in progress. Please retry.'));
            }
            throw $exception;
        }
    }

    public function ensureCanRemove(User $user, PermissionProfile $profile): void
    {
        $current = User::query()->whereKey($user->getKey())->firstOrFail();
        if ($current->permission_profile_id !== $profile->id && $current->role !== 'admin') {
            return;
        }
        abort_unless($this->hasViableAdministrator($profile, $current->id), 422, __('The last administrator cannot be removed.'));
    }

    public function ensureViableAdministrator(PermissionProfile $profile): void
    {
        abort_unless($this->hasViableAdministrator($profile), 422, __('At least one administrator must retain essential permissions.'));
    }

    private function hasViableAdministrator(PermissionProfile $profile, ?int $excludedId = null): bool
    {
        $required = ['manage-admin', 'manage-access', 'export-audit', 'view-system-health'];
        $profilePermissions = $profile->permissions()->whereIn('key', $required)->pluck('key')->all();
        $remaining = User::query()->where('permission_profile_id', $profile->id)->where('role', 'admin')
            ->when($excludedId !== null, fn ($query) => $query->whereKeyNot($excludedId))->with('permissionOverrides')->get();

        return $remaining->contains(function (User $candidate) use ($required, $profilePermissions): bool {
            foreach ($required as $permission) {
                $override = $candidate->permissionOverrides->firstWhere('key', $permission);
                if ($override ? ! (bool) $override->pivot->allowed : ! in_array($permission, $profilePermissions, true)) {
                    return false;
                }
            }

            return true;
        });
    }
}
