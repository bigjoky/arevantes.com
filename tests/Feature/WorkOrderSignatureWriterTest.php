<?php

namespace Tests\Feature;

use App\Models\Installation;
use App\Models\WorkOrder;
use App\Services\Work\WorkOrderSignatureWriter;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WorkOrderSignatureWriterTest extends TestCase
{
    use RefreshDatabase;

    public function test_storage_failure_keeps_previous_signature_reference(): void
    {
        $installation = Installation::create(['service_type' => 'solar', 'status' => 'scheduled', 'site_address_line_1' => 'Synthetic']);
        $order = WorkOrder::create(['installation_id' => $installation->id, 'number' => 'SIGN-STORAGE', 'title' => 'Synthetic', 'signature_path' => 'old-signature.png']);
        $disk = \Mockery::mock(FilesystemAdapter::class);
        $disk->shouldReceive('put')->once()->andReturnFalse();
        $disk->shouldReceive('delete')->once()->andReturnTrue();
        Storage::shouldReceive('disk')->once()->andReturn($disk);

        try {
            app(WorkOrderSignatureWriter::class)->replace($order, 'Synthetic', 'new', fn () => null);
            $this->fail('Expected the storage write to fail.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Could not store work order signature.', $exception->getMessage());
        }

        $this->assertSame('old-signature.png', $order->fresh()->signature_path);
    }

    public function test_database_failure_keeps_previous_signature_and_removes_new_file(): void
    {
        Storage::fake('local');
        $disk = Storage::disk('local');
        $installation = Installation::create(['service_type' => 'solar', 'status' => 'scheduled', 'site_address_line_1' => 'Synthetic']);
        $order = WorkOrder::create(['installation_id' => $installation->id, 'number' => 'SIGN-FAIL', 'title' => 'Synthetic', 'signature_path' => 'old-signature.png']);
        $disk->put('old-signature.png', 'old');
        Event::listen('eloquent.updating: '.WorkOrder::class, fn () => throw new \RuntimeException('synthetic database failure'));

        try {
            app(WorkOrderSignatureWriter::class)->replace($order, 'Synthetic', 'new', fn () => null);
            $this->fail('Expected the write to fail.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('synthetic database failure', $exception->getMessage());
        }

        $this->assertSame('old-signature.png', $order->fresh()->signature_path);
        $this->assertSame('old', $disk->get('old-signature.png'));
        $this->assertSame([], $disk->allFiles('work-orders/'.$order->id));
    }
}
