<?php

namespace App\Services\Inventory;

use App\Models\UnexpectedReceipt;
use App\Models\User;
use App\Notifications\UnexpectedReceiptNotification;
use App\Services\Security\PermissionResolver;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Throwable;

/** Material sin pedido: se comunica con foto y la oficina lo registra por su circuito. */
class UnexpectedReceipts
{
    public function __construct(private PrivatePhotos $photos, private PermissionResolver $permissions) {}

    /** @param  array<string, mixed>  $data */
    public function submit(User $user, array $data, UploadedFile $photo): UnexpectedReceipt
    {
        $stored = $this->photos->store($photo, 'unexpected-receipts/'.$user->id);
        try {
            $receipt = UnexpectedReceipt::create([...$data, 'user_id' => $user->id, 'status' => 'pending', 'photo_path' => $stored['path'], 'photo_name' => $stored['name'], 'photo_mime_type' => $stored['mime_type']]);
        } catch (Throwable $exception) {
            $this->photos->delete([$stored['path']]);
            throw $exception;
        }
        $reviewers = User::query()->with(['permissionProfile.permissions', 'permissionOverrides'])->whereKeyNot($user->id)->get()
            ->filter(fn (User $candidate) => $this->permissions->allows($candidate, 'manage-purchases'));
        Notification::send($reviewers, new UnexpectedReceiptNotification($receipt, 'submitted'));

        return $receipt;
    }

    /** @param  array{status: string, purchase_document_id?: ?int, decision_notes?: ?string}  $decision */
    public function resolve(UnexpectedReceipt $receipt, User $reviewer, array $decision): void
    {
        $resolved = DB::transaction(function () use ($receipt, $reviewer, $decision): UnexpectedReceipt {
            $locked = UnexpectedReceipt::lockForUpdate()->findOrFail($receipt->id);
            abort_unless($locked->status === 'pending', 422, __('This report has already been closed.'));
            $locked->update([...$decision, 'reviewed_by' => $reviewer->id, 'reviewed_at' => now()]);

            return $locked;
        });
        if ($resolved->user_id !== $reviewer->id) {
            $resolved->user->notify(new UnexpectedReceiptNotification($resolved, $resolved->status));
        }
    }
}
