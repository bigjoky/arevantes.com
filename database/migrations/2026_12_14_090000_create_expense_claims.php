<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('work_order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('installation_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('expense_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->date('expense_date');
            $table->decimal('amount', 12, 2);
            $table->string('currency', 3)->default('EUR');
            $table->string('concept', 30);
            $table->string('merchant_name')->nullable();
            $table->string('merchant_tax_id', 32)->nullable();
            $table->string('paid_with', 30);
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('pending');
            $table->string('receipt_name');
            $table->string('receipt_path');
            $table->string('receipt_mime_type', 100);
            $table->unsignedBigInteger('receipt_size');
            // Solo tiene valor mientras el ticket cuenta (pendiente o aprobado): impide comunicarlo dos veces.
            $table->string('active_receipt_hash', 64)->nullable()->unique();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('decision_notes')->nullable();
            $table->timestamp('reimbursed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_claims');
    }
};
