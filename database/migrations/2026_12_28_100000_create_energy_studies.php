<?php

use App\Support\Database\BackendTableSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Producción horaria de 1 kWp sin pérdidas. Coordenadas a dos decimales: sirve para el sol y no señala una casa.
        Schema::create('solar_profiles', function (Blueprint $table) {
            $table->id();
            $table->decimal('latitude', 5, 2);
            $table->decimal('longitude', 5, 2);
            $table->unsignedTinyInteger('tilt');
            $table->smallInteger('azimuth');
            $table->string('source', 40);
            $table->string('radiation_database', 60)->nullable();
            $table->json('hourly_w');
            $table->timestamps();
            $table->unique(['latitude', 'longitude', 'tilt', 'azimuth', 'source'], 'solar_profiles_place_unique');
        });

        // Un estudio no se edita: cambiar una hipótesis crea otro.
        Schema::create('energy_studies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supply_point_id')->constrained()->cascadeOnDelete();
            $table->foreignId('solar_profile_id')->constrained()->restrictOnDelete();
            $table->foreignId('engineering_dossier_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('quote_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('method_version');
            $table->json('inputs');
            $table->json('results');
            $table->string('data_fingerprint', 64);
            $table->text('review_text')->nullable();
            $table->timestamps();
        });

        foreach (['solar_profiles', 'energy_studies'] as $table) {
            BackendTableSecurity::restrict($table);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('energy_studies');
        Schema::dropIfExists('solar_profiles');
    }
};
