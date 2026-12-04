<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 0 of the functional redesign: daily, aggregated usage per named route.
 * Only the route name is stored (no URL, parameters, payload or time of day).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_usage_days', function (Blueprint $table) {
            $table->id();
            $table->date('day');
            $table->string('route_name', 150);
            $table->string('method', 10);
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 40)->nullable();
            $table->unsignedInteger('hits')->default(0);
            $table->unique(['day', 'route_name', 'method', 'user_id'], 'platform_usage_days_identity_unique');
            $table->index(['route_name', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_usage_days');
    }
};
