<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('installations', function (Blueprint $table) {
            $table->string('cadastral_reference', 20)->nullable()->after('site_country')->index();
        });

        Schema::table('sales_documents', function (Blueprint $table) {
            $table->json('site_snapshot')->nullable()->after('customer_snapshot');
        });
    }

    public function down(): void
    {
        Schema::table('sales_documents', function (Blueprint $table) {
            $table->dropColumn('site_snapshot');
        });

        Schema::table('installations', function (Blueprint $table) {
            $table->dropIndex(['cadastral_reference']);
            $table->dropColumn('cadastral_reference');
        });
    }
};
