<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Precios de la tienda calculados con un margen sobre el coste, para particular y empresa. */
return new class extends Migration
{
    private const MARGINS = ['margin_retail', 'margin_business'];

    public function up(): void
    {
        foreach (['store_settings', 'product_brands', 'store_product_links', 'product_packs'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                foreach (self::MARGINS as $column) {
                    $table->decimal($column, 6, 2)->nullable();
                }
            });
        }
        // Lo ya publicado conserva su precio: solo sigue al coste cuando se pasa a margen.
        Schema::table('store_product_links', function (Blueprint $table) {
            $table->string('retail_mode', 10)->default('manual');
            $table->string('business_mode', 10)->default('manual');
        });
        Schema::table('product_packs', function (Blueprint $table) {
            $table->decimal('business_price', 12, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('product_packs', fn (Blueprint $table) => $table->dropColumn('business_price'));
        Schema::table('store_product_links', fn (Blueprint $table) => $table->dropColumn(['retail_mode', 'business_mode']));
        foreach (['store_settings', 'product_brands', 'store_product_links', 'product_packs'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn(self::MARGINS));
        }
    }
};
