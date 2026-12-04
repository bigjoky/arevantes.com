<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Commercial\AgreementWorkflow;
use App\Services\Commercial\ExceptionWorkflow;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class CommercialExceptionConcurrencyTest extends TestCase
{
    public function test_concurrent_approvals_are_idempotent_and_overlaps_do_not_partially_commit(): void
    {
        if (DB::getDriverName() !== 'pgsql' || config('database.connections.pgsql.host') !== '127.0.0.1' || ! str_ends_with(DB::connection()->getDatabaseName(), '_ops01_test')) {
            $this->markTestSkipped('Requires a marked local disposable PostgreSQL database.');
        }
        $this->assertSame('arevantes:ops01:synthetic-disposable:v1', DB::selectOne("SELECT shobj_description(oid,'pg_database') AS marker FROM pg_database WHERE datname=current_database()")->marker);
        $this->artisan('migrate:fresh', ['--force' => true])->assertSuccessful();
        foreach (['same', 'overlap', 'separate', 'priority'] as $scenario) {
            $admin = User::factory()->create(['role' => 'admin']);
            $commercial = User::factory()->create(['role' => 'commercial']);
            $agreement = app(AgreementWorkflow::class);
            $version = $agreement->draft($admin, $commercial, 'all', ['type' => 'fixed', 'amount' => '50'], '2090-01-01', null, 'Acuerdo concurrente sintético');
            $agreement->submit($admin, $version, 'Envío concurrente sintético');
            $agreement->approve($admin, $version, 'Aprobación concurrente sintética');
            $workflow = app(ExceptionWorkflow::class);
            $ids = [];
            for ($i = 0; $i < ($scenario === 'same' ? 1 : 2); $i++) {
                $from = $i && $scenario === 'separate' ? '2090-02-01' : '2090-01-01';
                $until = $scenario === 'separate' && ! $i ? '2090-01-31' : null;
                $priority = $scenario === 'priority' && $i ? 11 : 10;
                $ids[] = $workflow->draft($admin, $version, 'all', null, $priority, $from, $until, ['type' => 'fixed', 'amount' => '100'], 'Excepción concurrente sintética')->id;
            }
            $dir = sys_get_temp_dir().'/arevantes-exception-race-'.Str::uuid();
            File::makeDirectory($dir);
            $workers = [];
            try {
                foreach ([0, 1] as $index) {
                    $args = ['directory' => $dir, 'user_id' => $admin->id, 'exception_id' => $ids[$scenario === 'same' ? 0 : $index]];
                    $worker = new Process([PHP_BINARY, base_path('tests/Support/commercial-exception-worker.php'), json_encode($args, JSON_THROW_ON_ERROR)], base_path(), timeout: 30);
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
                $this->assertSame($scenario === 'overlap' ? ['blocked', 'ok'] : ['ok', 'ok'], $results);
                $expected = in_array($scenario, ['separate', 'priority'], true) ? 2 : 1;
                $this->assertSame($expected, DB::table('commercial_agreement_exceptions')->whereIn('id', $ids)->where('status', 'approved')->count());
                $this->assertSame($expected, DB::table('commercial_exception_decisions')->whereIn('exception_id', $ids)->where('decision', 'approved')->count());
                if ($scenario === 'priority') {
                    $this->assertSame($ids[1], $workflow->applicable($version, 'installation', 1, '2090-01-01')->id);
                }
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
