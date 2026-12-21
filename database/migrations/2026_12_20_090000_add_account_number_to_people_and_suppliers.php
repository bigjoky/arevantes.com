<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Customer and supplier number: it gives the third party's subaccounts (430·00718, 400·00718, 410·00718). */
    public function up(): void
    {
        Schema::table('people', fn (Blueprint $table) => $table->unsignedInteger('account_number')->nullable()->unique()->after('receivable_account_code'));
        Schema::table('suppliers', fn (Blueprint $table) => $table->unsignedInteger('account_number')->nullable()->unique()->after('legal_name'));
    }

    public function down(): void
    {
        Schema::table('people', fn (Blueprint $table) => $table->dropColumn('account_number'));
        Schema::table('suppliers', fn (Blueprint $table) => $table->dropColumn('account_number'));
    }
};
