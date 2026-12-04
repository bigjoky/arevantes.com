<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commercial_agreements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('commercial_user_id')->constrained('users')->restrictOnDelete();
            $table->string('scope', 40);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['commercial_user_id', 'scope']);
        });

        Schema::create('commercial_agreement_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agreement_id')->constrained('commercial_agreements')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->unsignedInteger('revision')->default(0);
            $table->string('status', 24)->default('draft');
            $table->date('effective_from');
            $table->date('effective_until')->nullable();
            $table->json('conditions');
            $table->text('reason');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('approved_at')->nullable();
            $table->timestamps();
            $table->unique(['agreement_id', 'version']);
            $table->index(['agreement_id', 'status', 'effective_from']);
        });

        Schema::create('commercial_agreement_decisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('version_id')->constrained('commercial_agreement_versions')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('decision', 24);
            $table->text('reason');
            $table->json('before')->nullable();
            $table->json('after');
            $table->timestampTz('created_at');
            $table->index(['version_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commercial_agreement_decisions');
        Schema::dropIfExists('commercial_agreement_versions');
        Schema::dropIfExists('commercial_agreements');
    }
};
