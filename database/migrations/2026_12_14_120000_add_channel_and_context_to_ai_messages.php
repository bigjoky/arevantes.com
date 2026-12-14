<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // El canal decide el alcance de los datos: desde el móvil se aplica la regla de acceso de la app.
        Schema::table('ai_messages', function (Blueprint $table) {
            $table->string('channel', 10)->default('web');
            $table->string('context_type', 20)->nullable();
            $table->unsignedBigInteger('context_id')->nullable();
            $table->string('context_label')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ai_messages', function (Blueprint $table) {
            $table->dropColumn(['channel', 'context_type', 'context_id', 'context_label']);
        });
    }
};
