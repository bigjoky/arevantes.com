<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Cuándo se avisó al comprador de que ya tiene cuenta de empresa (una sola vez). */
    public function up(): void
    {
        Schema::table('store_buyers', function (Blueprint $table): void {
            $table->timestamp('business_notified_at')->nullable()->after('lunar_customer_id');
        });

        // Quien ya tiene la cuenta concedida no recibe un aviso tardío.
        $granted = DB::table('lunar_customer_customer_group')
            ->join('lunar_customer_groups', 'lunar_customer_groups.id', '=', 'lunar_customer_customer_group.customer_group_id')
            ->where('lunar_customer_groups.handle', 'business')
            ->pluck('lunar_customer_customer_group.customer_id');
        DB::table('store_buyers')->whereIn('lunar_customer_id', $granted)->update(['business_notified_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('store_buyers', function (Blueprint $table): void {
            $table->dropColumn('business_notified_at');
        });
    }
};
