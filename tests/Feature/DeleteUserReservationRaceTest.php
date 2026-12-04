<?php

namespace Tests\Feature;

use App\Models\MobileOperation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class DeleteUserReservationRaceTest extends TestCase
{
    public function test_deletion_waits_for_concurrent_reservation_and_returns_conflict(): void
    {
        if (DB::getDriverName() !== 'pgsql' || config('database.connections.pgsql.host') !== '/tmp/arevantes-auth-pg-socket' || DB::connection()->getDatabaseName() !== 'arevantes_assignment_test') {
            $this->markTestSkipped('Requires marked disposable PostgreSQL.');
        }
        $this->assertSame('arevantes:assignment:synthetic-disposable:v1', DB::selectOne("SELECT shobj_description(oid,'pg_database') AS marker FROM pg_database WHERE datname=current_database()")->marker);
        $this->artisan('migrate:fresh', ['--force' => true])->assertSuccessful();
        $user = User::factory()->create(['role' => 'technician']);
        $directory = sys_get_temp_dir().'/delete-user-race-'.str()->uuid();
        File::makeDirectory($directory);
        $worker = new Process([PHP_BINARY, base_path('tests/Support/delete-user-race-worker.php'), json_encode(['directory' => $directory, 'user_id' => $user->id], JSON_THROW_ON_ERROR)], base_path(), timeout: 20);
        try {
            DB::beginTransaction();
            MobileOperation::create(['user_id' => $user->id, 'key' => (string) Str::uuid(), 'method' => 'POST', 'path' => 'synthetic', 'response_status' => 102]);
            $worker->start();
            $deadline = microtime(true) + 10;
            $waiting = false;
            while ($worker->isRunning() && microtime(true) < $deadline) {
                DB::statement('SELECT pg_stat_clear_snapshot()');
                $waiting = DB::selectOne("SELECT EXISTS (SELECT 1 FROM pg_stat_activity WHERE application_name = 'arevantes_delete_user_race' AND wait_event_type = 'Lock') AS waiting")->waiting;
                if ($waiting) {
                    break;
                }
                usleep(10000);
            }
            $this->assertTrue((bool) $waiting, $worker->getErrorOutput());
            DB::commit();
            $worker->wait();
            $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput());
            $this->assertSame('409', file_get_contents($directory.'/result'));
            $this->assertDatabaseHas('users', ['id' => $user->id]);
            $this->assertDatabaseHas('mobile_operations', ['user_id' => $user->id, 'response_status' => 102]);
        } finally {
            if (DB::transactionLevel()) {
                DB::rollBack();
            }
            if ($worker->isRunning()) {
                $worker->stop();
            }
            File::deleteDirectory($directory);
        }
    }
}
