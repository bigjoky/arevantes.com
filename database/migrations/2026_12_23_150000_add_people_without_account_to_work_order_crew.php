<?php

use App\Support\Database\BackendTableSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Personas sin usuario en el equipo de una orden: personal propio y gente de fuera. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('external_workers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('company')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        BackendTableSecurity::restrict('external_workers');

        Schema::table('work_order_crew', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->change();
            $table->foreignId('person_id')->nullable()->index()->constrained('people')->cascadeOnDelete();
            $table->foreignId('external_worker_id')->nullable()->index()->constrained('external_workers')->cascadeOnDelete();
            $table->unique(['work_order_id', 'person_id']);
            $table->unique(['work_order_id', 'external_worker_id']);
        });
    }

    public function down(): void
    {
        DB::table('work_order_crew')->whereNull('user_id')->delete();
        Schema::table('work_order_crew', function (Blueprint $table) {
            $table->dropUnique(['work_order_id', 'person_id']);
            $table->dropUnique(['work_order_id', 'external_worker_id']);
            $table->dropForeign(['person_id']);
            $table->dropForeign(['external_worker_id']);
            $table->dropIndex(['person_id']);
            $table->dropIndex(['external_worker_id']);
        });
        Schema::table('work_order_crew', function (Blueprint $table) {
            $table->dropColumn(['person_id', 'external_worker_id']);
            $table->unsignedBigInteger('user_id')->nullable(false)->change();
        });
        Schema::dropIfExists('external_workers');
    }
};
