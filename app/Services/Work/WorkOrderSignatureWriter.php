<?php

namespace App\Services\Work;

use App\Models\Installation;
use App\Models\WorkOrder;
use App\Models\WorkOrderAttachment;
use App\Support\Time\BusinessTime;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class WorkOrderSignatureWriter
{
    public function replace(WorkOrder $order, string $name, string $binary, \Closure $authorize): WorkOrder
    {
        $disk = Storage::disk(config('filesystems.private'));
        $path = null;
        try {
            return DB::transaction(function () use ($order, $name, $binary, $authorize, $disk, &$path): WorkOrder {
                Installation::query()->whereKey($order->installation_id)->lockForUpdate()->firstOrFail();
                $locked = WorkOrder::query()->lockForUpdate()->findOrFail($order->id);
                abort_unless($locked->installation_id === $order->installation_id, 409);
                $authorize($locked);
                $locked->assertOpen();
                $previous = $locked->signature_path;
                $path = 'work-orders/'.$locked->id.'/signatures/'.Str::uuid().'.png';
                if (! $disk->put($path, $binary)) {
                    throw new \RuntimeException('Could not store work order signature.');
                }
                $locked->update(['signed_by_name' => $name, 'signature_path' => $path, 'signed_at' => BusinessTime::now()]);
                if ($previous) {
                    DB::afterCommit(function () use ($disk, $previous): void {
                        try {
                            if ($disk->delete($previous)) {
                                return;
                            }
                        } catch (\Throwable $exception) {
                            // The signature is already committed; never undo it here.
                        }
                        try {
                            Log::warning('Work order signature cleanup failed.', ['path' => $previous]);
                        } catch (\Throwable $exception) {
                            // Logging failure must not damage the committed replacement either.
                        }
                    });
                }

                return $locked;
            });
        } catch (\Throwable $exception) {
            if ($path !== null) {
                try {
                    // A callback can fail after commit; never delete a file that is
                    // already referenced, or when its references cannot be checked.
                    if (! WorkOrder::query()->where('signature_path', $path)->exists()
                        && ! WorkOrderAttachment::query()->where('path', $path)->exists()) {
                        $disk->delete($path);
                    }
                } catch (\Throwable $cleanupException) {
                    // Leave the file for reconciliation if checking or deletion fails.
                }
            }
            throw $exception;
        }
    }
}
