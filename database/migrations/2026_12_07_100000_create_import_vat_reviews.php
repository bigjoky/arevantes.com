<?php

use App\Support\Database\BackendTableSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Append-only reviews of import VAT liquidated by customs (303 boxes 32-35), taken from the customs declaration
        // (DUA) exactly as stated there. The latest review of an expense whose evidence is unchanged is the current one.
        Schema::create('import_vat_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('expense_id')->constrained()->restrictOnDelete();
            $table->string('customs_reference', 18);
            $table->date('customs_date');
            $table->boolean('investment');
            $table->decimal('taxable_base', 14, 2);
            $table->decimal('import_vat', 14, 2);
            $table->decimal('deductible_vat', 14, 2);
            $table->unsignedSmallInteger('deduction_year');
            $table->unsignedTinyInteger('deduction_quarter');
            $table->boolean('customs_document_confirmed');
            $table->char('evidence_fingerprint', 64);
            $table->json('evidence_snapshot');
            $table->string('design_version', 40);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('author_name');
            $table->string('source_reference');
            $table->text('reason');
            $table->timestamp('created_at');
            $table->index(['expense_id', 'id']);
            $table->index('customs_reference');
            $table->index(['deduction_year', 'deduction_quarter']);
        });

        BackendTableSecurity::restrict('import_vat_reviews');
    }

    public function down(): void
    {
        Schema::dropIfExists('import_vat_reviews');
    }
};
