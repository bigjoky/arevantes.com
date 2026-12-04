<?php

use App\Support\Database\BackendTableSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Append-only record of declarations already filed with the AEAT, typed from their receipts.
        // A reference for reconciliation only: it never changes books, closings, settlements or treasury.
        Schema::create('filed_tax_declarations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_profile_id')->constrained()->restrictOnDelete();
            $table->string('model', 8);
            $table->unsignedSmallInteger('fiscal_year');
            $table->string('period', 4);
            $table->string('periodicity', 12);
            $table->string('filing_kind', 16);
            // One correction per filing keeps the chain of a period linear.
            $table->foreignId('corrects_filing_id')->nullable()->unique()->constrained('filed_tax_declarations')->restrictOnDelete();
            $table->string('receipt_number', 32);
            $table->string('csv', 32);
            $table->date('filed_on');
            $table->string('design_version', 40);
            $table->text('design_source');
            $table->json('boxes');
            $table->string('receipt_path');
            $table->string('receipt_original_name');
            $table->char('receipt_sha256', 64);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('author_name');
            $table->text('reason');
            $table->timestamp('created_at');
            $table->unique(['model', 'receipt_number'], 'filed_tax_declarations_receipt_unique');
            $table->index(['company_profile_id', 'model', 'fiscal_year', 'period'], 'filed_tax_declarations_period_index');
        });
        DB::statement("CREATE UNIQUE INDEX filed_tax_declarations_original_unique ON filed_tax_declarations (company_profile_id, model, fiscal_year, period) WHERE filing_kind = 'original'");

        BackendTableSecurity::restrict('filed_tax_declarations');
    }

    public function down(): void
    {
        Schema::dropIfExists('filed_tax_declarations');
    }
};
