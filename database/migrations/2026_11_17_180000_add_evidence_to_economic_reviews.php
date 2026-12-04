<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('economic_reviews', fn (Blueprint $t) => $t->json('review_evidence')->nullable());
    }

    public function down(): void
    {
        Schema::table('economic_reviews', fn (Blueprint $t) => $t->dropColumn('review_evidence'));
    }
};
