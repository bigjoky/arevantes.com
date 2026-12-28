<?php

use App\Support\Database\BackendTableSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What a received invoice without a purchase order charges for. Its amounts stay in the tax breakdown. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expense_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('reference', 100)->nullable();
            $table->text('description');
            $table->decimal('quantity', 12, 3);
            $table->decimal('unit_price', 14, 4);
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->decimal('tax_rate', 6, 3);
            $table->decimal('subtotal', 12, 2);
            $table->timestamps();
            $table->unique(['expense_id', 'position']);
        });
        BackendTableSecurity::restrict('expense_lines');
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_lines');
    }
};
