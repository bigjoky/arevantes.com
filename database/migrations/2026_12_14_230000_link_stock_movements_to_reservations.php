<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->foreignId('stock_reservation_id')->nullable()->constrained()->nullOnDelete();
        });
        Schema::table('stock_reservations', function (Blueprint $table) {
            $table->string('release_reason', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('stock_reservations', fn (Blueprint $table) => $table->dropColumn('release_reason'));
        Schema::table('stock_movements', fn (Blueprint $table) => $table->dropConstrainedForeignId('stock_reservation_id'));
    }
};
