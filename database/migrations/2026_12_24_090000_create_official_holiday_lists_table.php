<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('official_holiday_lists', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year');
            // INE code of the town for its local holidays; empty for the national list of the BOE.
            $table->string('municipality', 5)->default('');
            $table->string('reference', 30)->nullable();
            $table->json('days')->nullable();
            $table->timestamps();
            $table->unique(['year', 'municipality']);
        });
        Schema::table('company_profiles', fn (Blueprint $table) => $table->string('holiday_municipality', 5)->nullable());
    }

    public function down(): void
    {
        Schema::table('company_profiles', fn (Blueprint $table) => $table->dropColumn('holiday_municipality'));
        Schema::dropIfExists('official_holiday_lists');
    }
};
