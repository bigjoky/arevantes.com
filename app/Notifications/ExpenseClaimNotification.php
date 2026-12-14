<?php

namespace App\Notifications;

use App\Models\ExpenseClaim;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** Avisa a los administradores de un gasto nuevo y al empleado de la decisión o del reembolso. */
class ExpenseClaimNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly ExpenseClaim $claim, private readonly string $event) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array{message: string, url: ?string, expense_claim_id: int} */
    public function toArray(object $notifiable): array
    {
        $amount = number_format((float) $this->claim->amount, 2, ',', '.').' €';

        return [
            'message' => match ($this->event) {
                'submitted' => __(':name submitted an expense of :amount.', ['name' => $this->claim->user->name, 'amount' => $amount]),
                'approved' => __('Your expense of :amount has been approved.', ['amount' => $amount]),
                'rejected' => __('Your expense of :amount has been rejected.', ['amount' => $amount]),
                'reimbursed' => __('Your expense of :amount has been reimbursed.', ['amount' => $amount]),
            },
            'url' => $this->event === 'submitted' ? route('expense-claims.show', $this->claim) : null,
            'expense_claim_id' => $this->claim->id,
        ];
    }
}
