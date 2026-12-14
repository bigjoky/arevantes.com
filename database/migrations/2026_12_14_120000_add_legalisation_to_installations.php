<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('installations', function (Blueprint $table) {
            $table->string('cups', 22)->nullable();
            $table->string('cau', 26)->nullable();
            $table->string('cie_number', 60)->nullable();
            $table->date('cie_date')->nullable();
            $table->string('commissioning_reference', 60)->nullable();
            $table->date('commissioning_date')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('installations', function (Blueprint $table) {
            $table->dropColumn(['cups', 'cau', 'cie_number', 'cie_date', 'commissioning_reference', 'commissioning_date']);
        });
    }
};
