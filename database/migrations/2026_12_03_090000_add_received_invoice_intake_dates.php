<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive contract for the unified received-invoice intake. Existing rows are
 * never backfilled: a null value means "read as before" (issue date for the
 * VAT book and the journal entry already posted).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->date('accounting_date')->nullable();
            $table->date('registered_on')->nullable();
            $table->string('document_reference', 255)->nullable();
            $table->string('intake_source', 32)->nullable();
            $table->index('registered_on', 'expenses_registered_on_idx');
        });
        Schema::table('purchase_documents', function (Blueprint $table) {
            $table->date('operation_date')->nullable();
            $table->date('accounting_date')->nullable();
            $table->date('registered_on')->nullable();
            $table->string('document_reference', 255)->nullable();
            $table->index('registered_on', 'purchase_documents_registered_on_idx');
        });
        Schema::table('historical_invoice_batches', function (Blueprint $table) {
            $table->unsignedSmallInteger('template_version')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('historical_invoice_batches', fn (Blueprint $table) => $table->dropColumn('template_version'));
        Schema::table('purchase_documents', function (Blueprint $table) {
            $table->dropIndex('purchase_documents_registered_on_idx');
            $table->dropColumn(['operation_date', 'accounting_date', 'registered_on', 'document_reference']);
        });
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropIndex('expenses_registered_on_idx');
            $table->dropColumn(['accounting_date', 'registered_on', 'document_reference', 'intake_source']);
        });
    }
};
