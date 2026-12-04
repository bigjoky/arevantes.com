<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('economic_reviews', function (Blueprint $t) {
            $t->string('economic_nature')->nullable()->index();
            $t->foreignId('commercial_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->json('commission_details')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('economic_reviews', function (Blueprint $t) {
            $t->dropConstrainedForeignId('commercial_user_id');
            $t->dropIndex(['economic_nature']);
            $t->dropColumn(['economic_nature', 'commission_details']);
        });
    }
};
