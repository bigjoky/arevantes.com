<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Lunar\Base\Migration;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table($this->prefix.'transactions', function (Blueprint $table) {
            $table->string('last_four', 4)->change();
        });
    }

    public function down(): void
    {
        // Arevantes: PostgreSQL no convierte texto a entero sin USING.
        if (DB::connection($this->getConnection())->getDriverName() === 'pgsql') {
            DB::connection($this->getConnection())->statement(
                'alter table "'.$this->prefix.'transactions" alter column "last_four" type smallint using nullif(last_four, \'\')::smallint'
            );

            return;
        }

        Schema::table($this->prefix.'transactions', function (Blueprint $table) {
            $table->smallInteger('last_four')->unsigned()->change();
        });
    }
};
