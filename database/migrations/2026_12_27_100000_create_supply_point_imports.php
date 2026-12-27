<?php

use App\Support\Database\BackendTableSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supply_point_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supply_point_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('original_name');
            $table->string('file_hash', 64);
            $table->string('source_unit', 5);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedInteger('days');
            $table->decimal('kwh', 14, 3);
            $table->decimal('export_kwh', 14, 3)->nullable();
            $table->decimal('self_consumption_kwh', 14, 3)->nullable();
            $table->decimal('generation_kwh', 14, 3)->nullable();
            $table->unsignedInteger('estimated_hours')->default(0);
            // Lo que el fichero traía y no se guardó: huecos, repetidas, contradicciones…
            $table->json('quality');
            $table->timestamps();
        });

        // Un día por fila, con sus 23, 24 o 25 horas locales en orden y siempre en kWh.
        Schema::create('supply_point_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supply_point_id')->constrained()->cascadeOnDelete();
            $table->foreignId('import_id')->constrained('supply_point_imports')->cascadeOnDelete();
            $table->date('day');
            $table->json('grid_kwh');
            $table->json('export_kwh')->nullable();
            $table->json('self_consumption_kwh')->nullable();
            $table->json('generation_kwh')->nullable();
            $table->unsignedTinyInteger('estimated_hours')->default(0);
            $table->unique(['supply_point_id', 'day']);
            $table->index('import_id');
        });

        Schema::table('supply_point_consumptions', function (Blueprint $table) {
            $table->foreignId('import_id')->nullable()->constrained('supply_point_imports')->cascadeOnDelete();
        });

        // También las de la primera entrega, que se crearon sin esta protección.
        foreach (['supply_points', 'supply_point_consumptions', 'supply_point_documents', 'opportunity_supply_point', 'supply_point_imports', 'supply_point_days'] as $table) {
            BackendTableSecurity::restrict($table);
        }
    }

    public function down(): void
    {
        Schema::table('supply_point_consumptions', fn (Blueprint $table) => $table->dropConstrainedForeignId('import_id'));
        Schema::dropIfExists('supply_point_days');
        Schema::dropIfExists('supply_point_imports');
    }
};
