<?php

use App\Support\Database\BackendTableSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Append-only reviews of VAT the company self-assesses (intra-EU acquisitions and reverse charge).
        // The latest review of an expense whose evidence is unchanged is the current one; nothing is overwritten.
        Schema::create('self_assessed_vat_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('expense_id')->constrained()->restrictOnDelete();
            $table->string('operation_kind', 40);
            $table->boolean('investment');
            $table->string('legal_basis')->nullable();
            $table->string('supplier_vat_number', 20)->nullable();
            $table->boolean('invoice_mention_confirmed');
            $table->decimal('tax_rate', 5, 2);
            $table->decimal('taxable_base', 14, 2);
            $table->decimal('output_vat', 14, 2);
            $table->decimal('deductible_vat', 14, 2);
            $table->unsignedSmallInteger('accrual_year');
            $table->unsignedTinyInteger('accrual_quarter');
            $table->unsignedSmallInteger('deduction_year');
            $table->unsignedTinyInteger('deduction_quarter');
            $table->char('evidence_fingerprint', 64);
            $table->json('evidence_snapshot');
            $table->string('design_version', 40);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('author_name');
            $table->string('source_reference');
            $table->text('reason');
            $table->timestamp('created_at');
            $table->index(['expense_id', 'id']);
            $table->index(['accrual_year', 'accrual_quarter']);
            $table->index(['deduction_year', 'deduction_quarter']);
        });

        BackendTableSecurity::restrict('self_assessed_vat_reviews');
    }

    public function down(): void
    {
        Schema::dropIfExists('self_assessed_vat_reviews');
    }
};
