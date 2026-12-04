<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commercial_assignment_versions', function (Blueprint $table) {
            $table->string('commission_mode', 24)->nullable();
            $table->foreignId('pool_commercial_user_id')->nullable()->constrained('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('commercial_assignment_versions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pool_commercial_user_id');
            $table->dropColumn('commission_mode');
        });
    }
};
