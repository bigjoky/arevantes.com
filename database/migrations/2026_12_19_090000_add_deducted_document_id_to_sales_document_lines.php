<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_document_lines', function (Blueprint $table) {
            // Advance invoice whose base and VAT this line deducts on a complete final invoice.
            $table->foreignId('deducted_document_id')->nullable()->after('source_line_id')->constrained('sales_documents')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sales_document_lines', function (Blueprint $table) {
            $table->dropConstrainedForeignId('deducted_document_id');
        });
    }
};
