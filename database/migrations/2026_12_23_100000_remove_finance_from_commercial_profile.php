<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * SEC-ASSIGN-FINANCE: company accounts belong to administration and the finance profile.
 * Individual grants and custom profiles are deliberate decisions and stay as they are.
 */
return new class extends Migration
{
    private const KEYS = ['view-finance', 'manage-treasury', 'manage-accounting'];

    public function up(): void
    {
        DB::table('permission_profile_permission')
            ->where('permission_profile_id', $this->profileId())
            ->whereIn('permission_id', DB::table('permissions')->whereIn('key', self::KEYS)->select('id'))
            ->delete();
    }

    public function down(): void
    {
        if (! $profileId = $this->profileId()) {
            return;
        }
        foreach (DB::table('permissions')->whereIn('key', self::KEYS)->pluck('id') as $permissionId) {
            DB::table('permission_profile_permission')->insertOrIgnore(['permission_profile_id' => $profileId, 'permission_id' => $permissionId]);
        }
    }

    private function profileId(): ?int
    {
        return DB::table('permission_profiles')->where('slug', 'commercial')->where('is_system', true)->value('id');
    }
};
