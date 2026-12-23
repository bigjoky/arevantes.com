<?php

namespace Tests\Feature;

use App\Models\Opportunity;
use App\Models\Permission;
use App\Models\PermissionProfile;
use App\Models\Person;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class OpportunityReassignmentConcurrencyTest extends TestCase
{
    public function test_revoking_permission_after_authorization_before_write_denies_update(): void
    {
        $this->runLateRevocation('override');
    }

    public function test_changing_role_after_authorization_before_write_denies_update(): void
    {
        $this->runLateRevocation('role');
    }

    public function test_revoking_profile_permission_after_authorization_before_write_denies_update(): void
    {
        $this->runLateRevocation('profile');
    }

    private function runLateRevocation(string $change): void
    {
        if (DB::getDriverName() !== 'pgsql' || config('database.connections.pgsql.host') !== '/tmp/arevantes-auth-pg24-7NAdLU/socket' || DB::connection()->getDatabaseName() !== 'arevantes_auth_nov24_test') {
            $this->markTestSkipped('Requires the marked disposable PostgreSQL instance.');
        }
        $this->assertSame('arevantes:opportunity-race:synthetic:v1', DB::selectOne("SELECT shobj_description(oid,'pg_database') AS marker FROM pg_database WHERE datname=current_database()")->marker);
        $this->artisan('migrate:fresh', ['--force' => true])->assertSuccessful();
        $owner = User::factory()->create(['role' => 'commercial']);
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Synthetic']);
        $opportunity = Opportunity::create(['person_id' => $customer->id, 'owner_user_id' => $owner->id, 'code' => 'SYN-REVOKE', 'title' => 'Original', 'stage' => 'qualified', 'probability' => 30, 'estimated_value' => 100]);
        $directory = sys_get_temp_dir().'/opportunity-race-'.str()->uuid();
        File::makeDirectory($directory);
        $worker = null;
        try {
            $worker = new Process([PHP_BINARY, base_path('tests/Support/opportunity-reassignment-worker.php'), json_encode(['directory' => $directory, 'user' => $owner->id, 'opportunity' => $opportunity->id, 'pause_before_write' => true], JSON_THROW_ON_ERROR)], base_path(), timeout: 20);
            $worker->start();
            $deadline = microtime(true) + 8;
            while (! file_exists($directory.'/before-write') && $worker->isRunning() && microtime(true) < $deadline) {
                usleep(10000);
            }
            $this->assertFileExists($directory.'/before-write', $worker->getErrorOutput());
            $permission = Permission::where('key', 'manage-customers')->firstOrFail();
            if ($change === 'override') {
                $owner->permissionOverrides()->attach($permission, ['allowed' => false]);
            } elseif ($change === 'role') {
                $technician = PermissionProfile::where('slug', 'technician')->firstOrFail();
                $owner->update(['role' => 'technician', 'permission_profile_id' => $technician->id]);
            } else {
                $owner->permissionProfile->permissions()->detach($permission->id);
            }
            file_put_contents($directory.'/resume', 'go');
            $worker->wait();
            $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput());
            $this->assertSame('403', file_get_contents($directory.'/result'));
            $this->assertDatabaseHas('opportunities', ['id' => $opportunity->id, 'title' => 'Original']);
        } finally {
            if ($worker?->isRunning()) {
                $worker->stop();
            }
            File::deleteDirectory($directory);
        }
    }

    public function test_title_update_waits_for_reassignment_and_is_denied_after_access_is_lost(): void
    {
        $this->runRace(false);
    }

    public function test_title_update_waits_for_lock_and_honours_permission_revoked_while_waiting(): void
    {
        $this->runRace(true);
    }

    private function runRace(bool $revokePermission): void
    {
        if (DB::getDriverName() !== 'pgsql' || config('database.connections.pgsql.host') !== '/tmp/arevantes-auth-pg24-7NAdLU/socket' || DB::connection()->getDatabaseName() !== 'arevantes_auth_nov24_test') {
            $this->markTestSkipped('Requires the marked disposable PostgreSQL instance.');
        }
        $this->assertSame('arevantes:opportunity-race:synthetic:v1', DB::selectOne("SELECT shobj_description(oid,'pg_database') AS marker FROM pg_database WHERE datname=current_database()")->marker);
        $this->artisan('migrate:fresh', ['--force' => true])->assertSuccessful();
        $owner = User::factory()->create(['role' => 'commercial']);
        $other = User::factory()->create(['role' => 'commercial']);
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Synthetic']);
        $opportunity = Opportunity::create(['person_id' => $customer->id, 'owner_user_id' => $owner->id, 'code' => 'SYN-RACE', 'title' => 'Original', 'stage' => 'qualified', 'probability' => 30, 'estimated_value' => 100]);
        $directory = sys_get_temp_dir().'/opportunity-race-'.str()->uuid();
        File::makeDirectory($directory);
        $worker = null;
        try {
            DB::beginTransaction();
            Opportunity::whereKey($opportunity->id)->lockForUpdate()->firstOrFail();
            $worker = new Process([PHP_BINARY, base_path('tests/Support/opportunity-reassignment-worker.php'), json_encode(['directory' => $directory, 'user' => $owner->id, 'opportunity' => $opportunity->id], JSON_THROW_ON_ERROR)], base_path(), timeout: 20);
            $worker->start();
            $deadline = microtime(true) + 8;
            while (! file_exists($directory.'/pid') && $worker->isRunning() && microtime(true) < $deadline) {
                usleep(10000);
            }
            $this->assertFileExists($directory.'/pid', $worker->getErrorOutput());
            $pid = (int) file_get_contents($directory.'/pid');
            $waiting = false;
            while (microtime(true) < $deadline && $worker->isRunning()) {
                $waiting = DB::selectOne("select wait_event_type = 'Lock' as waiting from pg_stat_activity where pid = ?", [$pid])?->waiting;
                if ($waiting) {
                    break;
                }
                usleep(10000);
            }
            $this->assertTrue((bool) $waiting, 'The update did not wait for the opportunity lock.');
            if ($revokePermission) {
                $owner->permissionOverrides()->attach(Permission::where('key', 'manage-customers')->firstOrFail(), ['allowed' => false]);
            } else {
                Opportunity::whereKey($opportunity->id)->update(['owner_user_id' => $other->id]);
            }
            DB::commit();
            $worker->wait();
            $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput());
            $this->assertSame('403', file_get_contents($directory.'/result'));
            $this->assertDatabaseHas('opportunities', ['id' => $opportunity->id, 'owner_user_id' => $revokePermission ? $owner->id : $other->id, 'title' => 'Original']);
            $this->assertDatabaseMissing('opportunity_events', ['opportunity_id' => $opportunity->id, 'event_type' => 'details_updated']);
        } finally {
            if (DB::transactionLevel()) {
                DB::rollBack();
            }
            if ($worker?->isRunning()) {
                $worker->stop();
            }
            File::deleteDirectory($directory);
        }
    }
}
