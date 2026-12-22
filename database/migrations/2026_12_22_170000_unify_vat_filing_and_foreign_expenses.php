<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive only: existing settlements, filings, payments and expenses keep their values.
 *  - tax_returns: VAT carried from the previous quarter and the AEAT receipt that files the settlement.
 *  - tax_return_payments: the bank account the tax was paid from.
 *  - expenses: original currency and exchange rate of documents converted to euros.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tax_returns', function (Blueprint $table) {
            $table->decimal('carried_in', 14, 2)->default(0);
            $table->decimal('carried_applied', 14, 2)->default(0);
            // Null: filed before this column existed; read from the result instead.
            $table->decimal('carried_out', 14, 2)->nullable();
            // Box 71 of the receipt once filed; before that it is the result less the VAT carried in.
            $table->decimal('declared_due', 14, 2)->nullable();
            $table->foreignId('filed_tax_declaration_id')->nullable()->unique()->constrained('filed_tax_declarations')->restrictOnDelete();
        });
        Schema::table('tax_return_payments', fn (Blueprint $table) => $table->foreignId('bank_account_id')->nullable()->constrained()->restrictOnDelete());
        Schema::table('expenses', function (Blueprint $table) {
            $table->char('original_currency_code', 3)->nullable();
            // Units of the original currency per euro, as the European Central Bank publishes it.
            $table->decimal('exchange_rate', 18, 6)->nullable();
            $table->decimal('original_amount', 14, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('expenses', fn (Blueprint $table) => $table->dropColumn(['original_currency_code', 'exchange_rate', 'original_amount']));
        Schema::table('tax_return_payments', fn (Blueprint $table) => $table->dropConstrainedForeignId('bank_account_id'));
        Schema::table('tax_returns', function (Blueprint $table) {
            $table->dropConstrainedForeignId('filed_tax_declaration_id');
            $table->dropColumn(['carried_in', 'carried_applied', 'carried_out', 'declared_due']);
        });
    }
};
