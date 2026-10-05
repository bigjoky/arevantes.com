<?php

namespace App\Services\Accounting;

use App\Models\AccountingPeriod;
use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\FiscalEntity;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\TaxReturn;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Explicit, reviewed reclassification only; no historical journal is rewritten. */
class HistoricalCreditorCorrection
{
    public function preview(int $expenseId, int $supplierId, string $accountCode): array
    {
        $expense = Expense::with(['category', 'supplier', 'taxLines'])->findOrFail($expenseId);
        $supplier = Supplier::findOrFail($supplierId);
        $account = LedgerAccount::where('code', $accountCode)->first();
        $entries = JournalEntry::whereMorphedTo('source', $expense)->with('lines.account')->orderBy('id')->get();
        $payments = SupplierPayment::withoutGlobalScopes()->where('expense_id', $expenseId)->orderBy('id')->get();
        $date = $expense->expense_date;
        $years = FiscalYear::whereDate('starts_on', '<=', $date)->whereDate('ends_on', '>=', $date)->get();
        $period = AccountingPeriod::where('year', $date->year)->where('month', $date->month)->first();
        $returns = TaxReturn::whereIn('status', ['prepared', 'filed'])->whereDate('period_from', '<=', $date)->whereDate('period_to', '>=', $date)->orderBy('id')->get();
        $blockers = [];
        if ($expense->type !== 'invoice' || $expense->currency_code !== 'EUR') {
            $blockers[] = 'invoice_eur_required';
        }
        if (! filled($expense->issuer_tax_id) || ! filled($expense->issuer_legal_name)
            || FiscalEntity::taxKey($expense->issuer_tax_id ?? '') !== FiscalEntity::taxKey($supplier->tax_id ?? '')
            || ($expense->issuer_country ?: 'ES') !== ($supplier->country ?: 'ES')) {
            $blockers[] = 'supplier_identity_mismatch';
        }
        if (! $supplier->is_active) {
            $blockers[] = 'inactive_supplier';
        }
        if (Supplier::where('country', $supplier->country ?: 'ES')
            ->whereRaw("upper(replace(replace(replace(tax_id, ' ', ''), '-', ''), '.', '')) = ?", [FiscalEntity::taxKey($supplier->tax_id ?? '')])->limit(2)->get(['id'])->count() > 1) {
            $blockers[] = 'ambiguous_supplier_identity';
        }
        if ($expense->creditor_account_code || ($expense->supplier_id && $expense->supplier_id !== $supplier->id)) {
            $blockers[] = 'already_assigned_or_different_supplier';
        }
        if ($payments->isNotEmpty() || (float) $expense->paid_amount !== 0.0 || $expense->status === 'paid') {
            $blockers[] = 'payment_history_requires_separate_review';
        }
        if ($years->count() !== 1 || $years->first()?->status !== 'open' || $period?->status === 'closed') {
            $blockers[] = 'closed_or_missing_period';
        }
        if ($returns->isNotEmpty()) {
            $blockers[] = 'protected_tax_return';
        }
        $root = $accountCode === $supplier->payable_account_code ? '400' : ($accountCode === $supplier->service_payable_account_code ? '410' : null);
        if (! $root || in_array($accountCode, ['400', '410'], true) || ! str_starts_with($accountCode, $root) || ! $account?->is_active || ! $account?->is_postable || $account?->type !== 'liability') {
            $blockers[] = 'invalid_supplier_account';
        }
        if (Supplier::where('id', '!=', $supplierId)->where(fn ($query) => $query->where('payable_account_code', $accountCode)->orWhere('service_payable_account_code', $accountCode))->exists()) {
            $blockers[] = 'supplier_account_shared_with_other_identity';
        }
        $oldCode = $expense->supplier?->payable_account_code ?: '410';
        $oldAccount = LedgerAccount::where('code', $oldCode)->first();
        if (! in_array($oldCode, ['400', '410'], true) || ! $oldAccount?->is_active || ! $oldAccount?->is_postable) {
            $blockers[] = 'non_generic_or_unavailable_original_account';
        }
        $actual = [];
        foreach ($entries as $entry) {
            if ($entry->status !== 'posted') {
                $blockers[] = 'unposted_source_entry';
            }
            foreach ($entry->lines as $line) {
                $code = $line->account?->code ?? 'missing';
                $actual[$code] = ($actual[$code] ?? 0) + $this->cents($line->debit) - $this->cents($line->credit);
            }
        }
        $expected = [];
        foreach (app(AccountingSynchronizer::class)->expenseLines($expense) as [$code, $debit, $credit]) {
            $expected[$code] = ($expected[$code] ?? 0) + $this->cents($debit) - $this->cents($credit);
        }
        $actual = array_filter($actual);
        $expected = array_filter($expected);
        ksort($actual);
        ksort($expected);
        if (! $entries->contains(fn ($entry) => $entry->event === 'document' && $entry->status === 'posted') || $actual !== $expected || array_sum($expected) !== 0) {
            $blockers[] = 'document_ledger_mismatch';
        }
        $amount = $this->cents($expense->amount);
        if ($amount <= 0 || ($actual[$oldCode] ?? 0) !== -$amount) {
            $blockers[] = 'invalid_creditor_amount';
        }
        $revision = hash('sha256', json_encode([$expense->toArray(), $supplier->toArray(), $account?->toArray(), $oldAccount?->toArray(),
            $entries->toArray(), $payments->toArray(), $years->toArray(), $period?->toArray(), $returns->toArray()], JSON_THROW_ON_ERROR));

        return ['read_only' => true, 'expense_id' => $expenseId, 'number' => $expense->number,
            'supplier_id' => $supplierId, 'from_account' => $oldCode, 'to_account' => $accountCode,
            'entry_date' => $date->toDateString(), 'amount_cents' => $amount, 'revision' => $revision,
            'blockers' => array_values(array_unique($blockers)), 'eligible_for_reviewed_correction' => $blockers === [],
            'original_entry_ids' => $entries->pluck('id')->all(),
            'proposed_lines' => $blockers === [] ? [
                ['account_code' => $oldCode, 'debit' => $amount / 100, 'credit' => 0],
                ['account_code' => $accountCode, 'debit' => 0, 'credit' => $amount / 100],
            ] : []];
    }

    public function apply(int $expenseId, int $supplierId, string $accountCode, string $revision, string $reason, User $actor): JournalEntry
    {
        abort_unless($actor->hasRole('admin') && $actor->can('manage-catalog'), 403);
        if (mb_strlen(trim($reason)) < 10) {
            throw ValidationException::withMessages(['correction_reason' => __('Explain the creditor correction with at least 10 characters.')]);
        }

        return DB::transaction(function () use ($expenseId, $supplierId, $accountCode, $revision, $reason, $actor) {
            $expense = Expense::lockForUpdate()->findOrFail($expenseId);
            // VAT posting locks the return before the year: use the same order.
            TaxReturn::whereDate('period_from', '<=', $expense->expense_date)->whereDate('period_to', '>=', $expense->expense_date)->orderBy('id')->lockForUpdate()->get();
            FiscalYear::whereDate('starts_on', '<=', $expense->expense_date)->whereDate('ends_on', '>=', $expense->expense_date)->orderBy('id')->lockForUpdate()->get();
            Supplier::whereKey($supplierId)->lockForUpdate()->firstOrFail();
            LedgerAccount::whereIn('code', [$accountCode, $expense->supplier?->payable_account_code ?: '410'])->orderBy('id')->lockForUpdate()->get();
            $plan = $this->preview($expenseId, $supplierId, $accountCode);
            if (! hash_equals($plan['revision'], $revision) || ! $plan['eligible_for_reviewed_correction']) {
                throw ValidationException::withMessages(['correction_reason' => __('The creditor correction is blocked or its evidence has changed. Generate a new preview.')]);
            }
            $before = $expense->getAttributes();
            $entry = app(JournalPoster::class)->post($plan['entry_date'], $expense->number.' — creditor correction',
                $plan['proposed_lines'], $actor->id, 'creditor_correction', $expense, 'creditor_reclassification');
            $expense->update(['supplier_id' => $supplierId, 'creditor_account_code' => $accountCode]);
            AuditLog::create(['user_id' => $actor->id, 'event' => 'historical_creditor_corrected',
                'auditable_type' => $expense->getMorphClass(), 'auditable_id' => $expense->id,
                'old_values' => $before, 'new_values' => ['supplier_id' => $supplierId, 'creditor_account_code' => $accountCode,
                    'correction_reason' => trim($reason), 'journal_entry_id' => $entry->id, 'reviewed_plan' => $plan]]);

            return $entry;
        });
    }

    private function cents(mixed $value): int
    {
        return (int) round((float) $value * 100);
    }
}
