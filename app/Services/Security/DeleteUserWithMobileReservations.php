<?php

namespace App\Services\Security;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class DeleteUserWithMobileReservations
{
    public function delete(User $user, ?\Closure $beforeDelete = null): void
    {
        try {
            app(AdministratorGuard::class)->run(function ($profile) use ($user, $beforeDelete): void {
                $locked = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
                app(AdministratorGuard::class)->ensureCanRemove($locked, $profile);
                $locked->ensureMobileOperationsAreRetained();
                if ($beforeDelete) {
                    $beforeDelete();
                }
                $locked->delete();
            });
        } catch (QueryException $exception) {
            $code = (int) ($exception->errorInfo[1] ?? 0);
            if (DB::getDriverName() === 'sqlite' && in_array($code & 0xFF, [5, 6], true)) {
                abort(409, __('Another operation is using this account. Please retry.'));
            }
            throw $exception;
        }
    }
}
