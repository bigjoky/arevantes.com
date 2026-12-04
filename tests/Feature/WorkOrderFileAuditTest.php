<?php

namespace Tests\Feature;

use App\Models\Installation;
use App\Models\WorkOrder;
use App\Services\Work\WorkOrderSignatureWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WorkOrderFileAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_report_finds_rollback_and_failed_deletion_candidates_without_deleting_referenced_files(): void
    {
        Storage::fake('local');
        $disk = Storage::disk('local');
        $installation = Installation::create(['service_type' => 'solar', 'status' => 'scheduled', 'site_address_line_1' => 'Synthetic']);
        $order = WorkOrder::create(['installation_id' => $installation->id, 'number' => 'FILES-1', 'title' => 'Synthetic']);
        $order->update(['signature_path' => 'work-orders/'.$order->id.'/old.png']);
        $disk->put($order->signature_path, 'previous signature');
        $attachmentPath = 'work-orders/'.$order->id.'/referenced.png';
        $disk->put($attachmentPath, 'attachment');
        $order->attachments()->create(['kind' => 'photo', 'original_name' => 'synthetic.png', 'path' => $attachmentPath, 'mime_type' => 'image/png', 'size' => 10]);
        $failedDelete = 'work-orders/'.$order->id.'/failed-delete.png';
        $disk->put($failedDelete, 'residual');

        DB::beginTransaction();
        $replacement = app(WorkOrderSignatureWriter::class)->replace($order, 'Synthetic', 'new signature', fn () => null)->signature_path;
        DB::rollBack();
        $this->assertSame('work-orders/'.$order->id.'/old.png', $order->fresh()->signature_path);
        $this->travel(2)->hours();
        $this->artisan('work-orders:audit-files', ['--older-than-hours' => '1'])
            ->expectsOutput($failedDelete)
            ->expectsOutput($replacement)
            ->doesntExpectOutput($order->signature_path)
            ->doesntExpectOutput($attachmentPath)
            ->assertSuccessful();
        foreach ([$replacement, $failedDelete, $order->signature_path, $attachmentPath] as $path) {
            $disk->assertExists($path);
        }
    }
}
