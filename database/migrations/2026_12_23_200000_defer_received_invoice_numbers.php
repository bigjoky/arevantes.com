<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Received invoices and expenses get their internal number when the quarter or the year is closed, not on registration. */
return new class extends Migration
{
    private const TABLES = ['purchase_documents', 'expenses'];

    public function up(): void
    {
        $this->nullable(true);
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if (DB::table($table)->whereNull('number')->exists()) {
                throw new RuntimeException("Documents without number in $table: close their period before reverting.");
            }
        }
        $this->nullable(false);
    }

    private function nullable(bool $nullable): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            foreach (self::TABLES as $table) {
                DB::statement("ALTER TABLE $table ALTER COLUMN number ".($nullable ? 'DROP' : 'SET').' NOT NULL');
            }

            return;
        }
        // Rebuilding the table would drop the identity triggers and break the view that reads it. Changing only the
        // NOT NULL constraint in the stored definition is the procedure documented by SQLite (lang_altertable, 7).
        [$from, $to] = ['"number" varchar not null', '"number" varchar'];
        DB::statement('PRAGMA writable_schema = ON');
        foreach (self::TABLES as $table) {
            DB::update("UPDATE sqlite_master SET sql = replace(sql, ?, ?) WHERE type = 'table' AND name = ?",
                $nullable ? [$from, $to, $table] : [$to.',', $from.',', $table]);
        }
        DB::statement('PRAGMA writable_schema = RESET');
    }
};
