<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Compradores de la tienda online: cuentas separadas de los usuarios de Arevantes. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_buyers', function (Blueprint $table) {
            $table->id();
            $table->string('customer_type', 20)->default('retail');
            $table->string('name');
            $table->string('company_name')->nullable();
            $table->string('tax_identifier', 20)->nullable();
            $table->string('email')->unique();
            $table->string('phone', 30)->nullable();
            $table->string('password');
            $table->foreignId('lunar_customer_id')->nullable()->unique()->constrained('lunar_customers')->nullOnDelete();
            $table->rememberToken();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_buyers');
    }
};
