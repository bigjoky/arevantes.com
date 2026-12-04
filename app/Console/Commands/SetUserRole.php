<?php

namespace App\Console\Commands;

use App\Models\PermissionProfile;
use App\Models\User;
use App\Services\Security\AdministratorGuard;
use Illuminate\Console\Command;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class SetUserRole extends Command
{
    protected $signature = 'user:role {email} {role : admin, commercial or technician}';

    protected $description = 'Assign a CRM authorization role to a user';

    public function handle(): int
    {
        $role = $this->argument('role');

        if (! in_array($role, ['admin', 'commercial', 'technician'], true)) {
            $this->error('Role must be admin, commercial or technician.');

            return self::FAILURE;
        }

        $user = User::where('email', $this->argument('email'))->first();

        if (! $user) {
            $this->error('User not found.');

            return self::FAILURE;
        }

        $slug = $role === 'admin' ? 'administrator' : $role;
        $profile = PermissionProfile::where('slug', $slug)->firstOrFail();
        try {
            app(AdministratorGuard::class)->run(function ($administrator) use ($user, $profile, $role): void {
                $user->refresh();
                if (($user->permission_profile_id === $administrator->id || $user->role === 'admin') && $profile->id !== $administrator->id) {
                    app(AdministratorGuard::class)->ensureCanRemove($user, $administrator);
                }
                $user->update([
                    'role' => $role,
                    'permission_profile_id' => $profile->id,
                    'access_reviewed_at' => now(),
                    'access_review_due_at' => now()->addMonths((int) config('security.access_review_months', 3)),
                ]);
            });
        } catch (HttpExceptionInterface $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
        $this->info("{$user->email} is now {$role}.");

        return self::SUCCESS;
    }
}
