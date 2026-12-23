<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Statement of a credit card. Debit card purchases are already movements of their bank account. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_card_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_financial_product_id')->constrained()->restrictOnDelete();
            $table->foreignId('imported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('filename');
            $table->string('file_hash', 64);
            $table->unsignedInteger('created_movements')->default(0);
            $table->unsignedInteger('duplicate_movements')->default(0);
            $table->foreignId('rolled_back_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('rolled_back_at')->nullable();
            $table->string('rollback_reason', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('bank_card_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_financial_product_id')->constrained()->restrictOnDelete();
            $table->foreignId('bank_card_import_id')->constrained()->restrictOnDelete();
            $table->date('booked_on');
            // Same sign as a bank movement: a purchase is negative, a refund is positive.
            $table->decimal('amount', 14, 2);
            $table->string('currency', 3)->default('EUR');
            $table->text('description');
            $table->string('reference')->nullable();
            $table->string('import_hash', 64);
            $table->string('status', 20)->default('pending');
            $table->foreignId('supplier_payment_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->foreignId('counterpart_account_id')->nullable()->constrained('ledger_accounts')->restrictOnDelete();
            $table->foreignId('journal_entry_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->string('resolution_reason', 500)->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->unique(['bank_financial_product_id', 'import_hash'], 'bank_card_movements_hash_unique');
            $table->index(['bank_financial_product_id', 'booked_on'], 'bank_card_movements_card_date_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_card_movements');
        Schema::dropIfExists('bank_card_imports');
    }
};
