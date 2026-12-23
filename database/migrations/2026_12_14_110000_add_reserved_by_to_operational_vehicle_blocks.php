<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Con titular, el bloqueo es una reserva hecha desde la app; sin él, un bloqueo de la oficina.
        Schema::table('operational_vehicle_blocks', function (Blueprint $table) {
            $table->foreignId('reserved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->index(['reserved_by', 'ends_at_utc'], 'ops_vehicle_blocks_holder_idx');
        });
    }

    public function down(): void
    {
        Schema::table('operational_vehicle_blocks', function (Blueprint $table) {
            $table->dropIndex('ops_vehicle_blocks_holder_idx');
            $table->dropConstrainedForeignId('reserved_by');
        });
    }
};
