<?php

namespace Tests\Feature;

use App\Models\MobileOperation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class SqliteDeleteReservationRaceTest extends TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_http_access_update_returns_conflict_during_a_concurrent_sqlite_write(): void
    {
        $database = config('database.connections.sqlite.database');
        if (DB::getDriverName() !== 'sqlite' || ! is_string($database) || ! str_starts_with($database, '/tmp/arevantes-sqlite-delete-race-') || @file_get_contents(dirname($database).'/.marker') !== 'synthetic-disposable-sqlite-v1') {
            $this->markTestSkipped('Requires marked disposable SQLite file.');
        }
        $this->artisan('migrate:fresh', ['--force' => true])->assertSuccessful();
        DB::statement('PRAGMA journal_mode = WAL');
        DB::statement('PRAGMA busy_timeout = 250');
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create(['role' => 'technician']);
        $directory = dirname($database);
        $worker = new Process([PHP_BINARY, base_path('tests/Support/sqlite-delete-race-worker.php'), json_encode(['directory' => $directory, 'user_id' => $user->id, 'action' => 'hold-write'], JSON_THROW_ON_ERROR)], base_path(), timeout: 20);
        try {
            $worker->start();
            $deadline = microtime(true) + 10;
            while (! file_exists($directory.'/ready') && $worker->isRunning() && microtime(true) < $deadline) {
                usleep(10000);
            }
            $this->assertFileExists($directory.'/ready', $worker->getErrorOutput());
            $this->actingAs($admin)->patchJson(route('admin.users.update', $user), ['permission_profile_id' => $user->permission_profile_id])->assertStatus(409);
            file_put_contents($directory.'/release', 'go');
            $worker->wait();
            $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput());
            $this->assertDatabaseHas('mobile_operations', ['user_id' => $user->id, 'response_status' => 102]);
        } finally {
            if ($worker->isRunning()) {
                $worker->stop();
            }
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_busy_writer_returns_conflict_and_preserves_the_reservation(): void
    {
        $database = config('database.connections.sqlite.database');
        if (DB::getDriverName() !== 'sqlite' || ! is_string($database) || ! str_starts_with($database, '/tmp/arevantes-sqlite-delete-race-') || @file_get_contents(dirname($database).'/.marker') !== 'synthetic-disposable-sqlite-v1') {
            $this->markTestSkipped('Requires marked disposable SQLite file.');
        }
        $this->artisan('migrate:fresh', ['--force' => true])->assertSuccessful();
        DB::statement('PRAGMA journal_mode = WAL');
        $user = User::factory()->create(['role' => 'technician']);
        $directory = dirname($database);
        $worker = new Process([PHP_BINARY, base_path('tests/Support/sqlite-delete-race-worker.php'), json_encode(['directory' => $directory, 'user_id' => $user->id], JSON_THROW_ON_ERROR)], base_path(), timeout: 20);
        try {
            DB::beginTransaction();
            $operation = MobileOperation::create(['user_id' => $user->id, 'key' => (string) Str::uuid(), 'method' => 'POST', 'path' => 'synthetic', 'response_status' => 102]);
            $worker->run();
            $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput());
            $this->assertSame('409', file_get_contents($directory.'/result'));
            DB::commit();
            $this->assertDatabaseHas('users', ['id' => $user->id]);
            $this->assertDatabaseHas('mobile_operations', ['id' => $operation->id, 'user_id' => $user->id, 'response_status' => 102]);
        } finally {
            if (DB::transactionLevel()) {
                DB::rollBack();
            }
            if ($worker->isRunning()) {
                $worker->stop();
            }
        }
    }
}
