<?php

use App\Support\Database\BackendTableSecurity;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        // Their creating migrations did not restrict them. Idempotent: also covers databases where they already exist.
        foreach (['issued_fiscal_reviews', 'issued_fiscal_event_cases', 'issued_fiscal_event_versions', 'issued_fiscal_event_links'] as $table) {
            BackendTableSecurity::restrict($table);
        }
    }

    public function down(): void
    {
        // A rollback must not grant public access to private backend data.
    }
};
