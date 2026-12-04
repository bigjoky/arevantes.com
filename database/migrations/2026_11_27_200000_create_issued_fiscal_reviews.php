<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('issued_fiscal_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_document_id')->constrained()->restrictOnDelete();
            $table->foreignId('reviewed_by')->constrained('users')->restrictOnDelete();
            $table->string('operation_class', 40);
            $table->date('accrued_on');
            $table->string('source_reference', 255);
            $table->text('reason');
            $table->char('evidence_fingerprint', 64);
            $table->json('evidence_snapshot');
            $table->timestamps();
            $table->index(['sales_document_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('issued_fiscal_reviews');
    }
};
