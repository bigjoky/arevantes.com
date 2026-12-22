<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_withdrawals', function (Blueprint $table) {
            $table->id();
            // Sin pedido: la referencia y el correo no identifican ninguno y hay que revisarla a mano.
            $table->foreignId('lunar_order_id')->nullable()->constrained('lunar_orders')->nullOnDelete();
            $table->string('reference', 60);
            $table->string('name', 160);
            $table->string('email', 160);
            // full = todo el pedido | partial = solo los artículos de `items`
            $table->string('scope', 10);
            $table->text('items')->nullable();
            $table->timestamp('submitted_at');
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('resolution', 500)->nullable();
            $table->timestamps();
            $table->index(['resolved_at', 'lunar_order_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_withdrawals');
    }
};
