<?php

namespace Tests\Feature;

use App\Models\Installation;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class SignatureConcurrencyTest extends TestCase
{
    public function test_web_and_mobile_signatures_serialize_and_leave_only_the_final_file(): void
    {
        $this->assertSignaturesSerialize('web', 'mobile');
    }

    public function test_mobile_then_web_signatures_serialize_and_leave_only_the_final_file(): void
    {
        $this->assertSignaturesSerialize('mobile', 'web');
    }

    private function assertSignaturesSerialize(string $first, string $second): void
    {
        if (DB::getDriverName() !== 'pgsql' || config('database.connections.pgsql.host') !== '/tmp/arevantes-auth-pg-socket' || DB::connection()->getDatabaseName() !== 'arevantes_assignment_test') {
            $this->markTestSkipped('Requires marked disposable PostgreSQL.');
        }
        $this->assertSame('arevantes:assignment:synthetic-disposable:v1', DB::selectOne("SELECT shobj_description(oid,'pg_database') AS marker FROM pg_database WHERE datname=current_database()")->marker);
        $this->artisan('migrate:fresh', ['--force' => true])->assertSuccessful();
        $user = User::factory()->create(['role' => 'technician']);
        $installation = Installation::create(['service_type' => 'solar', 'status' => 'scheduled', 'site_address_line_1' => 'Synthetic']);
        $order = WorkOrder::create(['installation_id' => $installation->id, 'assigned_user_id' => $user->id, 'number' => 'SIGN-CONCURRENT', 'title' => 'Synthetic']);
        $directory = sys_get_temp_dir().'/signature-race-'.str()->uuid();
        File::makeDirectory($directory);
        $args = ['directory' => $directory, 'user_id' => $user->id, 'order_id' => $order->id];
        $worker = fn (string $name, bool $pause) => new Process([PHP_BINARY, base_path('tests/Support/signature-concurrency-worker.php'), json_encode([...$args, 'worker' => $name, 'pause' => $pause], JSON_THROW_ON_ERROR)], base_path(), timeout: 20);
        $leader = $worker($first, true);
        $follower = $worker($second, false);
        try {
            $leader->start();
            $deadline = microtime(true) + 10;
            while (! file_exists($directory.'/locked') && $leader->isRunning() && microtime(true) < $deadline) {
                usleep(10000);
            }
            $this->assertFileExists($directory.'/locked', $leader->getErrorOutput());
            $follower->start();
            $waiting = false;
            $deadline = microtime(true) + 10;
            while ($follower->isRunning() && microtime(true) < $deadline) {
                $waiting = DB::selectOne('SELECT EXISTS (SELECT 1 FROM pg_stat_activity WHERE application_name = ? AND wait_event_type = ?) AS waiting', ['arevantes_signature_'.$second, 'Lock'])->waiting;
                if ($waiting) {
                    break;
                }
                usleep(10000);
            }
            $this->assertTrue((bool) $waiting, $follower->getErrorOutput());
            file_put_contents($directory.'/release', 'go');
            $leader->wait();
            $follower->wait();
            $this->assertTrue($leader->isSuccessful(), $leader->getErrorOutput());
            $this->assertTrue($follower->isSuccessful(), $follower->getErrorOutput());
            $this->assertSame(ucfirst($second), $order->fresh()->signed_by_name);
            $files = File::allFiles($directory.'/storage/work-orders/'.$order->id);
            $this->assertCount(1, $files);
            $this->assertSame($directory.'/storage/'.$order->fresh()->signature_path, $files[0]->getPathname());
        } finally {
            if ($leader->isRunning()) {
                $leader->stop();
            }
            if ($follower->isRunning()) {
                $follower->stop();
            }
            File::deleteDirectory($directory);
        }
    }
}
