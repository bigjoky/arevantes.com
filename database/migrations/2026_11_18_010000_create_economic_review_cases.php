<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('economic_review_cases', function (Blueprint $t) {
            $t->id();
            $t->uuid('operation_key')->unique();
            $t->string('opening_fingerprint', 64);
            $t->string('reference')->nullable()->unique();
            $t->string('kind');
            $t->string('status')->default('open')->index();
            $t->boolean('has_commission')->default(false);
            $t->foreignId('installation_id')->nullable()->constrained()->restrictOnDelete();
            $t->string('third_party');
            $t->string('currency', 3)->default('EUR');
            $t->foreignId('responsible_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->text('description');
            $t->text('available_documents')->nullable();
            $t->text('pending_documents')->nullable();
            $t->timestamp('opened_at')->index();
            $t->timestamp('resolved_at')->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->text('resolution')->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->unsignedBigInteger('approved_proposal_id')->nullable();
            $t->json('approval_snapshot')->nullable();
            $t->json('closure_snapshot')->nullable();
            $t->timestamps();
        });
        Schema::create('economic_review_case_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('case_id')->constrained('economic_review_cases')->restrictOnDelete();
            $t->foreignId('economic_review_id')->constrained()->restrictOnDelete();
            $t->json('opening_snapshot');
            $t->unique(['case_id', 'economic_review_id']);
        });
        Schema::create('economic_review_case_proposals', function (Blueprint $t) {
            $t->id();
            $t->foreignId('case_id')->constrained('economic_review_cases')->restrictOnDelete();
            $t->string('action');
            $t->text('reason');
            $t->decimal('amount', 14, 2);
            $t->string('currency', 3)->default('EUR');
            $t->foreignId('responsible_id')->constrained('users')->restrictOnDelete();
            $t->text('recommendation');
            $t->json('affected_documents');
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->timestamps();
        });
        Schema::table('economic_review_cases', fn (Blueprint $t) => $t->foreign('approved_proposal_id')->references('id')->on('economic_review_case_proposals')->restrictOnDelete());
        Schema::create('economic_review_case_evidence', function (Blueprint $t) {
            $t->id();
            $t->foreignId('case_id')->constrained('economic_review_cases')->restrictOnDelete();
            $t->foreignId('economic_review_id')->constrained()->restrictOnDelete();
            $t->string('identity', 64);
            $t->string('linked_type')->nullable();
            $t->unsignedBigInteger('linked_id')->nullable();
            $t->foreignId('movement_attachment_id')->nullable()->constrained('economic_review_attachments')->restrictOnDelete();
            $t->foreignId('duplicate_of')->nullable()->constrained('economic_reviews')->restrictOnDelete();
            $t->string('path')->nullable();
            $t->string('name')->nullable();
            $t->string('sha256', 64)->nullable();
            $t->json('document_snapshot')->nullable();
            $t->text('note');
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->timestamps();
            $t->unique(['case_id', 'identity']);
        });
        Schema::create('economic_review_case_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('case_id')->constrained('economic_review_cases')->restrictOnDelete();
            $t->uuid('action_key')->unique();
            $t->string('request_hash', 64);
            $t->string('action');
            $t->text('reason');
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->json('before_snapshot')->nullable();
            $t->json('after_snapshot');
            $t->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('economic_review_case_events');
        Schema::dropIfExists('economic_review_case_evidence');
        Schema::table('economic_review_cases', fn (Blueprint $t) => $t->dropForeign(['approved_proposal_id']));
        Schema::dropIfExists('economic_review_case_proposals');
        Schema::dropIfExists('economic_review_case_movements');
        Schema::dropIfExists('economic_review_cases');
    }
};
