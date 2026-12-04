<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('issued_fiscal_event_cases', function (Blueprint $table) {
            $table->id();
            $table->string('event_type', 24);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['event_type', 'id']);
        });

        Schema::create('issued_fiscal_event_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('case_id')->constrained('issued_fiscal_event_cases')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->foreignId('authored_by')->constrained('users')->restrictOnDelete();
            $table->date('evidence_date')->nullable();
            $table->string('source_reference', 255)->nullable();
            $table->text('reason');
            $table->boolean('evidence_confirmed')->default(false);
            $table->json('source_references');
            $table->json('details');
            $table->char('evidence_fingerprint', 64);
            $table->json('evidence_snapshot');
            $table->timestamps();
            $table->unique(['case_id', 'version']);
            $table->index(['case_id', 'id']);
        });

        Schema::create('issued_fiscal_event_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('version_id')->constrained('issued_fiscal_event_versions')->restrictOnDelete();
            $table->string('role', 32);
            $table->foreignId('sales_document_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('sales_document_payment_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('quote_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('sales_document_line_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('document_delivery_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamps();
            $table->index(['version_id', 'role']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('issued_fiscal_event_links');
        Schema::dropIfExists('issued_fiscal_event_versions');
        Schema::dropIfExists('issued_fiscal_event_cases');
    }
};
