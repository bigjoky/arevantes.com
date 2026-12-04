<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class AdministratorDeleteConcurrencyTest extends TestCase
{
    public function test_concurrent_deletion_and_http_permission_denial_keep_an_administrator(): void
    {
        if (DB::getDriverName() !== 'pgsql' || config('database.connections.pgsql.host') !== '/tmp/arevantes-auth-pg-socket' || DB::connection()->getDatabaseName() !== 'arevantes_assignment_test') {
            $this->markTestSkipped('Requires marked disposable PostgreSQL.');
        }
        $this->assertSame('arevantes:assignment:synthetic-disposable:v1', DB::selectOne("SELECT shobj_description(oid,'pg_database') AS marker FROM pg_database WHERE datname=current_database()")->marker);
        $this->artisan('migrate:fresh', ['--force' => true])->assertSuccessful();
        $first = User::factory()->create(['role' => 'admin']);
        $second = User::factory()->create(['role' => 'admin']);
        $permission = Permission::where('key', 'manage-access')->firstOrFail();
        $directory = sys_get_temp_dir().'/admin-race-'.str()->uuid();
        File::makeDirectory($directory);
        $leader = new Process([PHP_BINARY, base_path('tests/Support/admin-delete-race-worker.php'), json_encode(['directory' => $directory, 'user_id' => $first->id, 'name' => 'first', 'action' => 'delete'], JSON_THROW_ON_ERROR)], base_path(), timeout: 20);
        $releaser = new Process([PHP_BINARY, base_path('tests/Support/admin-http-release-worker.php'), $directory], base_path(), timeout: 20);
        try {
            $leader->start();
            $deadline = microtime(true) + 10;
            while (! file_exists($directory.'/locked') && $leader->isRunning() && microtime(true) < $deadline) {
                usleep(10000);
            }
            $this->assertFileExists($directory.'/locked', $leader->getErrorOutput());
            DB::statement("SET application_name = 'arevantes_admin_http'");
            $releaser->start();
            $this->actingAs($second)->patchJson(route('admin.users.update', $second), ['permission_profile_id' => $second->permission_profile_id, 'overrides' => [$permission->id => 'deny']])->assertUnprocessable();
            $releaser->wait();
            $leader->wait();
            $this->assertTrue($releaser->isSuccessful(), $releaser->getErrorOutput());
            $this->assertTrue($leader->isSuccessful(), $leader->getErrorOutput());
            $this->assertFileExists($directory.'/observed-http-wait');
            $this->assertSame('deleted', file_get_contents($directory.'/result-first'));
            $this->assertDatabaseHas('users', ['id' => $second->id, 'role' => 'admin']);
            $this->assertDatabaseMissing('user_permission_overrides', ['user_id' => $second->id, 'permission_id' => $permission->id, 'allowed' => false]);
        } finally {
            if ($leader->isRunning()) {
                $leader->stop();
            }
            if ($releaser->isRunning()) {
                $releaser->stop();
            }
            DB::statement("SET application_name = ''");
            File::deleteDirectory($directory);
        }
    }

    public function test_two_concurrent_deletions_keep_one_administrator(): void
    {
        $this->assertConcurrentChangesKeepOneAdministrator('delete');
    }

    public function test_concurrent_deletion_and_demotion_keep_one_administrator(): void
    {
        $this->assertConcurrentChangesKeepOneAdministrator('demote');
    }

    private function assertConcurrentChangesKeepOneAdministrator(string $secondAction): void
    {
        if (DB::getDriverName() !== 'pgsql' || config('database.connections.pgsql.host') !== '/tmp/arevantes-auth-pg-socket' || DB::connection()->getDatabaseName() !== 'arevantes_assignment_test') {
            $this->markTestSkipped('Requires marked disposable PostgreSQL.');
        }
        $this->assertSame('arevantes:assignment:synthetic-disposable:v1', DB::selectOne("SELECT shobj_description(oid,'pg_database') AS marker FROM pg_database WHERE datname=current_database()")->marker);
        $this->artisan('migrate:fresh', ['--force' => true])->assertSuccessful();
        $first = User::factory()->create(['role' => 'admin']);
        $second = User::factory()->create(['role' => 'admin']);
        $directory = sys_get_temp_dir().'/admin-race-'.str()->uuid();
        File::makeDirectory($directory);
        $worker = fn ($name, $user, $action) => new Process([PHP_BINARY, base_path('tests/Support/admin-delete-race-worker.php'), json_encode(['directory' => $directory, 'user_id' => $user->id, 'name' => $name, 'action' => $action], JSON_THROW_ON_ERROR)], base_path(), timeout: 20);
        $a = $worker('first', $first, 'delete');
        $b = $worker('second', $second, $secondAction);
        try {
            $a->start();
            $deadline = microtime(true) + 10;
            while (! file_exists($directory.'/locked') && $a->isRunning() && microtime(true) < $deadline) {
                usleep(10000);
            }
            $this->assertFileExists($directory.'/locked', $a->getErrorOutput());
            $b->start();
            $waiting = false;
            $deadline = microtime(true) + 10;
            while ($b->isRunning() && microtime(true) < $deadline) {
                $waiting = DB::selectOne("SELECT EXISTS (SELECT 1 FROM pg_stat_activity WHERE application_name = 'arevantes_admin_second' AND wait_event_type = 'Lock') AS waiting")->waiting;
                if ($waiting) {
                    break;
                }
                usleep(10000);
            }
            $this->assertTrue((bool) $waiting, $b->getErrorOutput());
            file_put_contents($directory.'/release', 'go');
            $a->wait();
            $b->wait();
            $this->assertTrue($a->isSuccessful(), $a->getErrorOutput());
            $this->assertTrue($b->isSuccessful(), $b->getErrorOutput());
            $this->assertSame('deleted', file_get_contents($directory.'/result-first'));
            $this->assertSame($secondAction === 'delete' ? '422' : '1', file_get_contents($directory.'/result-second'));
            $this->assertDatabaseHas('users', ['id' => $second->id, 'role' => 'admin']);
        } finally {
            if ($a->isRunning()) {
                $a->stop();
            }
            if ($b->isRunning()) {
                $b->stop();
            }
            File::deleteDirectory($directory);
        }
    }
}
