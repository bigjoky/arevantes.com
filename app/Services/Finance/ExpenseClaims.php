<?php

namespace App\Services\Finance;

use App\Models\Expense;
use App\Models\ExpenseClaim;
use App\Models\User;
use App\Notifications\ExpenseClaimNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Ciclo del gasto comunicado: se comunica, un administrador decide y solo al aprobar se contabiliza. */
class ExpenseClaims
{
    public function __construct(private ReceivedInvoiceIntake $intake) {}

    /** @param  array<string, mixed>  $data */
    public function submit(User $user, array $data, UploadedFile $receipt): ExpenseClaim
    {
        $hash = hash_file('sha256', $receipt->getRealPath());
        $duplicate = fn () => ValidationException::withMessages(['receipt' => __('This receipt has already been submitted.')]);
        if (ExpenseClaim::where('active_receipt_hash', $hash)->exists()) {
            throw $duplicate();
        }
        $disk = Storage::disk(config('filesystems.private'));
        $path = $receipt->store('expense-claims/'.$user->id, config('filesystems.private'));
        if (! is_string($path) || $path === '') {
            throw ValidationException::withMessages(['receipt' => __('The expense document could not be stored. Please try again.')]);
        }
        try {
            $claim = DB::transaction(fn () => ExpenseClaim::create([
                ...$data,
                'user_id' => $user->id,
                'currency' => 'EUR',
                'status' => 'pending',
                'receipt_name' => Str::limit($receipt->getClientOriginalName(), 250, ''),
                'receipt_path' => $path,
                'receipt_mime_type' => $receipt->getMimeType() ?: 'application/octet-stream',
                'receipt_size' => $receipt->getSize(),
                'active_receipt_hash' => $hash,
            ]));
        } catch (UniqueConstraintViolationException) {
            $disk->delete($path);
            throw $duplicate();
        } catch (Throwable $exception) {
            $disk->delete($path);
            throw $exception;
        }
        Notification::send(User::where('role', 'admin')->whereKeyNot($user->id)->get(), new ExpenseClaimNotification($claim->load('user'), 'submitted'));

        return $claim;
    }

    /** Cancela un gasto propio pendiente. Repetirlo sobre uno ya cancelado no es un error. */
    public function cancel(ExpenseClaim $claim): ExpenseClaim
    {
        return DB::transaction(function () use ($claim): ExpenseClaim {
            $locked = ExpenseClaim::lockForUpdate()->findOrFail($claim->id);
            if ($locked->status !== 'cancelled') {
                $this->assertPending($locked);
                $locked->update(['status' => 'cancelled', 'active_receipt_hash' => null]);
            }

            return $locked;
        });
    }

    /**
     * @param  array<string, mixed>  $data  Datos del gasto ya validados
     * @param  array<int, array<string, mixed>>  $taxLines
     */
    public function approve(ExpenseClaim $claim, array $data, array $taxLines, User $reviewer, bool $confirmOtherYear): Expense
    {
        $disk = Storage::disk(config('filesystems.private'));
        $copy = null;
        try {
            $expense = DB::transaction(function () use ($claim, $data, $taxLines, $reviewer, $confirmOtherYear, $disk, &$copy): Expense {
                $locked = ExpenseClaim::lockForUpdate()->findOrFail($claim->id);
                $this->assertPending($locked);
                // Copia propia: borrar el adjunto del gasto no debe dejar sin ticket a la comunicación.
                $copy = 'expenses/'.Str::uuid().'/'.basename($locked->receipt_path);
                if (! $disk->copy($locked->receipt_path, $copy)) {
                    throw ValidationException::withMessages(['receipt' => __('The expense document could not be stored. Please try again.')]);
                }
                $expense = $this->intake->registerExpense($data, $taxLines, [[
                    'original_name' => $locked->receipt_name, 'path' => $copy,
                    'mime_type' => $locked->receipt_mime_type, 'size' => $locked->receipt_size,
                ]], $reviewer->id, 'expense_claim', true, $confirmOtherYear);
                $locked->update(['status' => 'approved', 'expense_id' => $expense->id, 'reviewed_by' => $reviewer->id, 'reviewed_at' => now()]);

                return $expense;
            });
        } catch (Throwable $exception) {
            if ($copy) {
                $disk->delete($copy);
            }
            throw $exception;
        }
        $this->notifyOwner($claim, $reviewer, 'approved');

        return $expense;
    }

    public function reject(ExpenseClaim $claim, string $reason, User $reviewer): void
    {
        DB::transaction(function () use ($claim, $reason, $reviewer): void {
            $locked = ExpenseClaim::lockForUpdate()->findOrFail($claim->id);
            $this->assertPending($locked);
            $locked->update(['status' => 'rejected', 'decision_notes' => $reason, 'reviewed_by' => $reviewer->id, 'reviewed_at' => now(), 'active_receipt_hash' => null]);
        });
        $this->notifyOwner($claim, $reviewer, 'rejected');
    }

    public function markReimbursed(ExpenseClaim $claim, User $reviewer): void
    {
        $changed = DB::transaction(function () use ($claim): bool {
            $locked = ExpenseClaim::lockForUpdate()->findOrFail($claim->id);
            abort_unless($locked->status === 'approved' && $locked->paid_with === 'own_money', 422, __('Only approved expenses paid by the employee can be reimbursed.'));
            if ($locked->reimbursed_at) {
                return false;
            }

            return $locked->update(['reimbursed_at' => now()]);
        });
        if ($changed) {
            $this->notifyOwner($claim, $reviewer, 'reimbursed');
        }
    }

    private function assertPending(ExpenseClaim $claim): void
    {
        abort_unless($claim->status === 'pending', 422, __('This expense has already been reviewed or cancelled.'));
    }

    private function notifyOwner(ExpenseClaim $claim, User $reviewer, string $event): void
    {
        $claim->refresh()->load('user');
        if ($claim->user && $claim->user_id !== $reviewer->id) {
            $claim->user->notify(new ExpenseClaimNotification($claim, $event));
        }
    }
}
