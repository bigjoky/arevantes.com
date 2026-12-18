<?php

namespace App\Services\Store;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Lunar\Admin\Models\Staff;
use Spatie\Permission\Models\Permission as LunarPermission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Puente de identidad entre Arevantes y el panel de Lunar.
 *
 * Arevantes es la única puerta: el personal entra al panel con su sesión del ERP
 * y Lunar recibe una cuenta «staff» enlazada (lunar_staff.user_id), sin contraseña
 * utilizable, cuyos permisos se recalculan en cada entrada a partir de los del ERP.
 */
class StorePanelAccess
{
    /** Permisos de Arevantes que abren el panel y los permisos de Lunar que conceden. */
    public const PERMISSION_MAP = [
        'manage-store-catalog' => ['catalog:manage-products', 'catalog:manage-collections'],
        'manage-store-orders' => ['sales:manage-orders', 'sales:manage-customers', 'sales:manage-discounts'],
    ];

    /** Administra la tienda completa (ajustes, impuestos, envíos y personal del panel). */
    public const ADMIN_PERMISSION = 'manage-store-settings';

    public static function abilities(): array
    {
        return [...array_keys(self::PERMISSION_MAP), self::ADMIN_PERMISSION];
    }

    /**
     * Desde la etapa 5 el panel de Lunar es solo para la configuración técnica:
     * pedidos, clientes, catálogo y promociones se llevan desde Arevantes.
     */
    public function allows(User $user): bool
    {
        return Gate::forUser($user)->allows(self::ADMIN_PERMISSION);
    }

    /** Enlace a una pantalla del panel dentro de Arevantes, solo para quien puede abrirlo. */
    public static function link(string $path): ?string
    {
        $user = auth()->user();

        return $user instanceof User && Gate::forUser($user)->allows(self::ADMIN_PERMISSION) ? '/store/admin/'.ltrim($path, '/') : null;
    }

    public function staffFor(User $user): Staff
    {
        return DB::transaction(function () use ($user): Staff {
            $staff = Staff::withTrashed()->where('user_id', $user->getKey())->lockForUpdate()->first()
                ?? Staff::withTrashed()->where('email', $user->email)->whereNull('user_id')->lockForUpdate()->first()
                ?? new Staff(['password' => Str::password(64)]);

            [$firstName, $lastName] = $this->splitName($user->name);
            $staff->forceFill([
                'user_id' => $user->getKey(),
                'first_name' => $firstName,
                'last_name' => $lastName,
                'email' => $user->email,
                'admin' => Gate::forUser($user)->allows(self::ADMIN_PERMISSION),
            ]);
            $staff->deleted_at = null;
            $staff->save();

            $staff->syncPermissions($this->lunarPermissionsFor($user));

            return $staff;
        });
    }

    /** @return list<LunarPermission> */
    private function lunarPermissionsFor(User $user): array
    {
        $handles = collect(self::PERMISSION_MAP)
            ->filter(fn (array $handles, string $ability): bool => Gate::forUser($user)->allows($ability))
            ->flatten()
            ->unique()
            ->values();

        $permissions = $handles->map(fn (string $handle) => LunarPermission::findOrCreate($handle, 'staff'))->all();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $permissions;
    }

    /** @return array{0: string, 1: string} */
    private function splitName(?string $name): array
    {
        $parts = preg_split('/\s+/', trim((string) $name), 2) ?: [];

        return [$parts[0] ?? '', $parts[1] ?? ''];
    }
}
