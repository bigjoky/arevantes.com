<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private array $permissions = [
        'view-commercial-people' => 'Consultar comerciales',
        'manage-commercial-people' => 'Gestionar comerciales',
        'view-own-commercial-agreements' => 'Consultar acuerdos propios',
        'view-other-commercial-agreements' => 'Consultar acuerdos ajenos',
        'edit-commercial-agreements' => 'Editar borradores comerciales',
        'approve-commercial-agreements' => 'Aprobar acuerdos comerciales',
        'manage-commercial-assignments' => 'Gestionar asignaciones comerciales',
        'simulate-commercial-commissions' => 'Simular comisiones',
        'view-commercial-sensitive-amounts' => 'Consultar importes comerciales sensibles',
    ];

    public function up(): void
    {
        foreach ($this->permissions as $key => $name) {
            DB::table('permissions')->insertOrIgnore(['key' => $key, 'name' => $name, 'category' => 'commercial_contracts', 'is_sensitive' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
        $admin = DB::table('permission_profiles')->where('slug', 'administrator')->value('id');
        if ($admin) {
            foreach (DB::table('permissions')->whereIn('key', array_keys($this->permissions))->pluck('id') as $permission) {
                DB::table('permission_profile_permission')->insertOrIgnore(['permission_profile_id' => $admin, 'permission_id' => $permission]);
            }
        }
    }

    public function down(): void
    {
        DB::table('permissions')->whereIn('key', array_keys($this->permissions))->delete();
    }
};
