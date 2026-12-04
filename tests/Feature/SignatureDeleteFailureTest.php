<?php

namespace Tests\Feature;

use App\Models\Installation;
use App\Models\WorkOrder;
use App\Services\Work\WorkOrderSignatureWriter;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SignatureDeleteFailureTest extends TestCase
{
    public function test_exception_after_commit_does_not_delete_the_referenced_signature(): void
    {
        if (DB::getDriverName() !== 'pgsql' || config('database.connections.pgsql.host') !== '/tmp/arevantes-auth-pg-socket' || DB::connection()->getDatabaseName() !== 'arevantes_assignment_test') {
            $this->markTestSkipped('Requires marked disposable PostgreSQL.');
        }
        $this->assertSame('arevantes:assignment:synthetic-disposable:v1', DB::selectOne("SELECT shobj_description(oid,'pg_database') AS marker FROM pg_database WHERE datname=current_database()")->marker);
        $this->artisan('migrate:fresh', ['--force' => true])->assertSuccessful();
        Storage::fake('local');
        $disk = Storage::disk('local');
        $installation = Installation::create(['service_type' => 'solar', 'status' => 'scheduled', 'site_address_line_1' => 'Synthetic']);
        $order = WorkOrder::create(['installation_id' => $installation->id, 'number' => 'SIGN-COMMIT', 'title' => 'Synthetic']);

        try {
            app(WorkOrderSignatureWriter::class)->replace($order, 'Synthetic', 'new', function (): void {
                DB::afterCommit(fn () => throw new \RuntimeException('synthetic post-commit failure'));
            });
            $this->fail('Expected post-commit exception.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('synthetic post-commit failure', $exception->getMessage());
        }
        $path = $order->fresh()->signature_path;
        $this->assertNotNull($path);
        $this->assertSame('new', $disk->get($path));
    }

    public function test_failed_deletion_keeps_committed_replacement_and_old_file(): void
    {
        if (DB::getDriverName() !== 'pgsql' || config('database.connections.pgsql.host') !== '/tmp/arevantes-auth-pg-socket' || DB::connection()->getDatabaseName() !== 'arevantes_assignment_test') {
            $this->markTestSkipped('Requires marked disposable PostgreSQL.');
        }
        $this->assertSame('arevantes:assignment:synthetic-disposable:v1', DB::selectOne("SELECT shobj_description(oid,'pg_database') AS marker FROM pg_database WHERE datname=current_database()")->marker);
        $this->artisan('migrate:fresh', ['--force' => true])->assertSuccessful();
        Storage::fake('local');
        $disk = Storage::disk('local');
        $installation = Installation::create(['service_type' => 'solar', 'status' => 'scheduled', 'site_address_line_1' => 'Synthetic']);
        $order = WorkOrder::create(['installation_id' => $installation->id, 'number' => 'SIGN-DELETE', 'title' => 'Synthetic']);
        $oldPath = 'work-orders/'.$order->id.'/signature.png';
        $order->update(['signature_path' => $oldPath]);
        $disk->put($oldPath, 'old');
        $failingDisk = \Mockery::mock(FilesystemAdapter::class);
        $failingDisk->shouldReceive('put')->once()->andReturnUsing(fn ($path, $contents) => $disk->put($path, $contents));
        $failingDisk->shouldReceive('delete')->once()->with($oldPath)->andReturnFalse();
        Storage::shouldReceive('disk')->once()->andReturn($failingDisk);
        Log::shouldReceive('warning')->once()->with('Work order signature cleanup failed.', ['path' => $oldPath]);

        $replacement = app(WorkOrderSignatureWriter::class)->replace($order, 'Synthetic', 'new', fn () => null);
        $this->assertSame($replacement->signature_path, $order->fresh()->signature_path);
        $this->assertSame('new', $disk->get($replacement->signature_path));
        $this->assertSame('old', $disk->get($oldPath));
    }
}
