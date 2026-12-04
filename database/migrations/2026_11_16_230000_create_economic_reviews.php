<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('economic_reviews', function (Blueprint $t) {
            $t->id();
            $t->uuid('operation_key')->unique();
            $t->string('fingerprint', 64)->unique();
            $t->string('type');
            $t->date('effective_date');
            $t->decimal('amount', 14, 2);
            $t->string('concept');
            $t->string('method');
            $t->string('third_party');
            $t->foreignId('installation_id')->nullable()->constrained()->restrictOnDelete();
            $t->string('document_reference')->nullable();
            $t->text('notes')->nullable();
            $t->string('document_status');
            $t->string('status');
            $t->boolean('needs_correction')->default(false);
            $t->text('review_reason')->nullable();
            $t->string('linked_type')->nullable();
            $t->unsignedBigInteger('linked_id')->nullable();
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
            $t->index(['status', 'effective_date']);
        });
        Schema::create('economic_review_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('economic_review_id')->constrained()->restrictOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->string('action');
            $t->json('snapshot');
            $t->timestamp('created_at');
        });
        Schema::create('economic_review_attachments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('economic_review_id')->constrained()->restrictOnDelete();
            $t->string('path');
            $t->string('name');
            $t->string('sha256', 64);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('economic_review_attachments');
        Schema::dropIfExists('economic_review_events');
        Schema::dropIfExists('economic_reviews');
    }
};
