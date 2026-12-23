<?php

use App\Support\Database\BackendTableSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('warehouses', function (Blueprint $table) {
            $table->string('kind', 20)->default('warehouse');
            // Una furgoneta por persona y por vehículo.
            $table->foreignId('responsible_user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $table->foreignId('operational_vehicle_id')->nullable()->unique()->constrained('operational_vehicles')->nullOnDelete();
        });
        Schema::create('product_barcodes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('code', 120)->unique();
            $table->string('source', 20)->default('manufacturer');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        BackendTableSecurity::restrict('product_barcodes');
    }

    public function down(): void
    {
        Schema::dropIfExists('product_barcodes');
        Schema::table('warehouses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('operational_vehicle_id');
            $table->dropConstrainedForeignId('responsible_user_id');
            $table->dropColumn('kind');
        });
    }
};
