<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Commercial\AgreementWorkflow;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class CommercialAgreementConcurrencyTest extends TestCase
{
    public function test_parallel_approvals_are_idempotent_and_conflicting_dates_are_blocked(): void
    {
        if (DB::getDriverName() !== 'pgsql' || config('database.connections.pgsql.host') !== '127.0.0.1' || ! str_ends_with(DB::connection()->getDatabaseName(), '_ops01_test')) {
            $this->markTestSkipped('Requires a marked local disposable PostgreSQL database.');
        }
        $this->assertSame('arevantes:ops01:synthetic-disposable:v1', DB::selectOne("SELECT shobj_description(oid,'pg_database') AS marker FROM pg_database WHERE datname=current_database()")->marker);
        $this->artisan('migrate:fresh', ['--force' => true])->assertSuccessful();
        foreach (['same', 'conflict'] as $scenario) {
            $admin = User::factory()->create(['role' => 'admin']);
            $commercial = User::factory()->create(['role' => 'commercial']);
            $workflow = app(AgreementWorkflow::class);
            $versions = [];
            for ($i = 0; $i < ($scenario === 'same' ? 1 : 2); $i++) {
                $version = $workflow->draft($admin, $commercial, 'all', ['type' => 'percentage', 'rate' => '2.5'], '2090-01-01', null, 'Prueba de concurrencia');
                $workflow->submit($admin, $version, 'Solicitud de revisión');
                $versions[] = $version->id;
            }
            $dir = sys_get_temp_dir().'/arevantes-agreement-race-'.Str::uuid();
            File::makeDirectory($dir);
            $workers = [];
            try {
                foreach ([0, 1] as $index) {
                    $args = ['directory' => $dir, 'user_id' => $admin->id, 'version_id' => $versions[$scenario === 'same' ? 0 : $index]];
                    $worker = new Process([PHP_BINARY, base_path('tests/Support/commercial-agreement-worker.php'), json_encode($args, JSON_THROW_ON_ERROR)], base_path(), timeout: 30);
                    $worker->start();
                    $workers[] = $worker;
                }
                $deadline = microtime(true) + 10;
                while (count(glob($dir.'/ready-*')) < 2 && microtime(true) < $deadline) {
                    usleep(10000);
                }
                $this->assertCount(2, glob($dir.'/ready-*'));
                file_put_contents($dir.'/go', 'go');
                foreach ($workers as $worker) {
                    $worker->wait();
                    $this->assertTrue($worker->isSuccessful(), $worker->getOutput().$worker->getErrorOutput());
                }
                $results = array_map('file_get_contents', glob($dir.'/result-*'));
                sort($results);
                $this->assertSame($scenario === 'same' ? ['ok', 'ok'] : ['blocked', 'ok'], $results);
                $this->assertSame(1, DB::table('commercial_agreement_versions')->whereIn('id', $versions)->where('status', 'approved')->count());
                $this->assertSame(1, DB::table('commercial_agreement_decisions')->whereIn('version_id', $versions)->where('decision', 'approved')->count());
            } finally {
                foreach ($workers as $worker) {
                    if ($worker->isRunning()) {
                        $worker->stop();
                    }
                }
                File::deleteDirectory($dir);
            }
        }
    }
}
