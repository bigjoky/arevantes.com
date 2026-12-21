<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Logotipo de la marca, en el almacén privado. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_brands', function (Blueprint $table) {
            $table->string('logo_disk', 40)->nullable();
            $table->string('logo_path')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('product_brands', fn (Blueprint $table) => $table->dropColumn(['logo_disk', 'logo_path']));
    }
};
