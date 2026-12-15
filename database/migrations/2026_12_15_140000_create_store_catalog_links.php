<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Puente entre Arevantes (fuente de verdad del artículo, el stock y el IVA) y
     * Lunar (presentación web y precio). Ver docs/ecommerce-lunar-plan.md.
     */
    public function up(): void
    {
        Schema::create('store_product_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->unique()->constrained('products')->restrictOnDelete();
            $table->foreignId('lunar_product_id')->constrained('lunar_products')->restrictOnDelete();
            $table->foreignId('lunar_variant_id')->unique()->constrained('lunar_product_variants')->restrictOnDelete();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->foreignId('withdrawn_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('withdrawn_at')->nullable();
            $table->integer('synced_stock')->nullable();
            $table->timestamp('stock_synced_at')->nullable();
            $table->timestamps();
        });

        Schema::create('store_tax_class_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tax_rate_id')->unique()->constrained('tax_rates')->restrictOnDelete();
            $table->foreignId('lunar_tax_class_id')->unique()->constrained('lunar_tax_classes')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_tax_class_links');
        Schema::dropIfExists('store_product_links');
    }
};
