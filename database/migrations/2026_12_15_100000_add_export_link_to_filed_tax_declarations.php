<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The file a filing was imported from, when it came from Arevantes. Nullable and without backfill: filings made
        // outside Arevantes have no file. One filing per file. Set only when the filing is recorded (append-only rows).
        Schema::table('filed_tax_declarations', function (Blueprint $table): void {
            // SQLite (tests only) cannot add a foreign key without rebuilding the table, which would drop the partial
            // unique index of original filings; there the link is a plain unique column.
            if (DB::getDriverName() === 'sqlite') {
                $table->unsignedBigInteger('tax_declaration_export_id')->nullable()->unique();
            } else {
                $table->foreignId('tax_declaration_export_id')->nullable()->unique()->constrained('tax_declaration_exports')->restrictOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('filed_tax_declarations', function (Blueprint $table): void {
            if (DB::getDriverName() === 'sqlite') {
                $table->dropUnique(['tax_declaration_export_id']);
                $table->dropColumn('tax_declaration_export_id');
            } else {
                $table->dropConstrainedForeignId('tax_declaration_export_id');
            }
        });
    }
};
