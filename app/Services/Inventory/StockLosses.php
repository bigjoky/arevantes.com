<?php

namespace App\Services\Inventory;

use App\Models\StockLoss;
use App\Models\StockWriteOff;
use App\Models\User;
use App\Notifications\StockLossNotification;
use App\Services\Security\PermissionResolver;
use App\Support\Time\BusinessTime;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Ciclo de la merma comunicada: solo al confirmarla la oficina pasa al registro de mermas (cuarentena). */
class StockLosses
{
    private const WRITE_OFF_REASONS = ['broken' => 'breakage', 'lost' => 'loss', 'defective' => 'defect', 'expired' => 'obsolescence', 'other' => 'other'];

    public function __construct(private StockWriteOffWorkflow $writeOffs, private PermissionResolver $permissions) {}

    /** @param  array<string, mixed>  $data */
    public function submit(User $user, array $data, ?UploadedFile $photo): StockLoss
    {
        $disk = Storage::disk(config('filesystems.private'));
        $path = null;
        if ($photo) {
            $path = $photo->store('stock-losses/'.$user->id, config('filesystems.private'));
            if (! is_string($path) || $path === '') {
                throw ValidationException::withMessages(['photo' => __('The photo could not be stored. Please try again.')]);
            }
        }
        try {
            $loss = StockLoss::create([
                ...$data,
                'user_id' => $user->id,
                'status' => 'pending',
                'photo_path' => $path,
                'photo_name' => $photo ? Str::limit($photo->getClientOriginalName(), 250, '') : null,
                'photo_mime_type' => $photo?->getMimeType(),
            ]);
        } catch (Throwable $exception) {
            if ($path) {
                $disk->delete($path);
            }
            throw $exception;
        }
        $reviewers = User::query()->with(['permissionProfile.permissions', 'permissionOverrides'])->whereKeyNot($user->id)->get()
            ->filter(fn (User $candidate) => $this->permissions->allows($candidate, 'manage-catalog'));
        Notification::send($reviewers, new StockLossNotification($loss->load(['user', 'product']), 'submitted'));

        return $loss;
    }

    /** Cancela una merma propia pendiente. Repetirlo sobre una ya cancelada no es un error. */
    public function cancel(StockLoss $loss): StockLoss
    {
        return DB::transaction(function () use ($loss): StockLoss {
            $locked = StockLoss::lockForUpdate()->findOrFail($loss->id);
            if ($locked->status !== 'cancelled') {
                $this->assertPending($locked);
                $locked->update(['status' => 'cancelled']);
            }

            return $locked;
        });
    }

    /**
     * Confirma la merma por el circuito de mermas: el material pasa a cuarentena con la foto como
     * evidencia, y desde allí se da de baja (con su umbral de aprobación) o se recupera.
     */
    public function confirm(StockLoss $loss, ?int $quarantineWarehouseId, string $responsibleParty, User $reviewer): StockWriteOff
    {
        $disk = Storage::disk(config('filesystems.private'));
        $copy = null;
        try {
            $writeOff = DB::transaction(function () use ($loss, $quarantineWarehouseId, $responsibleParty, $reviewer, $disk, &$copy): StockWriteOff {
                $locked = StockLoss::lockForUpdate()->with(['user', 'workOrder'])->findOrFail($loss->id);
                $this->assertPending($locked);
                $writeOff = $this->writeOffs->report([
                    'product_id' => $locked->product_id,
                    'origin_warehouse_id' => $locked->warehouse_id,
                    'quarantine_warehouse_id' => $quarantineWarehouseId,
                    'installation_id' => $locked->workOrder?->installation_id,
                    'quantity' => $locked->quantity,
                    'serials' => $locked->serials,
                    'reason' => self::WRITE_OFF_REASONS[$locked->reason],
                    'responsible_party' => $responsibleParty,
                    'description' => trim(__('Stock loss #:id reported by :name.', ['id' => $locked->id, 'name' => $locked->user->name])."\n".$locked->notes),
                    'occurred_on' => $locked->created_at->copy()->setTimezone(BusinessTime::zone())->toDateString(),
                ], $reviewer);
                if ($locked->photo_path) {
                    // Copia propia: la baja y la comunicación conservan cada una su foto.
                    $copy = 'stock-write-offs/'.Str::uuid().'/'.basename($locked->photo_path);
                    if (! $disk->copy($locked->photo_path, $copy)) {
                        throw ValidationException::withMessages(['photo' => __('The photo could not be stored. Please try again.')]);
                    }
                    $writeOff->attachments()->create(['kind' => 'evidence', 'path' => $copy, 'original_name' => $locked->photo_name, 'mime_type' => $locked->photo_mime_type, 'size' => $disk->size($copy), 'uploaded_by' => $locked->user_id]);
                }
                $locked->update(['status' => 'confirmed', 'stock_movement_id' => $writeOff->quarantine_movement_id, 'stock_write_off_id' => $writeOff->id, 'reviewed_by' => $reviewer->id, 'reviewed_at' => now()]);

                return $writeOff;
            });
        } catch (Throwable $exception) {
            if ($copy) {
                $disk->delete($copy);
            }
            throw $exception;
        }
        $this->notifyReporter($loss, $reviewer, 'confirmed');

        return $writeOff;
    }

    public function reject(StockLoss $loss, string $reason, User $reviewer): void
    {
        DB::transaction(function () use ($loss, $reason, $reviewer): void {
            $locked = StockLoss::lockForUpdate()->findOrFail($loss->id);
            $this->assertPending($locked);
            $locked->update(['status' => 'rejected', 'decision_notes' => $reason, 'reviewed_by' => $reviewer->id, 'reviewed_at' => now()]);
        });
        $this->notifyReporter($loss, $reviewer, 'rejected');
    }

    private function assertPending(StockLoss $loss): void
    {
        abort_unless($loss->status === 'pending', 422, __('This stock loss has already been reviewed or cancelled.'));
    }

    private function notifyReporter(StockLoss $loss, User $reviewer, string $event): void
    {
        $loss->refresh()->load(['user', 'product']);
        if ($loss->user_id !== $reviewer->id) {
            $loss->user->notify(new StockLossNotification($loss, $event));
        }
    }
}
