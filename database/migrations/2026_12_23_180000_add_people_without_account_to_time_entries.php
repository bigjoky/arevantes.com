<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Horas de quienes van a una orden sin usuario; su coste puede llegar en la factura de la subcontrata. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('time_entries', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->change();
            $table->foreignId('person_id')->nullable()->index()->constrained('people')->restrictOnDelete();
            $table->foreignId('external_worker_id')->nullable()->index()->constrained('external_workers')->restrictOnDelete();
            $table->boolean('cost_by_invoice')->default(false);
        });
    }

    public function down(): void
    {
        if (DB::table('time_entries')->whereNull('user_id')->exists()) {
            throw new RuntimeException('Hay horas de personas sin usuario: no se puede deshacer sin perderlas.');
        }
        Schema::table('time_entries', function (Blueprint $table) {
            $table->dropForeign(['person_id']);
            $table->dropForeign(['external_worker_id']);
            $table->dropIndex(['person_id']);
            $table->dropIndex(['external_worker_id']);
        });
        Schema::table('time_entries', function (Blueprint $table) {
            $table->dropColumn(['person_id', 'external_worker_id', 'cost_by_invoice']);
            $table->unsignedBigInteger('user_id')->nullable(false)->change();
        });
    }
};
