<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Permisos de la tienda «Suministros Arevantes» (panel de Lunar). Solo el perfil de administración los recibe. */
    private const PERMISSIONS = [
        ['manage-store-catalog', 'Gestionar catálogo y precios de la tienda online', 'commercial', false],
        ['manage-store-orders', 'Gestionar pedidos, clientes y descuentos de la tienda online', 'commercial', false],
        ['manage-store-settings', 'Administrar la tienda online', 'commercial', true],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $now = now();
        foreach (self::PERMISSIONS as [$key, $name, $category, $sensitive]) {
            DB::table('permissions')->insertOrIgnore([
                'key' => $key,
                'name' => $name,
                'category' => $category,
                'is_sensitive' => $sensitive,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $permissionIds = DB::table('permissions')->whereIn('key', array_column(self::PERMISSIONS, 0))->pluck('id');
        $administratorId = DB::table('permission_profiles')->where('slug', 'administrator')->value('id');
        if (! $administratorId) {
            return;
        }

        foreach ($permissionIds as $permissionId) {
            DB::table('permission_profile_permission')->insertOrIgnore([
                'permission_profile_id' => $administratorId,
                'permission_id' => $permissionId,
            ]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $permissionIds = DB::table('permissions')->whereIn('key', array_column(self::PERMISSIONS, 0))->pluck('id');
        DB::table('permission_profile_permission')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('user_permission_overrides')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('permissions')->whereIn('id', $permissionIds)->delete();
    }
};
