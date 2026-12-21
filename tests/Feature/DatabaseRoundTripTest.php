<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Pdo\Pgsql;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Tests\TestCase;

#[RequiresPhpExtension('pdo_pgsql')]
class DatabaseRoundTripTest extends TestCase
{
    public function test_postgres_uses_one_round_trip_per_query_without_emulating_parameters(): void
    {
        $options = config('database.connections.pgsql.options');
        $this->assertTrue($options[Pgsql::ATTR_DISABLE_PREPARES]);
        $this->assertArrayNotHasKey(\PDO::ATTR_EMULATE_PREPARES, $options);
    }

    public function test_values_keep_their_type_and_are_never_read_as_sql(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Requires PostgreSQL.');
        }
        $text = "'; drop table users; -- ñ €";
        $row = DB::selectOne('select ?::text as text, ?::boolean as flag, ?::integer as number, ?::numeric(12,2) as amount, ?::text as nothing', [$text, false, 7, '10.50', null]);
        $this->assertSame([$text, false, 7, '10.50', null], [$row->text, $row->flag, $row->number, $row->amount, $row->nothing]);
        $this->assertSame([], DB::select('select name from pg_prepared_statements'));
    }
}
