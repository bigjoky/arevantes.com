<?php

use App\Support\Database\BackendTableSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Append-only versions of a declaration draft (303, 390, 347): every saved or confirmed state is a new row with
        // the origin of each value. Only a confirmed version may produce a file. Never touches books or settlements.
        Schema::create('tax_declaration_drafts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_profile_id')->constrained()->restrictOnDelete();
            $table->string('model', 8);
            $table->unsignedSmallInteger('fiscal_year');
            $table->string('period', 4);
            $table->string('filing_kind', 16);
            $table->string('corrected_receipt_number', 32)->nullable();
            $table->unsignedInteger('version');
            $table->string('status', 12);
            $table->string('layout_version', 40);
            $table->char('layout_sha256', 64);
            $table->json('content');
            $table->char('proposal_fingerprint', 64);
            $table->json('checks')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('author_name');
            $table->text('reason');
            $table->timestamp('created_at');
            $table->unique(['company_profile_id', 'model', 'fiscal_year', 'period', 'version'], 'tax_declaration_drafts_version_unique');
        });

        // Files generated from confirmed drafts, kept with their hash. Generating a file never files it.
        Schema::create('tax_declaration_exports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tax_declaration_draft_id')->constrained()->restrictOnDelete();
            $table->string('file_name');
            $table->string('path');
            $table->char('sha256', 64);
            $table->unsignedInteger('bytes');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('author_name');
            $table->timestamp('created_at');
        });

        BackendTableSecurity::restrict('tax_declaration_drafts');
        BackendTableSecurity::restrict('tax_declaration_exports');
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_declaration_exports');
        Schema::dropIfExists('tax_declaration_drafts');
    }
};
