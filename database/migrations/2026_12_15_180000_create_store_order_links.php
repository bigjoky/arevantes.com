<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_order_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lunar_order_id')->unique()->constrained('lunar_orders')->cascadeOnDelete();
            $table->foreignId('sales_document_id')->nullable()->unique()->constrained('sales_documents')->nullOnDelete();
            $table->foreignId('person_id')->nullable()->constrained('people')->nullOnDelete();
            // reserved | pending (sin stock libre en un único almacén) | not_needed
            $table->string('stock_status', 20)->nullable();
            $table->foreignId('warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $table->text('last_error')->nullable();
            $table->timestamps();
        });

        Schema::table('store_buyers', function (Blueprint $table) {
            $table->foreignId('person_id')->nullable()->after('lunar_customer_id')->constrained('people')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('store_buyers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('person_id');
        });
        Schema::dropIfExists('store_order_links');
    }
};
