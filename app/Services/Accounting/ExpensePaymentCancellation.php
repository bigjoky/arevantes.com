<?php

namespace App\Services\Accounting;

use App\Models\AuditLog;
use App\Models\BankCardMovement;
use App\Models\Expense;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Models\SupplierPayment;
use App\Models\TaxReturn;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ExpensePaymentCancellation
{
    public function __construct(private AccountingPeriodManager $periods, private JournalPoster $poster) {}

    public function cancel(Expense $expense, SupplierPayment $payment, User $user, string $reason, array $context = []): void
    {
        abort_unless($user->hasRole('admin') && $user->can('manage-purchase-payments'), 403);
        abort_unless($payment->expense_id === $expense->id && ! $payment->purchase_document_id, 404);

        DB::transaction(function () use ($expense, $payment, $user, $reason, $context): void {
            $expense = Expense::lockForUpdate()->findOrFail($expense->id);
            $payment = SupplierPayment::lockForUpdate()->findOrFail($payment->id);
            if ($payment->reconciliation()->exists() || $payment->origin_bank_transaction_id) {
                throw ValidationException::withMessages(['reason' => __('Undo the bank reconciliation before cancelling this payment.')]);
            }
            if (BankCardMovement::where('supplier_payment_id', $payment->id)->exists()) {
                throw ValidationException::withMessages(['reason' => __('Deshaz antes el vínculo de este pago con el extracto de la tarjeta.')]);
            }
            $date = $payment->paid_at->toDateString();
            $protected = TaxReturn::whereIn('status', ['prepared', 'filed'])
                ->where(function ($query) use ($date, $expense) {
                    foreach ([$date, $expense->expense_date->toDateString()] as $day) {
                        $query->orWhere(fn ($period) => $period->whereDate('period_from', '<=', $day)->whereDate('period_to', '>=', $day));
                    }
                })->lockForUpdate()->exists();
            if ($protected) {
                throw ValidationException::withMessages(['reason' => __('A prepared or filed tax return protects this payment. Review it with your accountant.')]);
            }
            $year = FiscalYear::whereDate('starts_on', '<=', $date)->whereDate('ends_on', '>=', $date)->lockForUpdate()->first();
            if (! $year || $year->status !== 'open') {
                throw ValidationException::withMessages(['reason' => __('The payment belongs to a closed or unavailable fiscal year.')]);
            }
            $this->periods->assertOpen($date);
            $before = $payment->only(['id', 'expense_id', 'paid_at', 'amount', 'method', 'funding_source_type', 'funding_source_id', 'ledger_account_id', 'reference']);
            $entry = $payment->accountingEntry()->with('lines.account')->lockForUpdate()->first();
            $reversal = null;
            $correction = null;
            if ($entry) {
                $lines = $entry->lines->map(fn ($line) => ['account_code' => $line->account->code, 'debit' => $line->credit, 'credit' => $line->debit])->all();
                $correction = JournalEntry::whereMorphedTo('source', $payment)->where('event', 'creditor_reclassification')->with('lines.account')->first();
                if ($correction) {
                    $net = [];
                    foreach ([$entry, $correction] as $movement) {
                        foreach ($movement->lines as $line) {
                            $code = $line->account->code;
                            $net[$code] = ($net[$code] ?? 0) + (int) round((float) $line->debit * 100) - (int) round((float) $line->credit * 100);
                        }
                    }
                    $net = array_filter($net);
                    ksort($net);
                    $amount = (int) round((float) $payment->amount * 100);
                    $funding = $payment->ledgerAccount?->code ?: ($payment->method === 'cash' ? '570' : '572');
                    $expected = [$expense->creditor_account_code => $amount, $funding => -$amount];
                    $expected = app(GroupingAccounts::class)->comparable($expected);
                    $comparable = app(GroupingAccounts::class)->comparable($net);
                    ksort($expected);
                    ksort($comparable);
                    if ($entry->status !== 'posted' || $correction->status !== 'posted' || $comparable !== $expected) {
                        throw ValidationException::withMessages(['reason' => __('The reclassified payment accounting does not match its document. Review it before cancelling.')]);
                    }
                    // Reverse the current payment position, not the former generic creditor.
                    $lines = collect($net)->map(fn ($value, $code) => ['account_code' => (string) $code,
                        'debit' => $value < 0 ? -$value / 100 : 0, 'credit' => $value > 0 ? $value / 100 : 0])->values()->all();
                }
                $reversal = $this->poster->post($date, __('Reversal of :entry', ['entry' => $entry->number]),
                    $lines,
                    $user->id, 'reversal', $payment, 'payment_voided', $entry);
            }
            $payment->forceFill(['voided_at' => now(), 'voided_by' => $user->id, 'void_reason' => $reason, 'reversal_entry_id' => $reversal?->id])->save();
            $paid = round((float) $expense->payments()->sum('amount'), 2);
            $expense->update(['paid_amount' => $paid, 'status' => $paid >= (float) $expense->amount ? 'paid' : ($paid > 0 ? 'partial' : ($expense->due_date?->isPast() ? 'overdue' : 'pending'))]);
            AuditLog::create([
                ...$context, 'user_id' => $user->id, 'event' => 'expense_payment_voided',
                'auditable_type' => $expense->getMorphClass(), 'auditable_id' => $expense->id,
                'old_values' => $before,
                'new_values' => [...$before, 'voided_at' => $payment->voided_at->toIso8601String(), 'reason' => $reason, 'reversal_entry_id' => $reversal?->id, 'creditor_correction_entry_id' => $correction?->id ?? null, 'paid_amount' => $paid],
            ]);
        });
    }
}
