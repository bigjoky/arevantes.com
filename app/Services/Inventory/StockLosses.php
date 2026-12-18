<?php

namespace App\Services\Inventory;

use App\Models\StockLoss;
use App\Models\User;
use App\Notifications\StockLossNotification;
use App\Services\Security\PermissionResolver;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;
use Throwable;

/** Ciclo de la merma: se comunica y solo al confirmarla la oficina se descuenta del libro de existencias. */
class StockLosses
{
    public function __construct(private StockLedger $ledger, private PermissionResolver $permissions) {}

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

    public function confirm(StockLoss $loss, User $reviewer): void
    {
        DB::transaction(function () use ($loss, $reviewer): void {
            $locked = StockLoss::lockForUpdate()->findOrFail($loss->id);
            $this->assertPending($locked);
            $movement = $this->ledger->post([
                'type' => 'adjustment',
                // La columna es uuid en PostgreSQL: clave estable derivada de la merma.
                'operation_key' => Uuid::uuid5(Uuid::NAMESPACE_URL, 'stock-loss-'.$locked->id)->toString(),
                'warehouse_id' => $locked->warehouse_id,
                'work_order_id' => $locked->work_order_id,
                'reference' => __('Stock loss #:id', ['id' => $locked->id]),
                'notes' => $locked->notes,
                'lines' => [['product_id' => $locked->product_id, 'quantity' => -(float) $locked->quantity, 'serials' => $locked->serials]],
            ], $reviewer->id);
            $locked->update(['status' => 'confirmed', 'stock_movement_id' => $movement->id, 'reviewed_by' => $reviewer->id, 'reviewed_at' => now()]);
        });
        $this->notifyReporter($loss, $reviewer, 'confirmed');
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
