<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['sales_document_lines' => 'sales_document_id', 'purchase_document_lines' => 'purchase_document_id'] as $table => $documentKey) {
            Schema::table($table, function (Blueprint $blueprint) use ($table, $documentKey) {
                $blueprint->foreignId('parent_line_id')->nullable()->after($documentKey)->constrained($table)->nullOnDelete();
                $blueprint->unsignedTinyInteger('depth')->default(1)->after('parent_line_id');
            });
        }
    }

    public function down(): void
    {
        foreach (['sales_document_lines', 'purchase_document_lines'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropConstrainedForeignId('parent_line_id');
                $blueprint->dropColumn('depth');
            });
        }
    }
};
