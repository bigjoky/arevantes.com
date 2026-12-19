<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ajustes de la tienda que se editan desde Arevantes (una sola fila).
        Schema::create('store_settings', function (Blueprint $table) {
            $table->id();
            // Tarifas en euros con IVA. Vacío: se usa la del servidor, si la hay.
            $table->decimal('shipping_peninsula', 10, 2)->nullable();
            $table->decimal('shipping_baleares', 10, 2)->nullable();
            $table->decimal('pickup_price', 10, 2)->nullable();
            $table->longText('terms_of_sale')->nullable();
            $table->timestamp('terms_updated_at')->nullable();
            $table->longText('withdrawal_policy')->nullable();
            $table->timestamp('withdrawal_updated_at')->nullable();
            $table->timestamp('simplified_limit_confirmed_at')->nullable();
            $table->foreignId('simplified_limit_confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_settings');
    }
};
