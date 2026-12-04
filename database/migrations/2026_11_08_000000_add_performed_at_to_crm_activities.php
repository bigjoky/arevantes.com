<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('crm_activities', function (Blueprint $table) {
            $table->dateTime('performed_at')->nullable();
            $table->timestampTz('performed_at_utc', 6)->nullable();
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            if (DB::transactionLevel() === 0) {
                throw new RuntimeException('Rollback inspection requires a transaction and exclusive table lock.');
            }
            DB::statement('LOCK TABLE crm_activities IN ACCESS EXCLUSIVE MODE');
        }
        if (DB::table('crm_activities')->whereNotNull('performed_at')->orWhereNotNull('performed_at_utc')->exists()) {
            throw new RuntimeException('Activity realization evidence exists; preserve it before rollback.');
        }
        Schema::table('crm_activities', fn (Blueprint $table) => $table->dropColumn(['performed_at', 'performed_at_utc']));
    }
};
