<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_losses', function (Blueprint $table) {
            $table->foreignId('stock_write_off_id')->nullable()->unique()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('stock_losses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('stock_write_off_id');
        });
    }
};
