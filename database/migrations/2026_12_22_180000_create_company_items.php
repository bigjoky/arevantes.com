<?php

use App\Support\Database\BackendTableSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Herramientas, equipos y material que la empresa compra para uso propio (no para vender ni instalar). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_items', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->nullable()->unique();
            $table->string('kind', 20)->index();
            $table->string('name');
            $table->string('brand', 120)->nullable();
            $table->string('model', 120)->nullable();
            $table->string('serial_number', 120)->nullable();
            $table->decimal('quantity', 12, 3)->default(1);
            $table->decimal('remaining_quantity', 12, 3)->default(1);
            $table->decimal('unit_cost', 12, 2)->nullable();
            $table->date('purchased_on')->index();
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->string('vendor_name')->nullable();
            $table->foreignId('expense_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('purchase_document_id')->nullable()->constrained()->nullOnDelete();
            $table->date('warranty_until')->nullable();
            $table->string('status', 20)->default('available')->index();
            $table->foreignId('holder_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('location')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('company_item_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_item_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->decimal('quantity', 12, 3)->nullable();
            $table->foreignId('holder_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('occurred_on');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Gastos revisados que no dan lugar a ninguna ficha.
        Schema::create('company_item_dismissals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expense_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        foreach (['company_items', 'company_item_events', 'company_item_dismissals'] as $table) {
            BackendTableSecurity::restrict($table);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('company_item_dismissals');
        Schema::dropIfExists('company_item_events');
        Schema::dropIfExists('company_items');
    }
};
