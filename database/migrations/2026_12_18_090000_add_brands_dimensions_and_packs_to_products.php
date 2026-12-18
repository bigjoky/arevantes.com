<?php

use App\Support\Database\BackendTableSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marca y medidas del artículo y de su embalaje (para el volumen que ocupa), y
 * formatos de venta en pack para la tienda online.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_brands', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->unique();
            // Marca equivalente en la tienda (Lunar); se crea al publicar.
            $table->unsignedBigInteger('lunar_brand_id')->nullable()->unique();
            $table->timestamps();
        });
        BackendTableSecurity::restrict('product_brands');

        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('brand_id')->nullable()->constrained('product_brands')->nullOnDelete();
            // Artículo sin embalar, en centímetros y kilos.
            $table->decimal('length_cm', 10, 2)->nullable();
            $table->decimal('width_cm', 10, 2)->nullable();
            $table->decimal('height_cm', 10, 2)->nullable();
            $table->decimal('weight_kg', 10, 3)->nullable();
            // Embalaje de una unidad.
            $table->decimal('package_length_cm', 10, 2)->nullable();
            $table->decimal('package_width_cm', 10, 2)->nullable();
            $table->decimal('package_height_cm', 10, 2)->nullable();
            $table->decimal('package_weight_kg', 10, 3)->nullable();
            // En la tienda online: si se puede comprar suelto o solo en pack.
            $table->boolean('store_sold_individually')->default(true);
        });

        Schema::create('product_packs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->unsignedInteger('units');
            $table->decimal('length_cm', 10, 2)->nullable();
            $table->decimal('width_cm', 10, 2)->nullable();
            $table->decimal('height_cm', 10, 2)->nullable();
            $table->decimal('weight_kg', 10, 3)->nullable();
            // Precio web del pack sin IVA; vacío = unidades × precio unitario.
            $table->decimal('web_price', 12, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('position')->default(1);
            $table->timestamps();
            $table->unique(['product_id', 'type', 'units']);
        });
        BackendTableSecurity::restrict('product_packs');

        Schema::create('store_pack_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_pack_id')->unique()->constrained('product_packs')->cascadeOnDelete();
            $table->foreignId('store_product_link_id')->constrained('store_product_links')->cascadeOnDelete();
            $table->unsignedBigInteger('lunar_variant_id')->unique();
            $table->timestamps();
        });
        BackendTableSecurity::restrict('store_pack_links');
    }

    public function down(): void
    {
        Schema::dropIfExists('store_pack_links');
        Schema::dropIfExists('product_packs');
        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('brand_id');
            $table->dropColumn(['length_cm', 'width_cm', 'height_cm', 'weight_kg', 'package_length_cm', 'package_width_cm', 'package_height_cm', 'package_weight_kg', 'store_sold_individually']);
        });
        Schema::dropIfExists('product_brands');
    }
};
