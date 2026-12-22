<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('municipal_procedure_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('municipal_procedure_id')->constrained()->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 40);
            $table->string('original_name');
            $table->string('path');
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size');
            $table->string('file_hash', 64);
            $table->timestamps();
            $table->unique(['municipal_procedure_id', 'file_hash'], 'municipal_attachment_hash_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('municipal_procedure_attachments');
    }
};
