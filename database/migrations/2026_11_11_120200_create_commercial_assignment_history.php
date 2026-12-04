<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commercial_assignment_groups', function (Blueprint $table) {
            $table->id();
            $table->string('target_type', 24);
            $table->unsignedBigInteger('target_id');
            $table->timestamps();
            $table->unique(['target_type', 'target_id']);
        });
        Schema::create('commercial_assignment_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_id')->constrained('commercial_assignment_groups')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('status', 16);
            $table->date('effective_from');
            $table->text('reason');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('confirmed_at')->nullable();
            $table->timestamps();
            $table->unique(['group_id', 'version']);
            $table->index(['group_id', 'status', 'effective_from']);
        });
        Schema::create('commercial_assignment_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assignment_version_id')->constrained('commercial_assignment_versions')->restrictOnDelete();
            $table->foreignId('commercial_user_id')->constrained('users')->restrictOnDelete();
            $table->decimal('share', 7, 4);
            $table->foreignId('agreement_version_id')->nullable()->constrained('commercial_agreement_versions')->restrictOnDelete();
            $table->unique(['assignment_version_id', 'commercial_user_id'], 'commercial_assignment_member_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commercial_assignment_members');
        Schema::dropIfExists('commercial_assignment_versions');
        Schema::dropIfExists('commercial_assignment_groups');
    }
};
