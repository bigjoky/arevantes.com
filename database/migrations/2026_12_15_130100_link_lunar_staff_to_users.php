<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** La cuenta del panel de Lunar pertenece a un usuario de Arevantes (puente de acceso). */
    public function up(): void
    {
        Schema::table('lunar_staff', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->unique()->after('id')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('lunar_staff', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
        });
    }
};
