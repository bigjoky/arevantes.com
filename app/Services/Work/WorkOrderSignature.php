<?php

namespace App\Services\Work;

use App\Models\WorkOrder;
use App\Models\User;
use App\Support\Time\BusinessTime;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class WorkOrderSignature
{
    public function capture(WorkOrder $order, User $actor, string $name, string $binary): WorkOrder
    {
        $disk = Storage::disk(config('filesystems.private'));
        $path = null;

        try {
            return DB::transaction(function () use ($order, $actor, $name, $binary, $disk, &$path): WorkOrder {
                $locked = WorkOrder::query()->lockForUpdate()->findOrFail($order->id);
                if ($actor->hasRole('technician')) {
                    abort_unless($locked->assigned_user_id === $actor->id, 403);
                }
                if (in_array($locked->status, ['completed', 'cancelled'], true)) {
                    throw ValidationException::withMessages(['signature' => __('A closed work order cannot accept a new signature.')]);
                }
                if ($locked->signature_path) {
                    throw ValidationException::withMessages(['signature' => __('A signature is already recorded for this work order.')]);
                }
                $path = "work-orders/{$locked->id}/signatures/".Str::uuid().'.png';
                if (! $disk->put($path, $binary)) {
                    throw new \RuntimeException('Could not store the work order signature.');
                }
                $locked->update(['signed_by_name' => $name, 'signature_path' => $path, 'signed_at' => BusinessTime::now()]);

                return $locked;
            });
        } catch (Throwable $exception) {
            if ($path !== null) {
                $disk->delete($path);
            }
            throw $exception;
        }
    }
}
