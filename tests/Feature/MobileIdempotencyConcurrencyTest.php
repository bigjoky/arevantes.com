<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class MobileIdempotencyConcurrencyTest extends TestCase
{
    public function test_concurrent_retry_cannot_execute_an_in_progress_action(): void
    {
        if (DB::getDriverName() !== 'pgsql' || config('database.connections.pgsql.host') !== '/tmp/arevantes-auth-pg-socket' || DB::connection()->getDatabaseName() !== 'arevantes_assignment_test') {
            $this->markTestSkipped('Requires marked disposable PostgreSQL.');
        }
        $this->assertSame('arevantes:assignment:synthetic-disposable:v1', DB::selectOne("SELECT shobj_description(oid,'pg_database') AS marker FROM pg_database WHERE datname=current_database()")->marker);
        $this->artisan('migrate:fresh', ['--force' => true])->assertSuccessful();
        $user = User::factory()->create(['role' => 'technician']);
        $directory = sys_get_temp_dir().'/mobile-idem-race-'.str()->uuid();
        File::makeDirectory($directory);
        $args = ['directory' => $directory, 'key' => (string) str()->uuid(), 'user_id' => $user->id];
        $worker = fn (string $name) => new Process([PHP_BINARY, base_path('tests/Support/mobile-idempotency-worker.php'), json_encode([...$args, 'worker' => $name], JSON_THROW_ON_ERROR)], base_path(), timeout: 20);
        $first = $worker('first');
        $second = $worker('second');
        try {
            $first->start();
            $deadline = microtime(true) + 10;
            while (! file_exists($directory.'/action-first') && $first->isRunning() && microtime(true) < $deadline) {
                usleep(10000);
            }
            $this->assertFileExists($directory.'/action-first', $first->getErrorOutput());
            try {
                $user->delete();
                $this->fail('Deleting the user must not remove an in-progress operation.');
            } catch (QueryException $exception) {
                $this->assertNotSame('', $exception->getMessage());
            }
            $this->assertDatabaseHas('mobile_operations', ['user_id' => $user->id, 'response_status' => 102]);
            $second->run();
            $this->assertTrue($second->isSuccessful(), $second->getErrorOutput());
            $this->assertSame('409', file_get_contents($directory.'/result-second'));
            $this->assertFileDoesNotExist($directory.'/action-second');
            file_put_contents($directory.'/release', 'ok');
            $first->wait();
            $this->assertTrue($first->isSuccessful(), $first->getErrorOutput());
            $this->assertSame('200', file_get_contents($directory.'/result-first'));
            $this->assertDatabaseCount('mobile_operations', 1);
        } finally {
            if ($first->isRunning()) {
                $first->stop();
            }
            if ($second->isRunning()) {
                $second->stop();
            }
            File::deleteDirectory($directory);
        }
    }
}
