<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Trámites municipales de una instalación (declaración responsable de obra,
     * bonificaciones de ICIO e IBI). La presentación se hace fuera de la app, en
     * la sede electrónica del ayuntamiento; aquí se prepara y se sigue.
     */
    public function up(): void
    {
        Schema::create('municipal_procedures', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('installation_id')->constrained()->cascadeOnDelete();
            $table->string('municipality', 40);
            $table->string('type', 40);
            $table->string('status', 20)->default('draft');
            $table->json('data')->nullable();
            $table->string('registry_number', 80)->nullable();
            $table->date('submitted_on')->nullable();
            $table->date('requirement_due_on')->nullable();
            $table->date('resolved_on')->nullable();
            $table->text('resolution_note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['installation_id', 'type']);
            $table->index(['municipality', 'status']);
        });

        Schema::create('municipal_procedure_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('municipal_procedure_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 30);
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20)->nullable();
            $table->text('note')->nullable();
            $table->timestamp('occurred_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('municipal_procedure_events');
        Schema::dropIfExists('municipal_procedures');
    }
};
