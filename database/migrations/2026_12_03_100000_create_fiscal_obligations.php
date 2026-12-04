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
        // Official deadlines exactly as published by the AEAT; corrections supersede, never overwrite.
        Schema::create('fiscal_calendar_deadlines', function (Blueprint $table): void {
            $table->id();
            $table->unsignedSmallInteger('calendar_year');
            $table->string('model', 8);
            $table->unsignedSmallInteger('fiscal_year');
            $table->string('period', 4);
            $table->string('periodicity', 12);
            $table->string('deadline_kind', 16);
            $table->date('starts_on')->nullable();
            $table->date('ends_on');
            $table->string('condition', 64)->nullable();
            $table->text('source_url');
            $table->date('source_updated_on')->nullable();
            $table->date('source_consulted_on');
            $table->char('source_hash', 64);
            $table->string('catalog_version', 40);
            $table->string('status', 12);
            $table->timestamp('valid_from');
            $table->timestamp('valid_to')->nullable();
            $table->foreignId('superseded_by_id')->nullable()->constrained('fiscal_calendar_deadlines')->restrictOnDelete();
            $table->timestamps();
            $table->index(['calendar_year', 'status']);
        });
        DB::statement("CREATE UNIQUE INDEX fiscal_calendar_deadlines_published_unique ON fiscal_calendar_deadlines (model, fiscal_year, period, periodicity, deadline_kind) WHERE status = 'published'");

        Schema::create('fiscal_obligations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_profile_id')->constrained()->restrictOnDelete();
            $table->string('model', 8);
            $table->unsignedSmallInteger('fiscal_year');
            $table->string('period', 4);
            $table->string('periodicity', 12);
            $table->foreignId('filing_deadline_id')->nullable()->constrained('fiscal_calendar_deadlines')->restrictOnDelete();
            $table->string('applicability', 16);
            $table->foreignId('census_version_id')->nullable()->constrained('company_census_versions')->restrictOnDelete();
            $table->string('status', 16);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('author_name');
            $table->text('reason');
            $table->timestamps();
            $table->unique(['company_profile_id', 'model', 'fiscal_year', 'period'], 'fiscal_obligations_identity_unique');
        });

        Schema::create('fiscal_obligation_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('fiscal_obligation_id')->constrained()->restrictOnDelete();
            $table->string('event', 32);
            $table->json('payload');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('author_name');
            $table->timestamp('created_at');
        });

        foreach (['fiscal_calendar_deadlines', 'fiscal_obligations', 'fiscal_obligation_events'] as $table) {
            BackendTableSecurity::restrict($table);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('fiscal_obligation_events');
        Schema::dropIfExists('fiscal_obligations');
        Schema::dropIfExists('fiscal_calendar_deadlines');
    }
};
