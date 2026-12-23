<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Equipos y devoluciones (RMA), separado de manage-installations para que los técnicos lo tengan. */
    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $now = now();
        DB::table('permissions')->insertOrIgnore([
            'key' => 'manage-installation-assets',
            'name' => 'Gestionar equipos y devoluciones',
            'category' => 'technical',
            'is_sensitive' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $permissionId = DB::table('permissions')->where('key', 'manage-installation-assets')->value('id');
        $manageInstallationsId = DB::table('permissions')->where('key', 'manage-installations')->value('id');
        // Quien ya gestionaba equipos (manage-installations) lo conserva; los técnicos lo ganan.
        $profileIds = DB::table('permission_profiles')
            ->whereIn('slug', ['administrator', 'technician'])
            ->pluck('id')
            ->merge(DB::table('permission_profile_permission')->where('permission_id', $manageInstallationsId)->pluck('permission_profile_id'))
            ->unique();

        foreach ($profileIds as $profileId) {
            DB::table('permission_profile_permission')->insertOrIgnore([
                'permission_profile_id' => $profileId,
                'permission_id' => $permissionId,
            ]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $permissionId = DB::table('permissions')->where('key', 'manage-installation-assets')->value('id');
        if (! $permissionId) {
            return;
        }

        DB::table('permission_profile_permission')->where('permission_id', $permissionId)->delete();
        DB::table('user_permission_overrides')->where('permission_id', $permissionId)->delete();
        DB::table('permissions')->where('id', $permissionId)->delete();
    }
};
