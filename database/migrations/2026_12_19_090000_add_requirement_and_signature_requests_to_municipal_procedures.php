<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('municipal_procedures', function (Blueprint $table): void {
            $table->date('requirement_notified_on')->nullable()->after('requirement_due_on');
            $table->unsignedSmallInteger('requirement_business_days')->nullable()->after('requirement_notified_on');
        });

        // Enlaces para que el titular descargue los impresos y devuelva la versión firmada.
        Schema::create('municipal_signature_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('municipal_procedure_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('channel', 10);
            $table->string('recipient_email')->nullable();
            $table->string('token_hash', 64)->unique();
            $table->json('documents');
            $table->string('status', 20);
            $table->timestamp('expires_at');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('first_viewed_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('failure_reason')->nullable();
            $table->timestamps();
            $table->index(['municipal_procedure_id', 'status']);
        });

        Schema::table('municipal_procedure_attachments', function (Blueprint $table): void {
            $table->foreignId('signature_request_id')->nullable()->after('uploaded_by')
                ->constrained('municipal_signature_requests')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('municipal_procedure_attachments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('signature_request_id');
        });
        Schema::dropIfExists('municipal_signature_requests');
        Schema::table('municipal_procedures', function (Blueprint $table): void {
            $table->dropColumn(['requirement_notified_on', 'requirement_business_days']);
        });
    }
};
