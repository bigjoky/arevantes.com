<?php

namespace App\Services\Store;

use App\Models\User;
use App\Notifications\StoreOrderNotification;
use App\Services\Security\PermissionResolver;
use Illuminate\Support\Facades\Notification;

/** Avisa a quien puede gestionar los pedidos y clientes de la tienda. */
class StoreStaffAlerts
{
    public function __construct(private PermissionResolver $permissions) {}

    /** @param  array<string, string>  $context */
    public function send(string $event, array $context): void
    {
        $staff = User::query()->with(['permissionProfile.permissions', 'permissionOverrides'])->get()
            ->filter(fn (User $user) => $this->permissions->allows($user, 'manage-store-orders'));
        Notification::send($staff, new StoreOrderNotification($event, $context));
    }
}
