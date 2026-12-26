<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supply_points', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained('people')->cascadeOnDelete();
            $table->foreignId('installation_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 120);
            $table->string('cups', 22)->nullable();
            // Los 20 primeros caracteres: el punto frontera opcional no cambia el suministro.
            $table->string('cups_key', 20)->nullable();
            $table->string('address')->nullable();
            $table->string('postal_code', 10)->nullable();
            $table->string('city', 120)->nullable();
            $table->string('distributor', 120)->nullable();
            $table->string('retailer', 120)->nullable();
            $table->string('access_tariff', 12)->nullable();
            $table->json('contracted_power_kw')->nullable();
            $table->string('data_source', 30)->nullable();
            $table->date('data_verified_on')->nullable();
            $table->string('electrical_phase', 20)->nullable();
            $table->string('phase_source', 30)->nullable();
            $table->date('phase_verified_on')->nullable();
            $table->boolean('has_self_consumption')->nullable();
            $table->date('holder_from')->nullable();
            $table->date('holder_until')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['person_id', 'holder_until']);
        });
        // Un CUPS solo puede tener un titular vigente; los anteriores se conservan.
        DB::statement('CREATE UNIQUE INDEX supply_points_current_cups_unique ON supply_points (cups_key) WHERE holder_until IS NULL');

        Schema::create('supply_point_consumptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supply_point_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->decimal('kwh', 14, 3);
            $table->string('source', 30);
            $table->timestamps();
            $table->index(['supply_point_id', 'ends_on']);
        });

        Schema::create('supply_point_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supply_point_id')->constrained()->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 40);
            $table->string('original_name');
            $table->string('path');
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size');
            $table->string('file_hash', 64);
            $table->timestamps();
            $table->unique(['supply_point_id', 'file_hash']);
        });

        Schema::create('opportunity_supply_point', function (Blueprint $table) {
            $table->foreignId('opportunity_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supply_point_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['opportunity_id', 'supply_point_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('opportunity_supply_point');
        Schema::dropIfExists('supply_point_documents');
        Schema::dropIfExists('supply_point_consumptions');
        Schema::dropIfExists('supply_points');
    }
};
