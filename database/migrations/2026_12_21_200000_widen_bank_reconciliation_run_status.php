<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * "completed_with_errors" has 21 characters and did not fit in varchar(20):
     * PostgreSQL rejected the final update of any run with a failed posting.
     */
    public function up(): void
    {
        Schema::table('bank_reconciliation_runs', function (Blueprint $table) {
            $table->string('status', 40)->default('running')->change();
        });
    }

    /**
     * Not narrowed back: saved runs may already hold the longer status.
     */
    public function down(): void {}
};
