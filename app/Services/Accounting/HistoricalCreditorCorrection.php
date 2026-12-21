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
    public function preview(int $expenseId, int $supplierId, string $accountCode, bool $capitalizing = false): array
    {
        $expense = Expense::with(['category', 'supplier', 'taxLines'])->findOrFail($expenseId);
        $supplier = Supplier::findOrFail($supplierId);
        $account = LedgerAccount::where('code', $accountCode)->first();
        $entries = JournalEntry::whereMorphedTo('source', $expense)->with('lines.account')->orderBy('id')->get();
        $payments = SupplierPayment::withoutGlobalScopes()->with('ledgerAccount')->where('expense_id', $expenseId)->orderBy('id')->get();
        $date = $expense->expense_date;
        $years = FiscalYear::whereDate('starts_on', '<=', $date)->whereDate('ends_on', '>=', $date)->get();
        $period = AccountingPeriod::where('year', $date->year)->where('month', $date->month)->first();
        $returns = TaxReturn::whereIn('status', ['prepared', 'filed'])->whereDate('period_from', '<=', $date)->whereDate('period_to', '>=', $date)->orderBy('id')->get();
        $blockers = [];
        if (! in_array($expense->type, ['invoice', 'simplified_invoice', 'receipt'], true) || $expense->currency_code !== 'EUR') {
            $blockers[] = 'identified_document_eur_required';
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
        $paidCents = $payments->whereNull('voided_at')->sum(fn ($payment) => $this->cents($payment->amount));
        if ($paidCents !== $this->cents($expense->paid_amount) || $paidCents > $this->cents($expense->amount)
            || ($expense->status === 'paid' && $paidCents !== $this->cents($expense->amount))) {
            $blockers[] = 'payment_total_mismatch';
        }
        if ($years->count() !== 1 || $years->first()?->status !== 'open' || $period?->status === 'closed') {
            $blockers[] = 'closed_or_missing_period';
        }
        if ($returns->isNotEmpty()) {
            $blockers[] = 'protected_tax_return';
        }
        $root = $accountCode === $supplier->payable_account_code ? '400' : ($accountCode === $supplier->service_payable_account_code ? '410' : null);
        if ($capitalizing && $accountCode === $supplier->fixed_asset_payable_account_code) {
            $root = '523';
        }
        if (! $root || in_array($accountCode, ['400', '410', '523'], true) || ! str_starts_with($accountCode, $root) || ! $account?->is_active || ! $account?->is_postable || $account?->type !== 'liability') {
            $blockers[] = 'invalid_supplier_account';
        }
        if (Supplier::where('id', '!=', $supplierId)->where(fn ($query) => $query->where('payable_account_code', $accountCode)->orWhere('service_payable_account_code', $accountCode)->orWhere('fixed_asset_payable_account_code', $accountCode))->exists()) {
            $blockers[] = 'supplier_account_shared_with_other_identity';
        }
        $oldCode = $expense->supplier?->payable_account_code ?: '410';
        // Without supplier the expense was posted on 410 or, once it only groups, on its general subaccount.
        $generalCode = GroupingAccounts::generalCode($oldCode);
        if ($entries->contains(fn ($entry) => $entry->lines->contains(fn ($line) => $line->account?->code === $generalCode))) {
            $oldCode = $generalCode;
        }
        $oldAccount = LedgerAccount::where('code', $oldCode)->first();
        if (! in_array($oldCode, ['400', '410', '40000000', '41000000'], true) || ! $oldAccount?->is_active) {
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
        $posted = $actual;
        $actual = array_filter(app(GroupingAccounts::class)->comparable($actual));
        $expected = array_filter(app(GroupingAccounts::class)->comparable($expected));
        ksort($actual);
        ksort($expected);
        if (! $entries->contains(fn ($entry) => $entry->event === 'document' && $entry->status === 'posted') || $actual !== $expected || array_sum($expected) !== 0) {
            $blockers[] = 'document_ledger_mismatch';
        }
        $amount = $this->cents($expense->amount);
        if ($amount <= 0 || ($posted[$oldCode] ?? 0) !== -$amount) {
            $blockers[] = 'invalid_creditor_amount';
        }
        $paymentPlans = [];
        $paymentEvidence = [];
        $paymentEntries = JournalEntry::where('source_type', (new SupplierPayment)->getMorphClass())
            ->whereIn('source_id', $payments->pluck('id'))->with('lines.account')->orderBy('id')->get()->groupBy('source_id');
        $days = $payments->toBase()->map(fn ($payment) => $payment->paid_at->toDateString())->push($date->toDateString());
        $allYears = FiscalYear::whereDate('starts_on', '<=', $days->max())->whereDate('ends_on', '>=', $days->min())->get();
        $allPeriods = AccountingPeriod::whereIn('year', $payments->map(fn ($payment) => $payment->paid_at->year))->get();
        $allReturns = TaxReturn::whereIn('status', ['prepared', 'filed'])->whereDate('period_from', '<=', $days->max())->whereDate('period_to', '>=', $days->min())->orderBy('id')->get();
        foreach ($payments as $payment) {
            $day = $payment->paid_at;
            $paymentYears = $allYears->filter(fn ($year) => $year->starts_on->lte($day) && $year->ends_on->gte($day))->values();
            $paymentPeriod = $allPeriods->first(fn ($period) => $period->year === $day->year && $period->month === $day->month);
            $paymentReturns = $allReturns->filter(fn ($return) => $return->period_from->lte($day) && $return->period_to->gte($day))->values();
            if ($day->lt($date)) {
                $blockers[] = 'payment_precedes_invoice_requires_advance_review';
            }
            $journals = $paymentEntries->get($payment->id, collect());
            $net = [];
            foreach ($journals as $journal) {
                foreach ($journal->lines as $line) {
                    $code = $line->account?->code ?? 'missing';
                    $net[$code] = ($net[$code] ?? 0) + $this->cents($line->debit) - $this->cents($line->credit);
                }
            }
            $fundingCode = $payment->ledgerAccount?->code ?: ($payment->method === 'cash' ? '570' : '572');
            $paymentAmount = $this->cents($payment->amount);
            $expectedPayment = [$oldCode => $paymentAmount, $fundingCode => -$paymentAmount];
            $net = array_filter(app(GroupingAccounts::class)->comparable($net));
            $expectedPayment = app(GroupingAccounts::class)->comparable($expectedPayment);
            ksort($net);
            ksort($expectedPayment);
            $original = $journals->firstWhere('event', 'payment');
            if ($payment->voided_at !== null) {
                $reversal = $journals->firstWhere('id', $payment->reversal_entry_id);
                $originalNet = [];
                foreach ($original?->lines ?? [] as $line) {
                    $code = $line->account?->code ?? 'missing';
                    $originalNet[$code] = ($originalNet[$code] ?? 0) + $this->cents($line->debit) - $this->cents($line->credit);
                }
                $originalNet = array_filter(app(GroupingAccounts::class)->comparable($originalNet));
                ksort($originalNet);
                if ($paymentAmount <= 0 || $payment->purchase_document_id || $journals->count() !== 2 || $net !== []
                    || ! $original || $original->status !== 'posted' || $originalNet !== $expectedPayment
                    || $original->entry_date->toDateString() !== $day->toDateString()
                    || ! $reversal || $reversal->status !== 'posted' || $reversal->event !== 'payment_voided'
                    || $reversal->reverses_entry_id !== $original->id || $reversal->entry_date->toDateString() !== $day->toDateString()) {
                    $blockers[] = 'payment_history_requires_separate_review';
                }
            } elseif ($paymentAmount <= 0 || $payment->purchase_document_id || $journals->count() !== 1
                || $journals->first()?->event !== 'payment' || $journals->first()?->status !== 'posted'
                || $journals->first()?->entry_date->toDateString() !== $day->toDateString() || $net !== $expectedPayment) {
                $blockers[] = 'payment_ledger_mismatch';
            }
            if ($paymentYears->count() !== 1 || $paymentYears->first()?->status !== 'open' || $paymentPeriod?->status === 'closed') {
                $blockers[] = 'closed_or_missing_payment_period';
            }
            if ($paymentReturns->isNotEmpty()) {
                $blockers[] = 'protected_payment_tax_return';
            }
            $paymentEvidence[] = [$journals->toArray(), $paymentYears->toArray(), $paymentPeriod?->toArray(), $paymentReturns->toArray()];
            // Cancelled payment + exact reversal is already zero; never repost it.
            if ($payment->voided_at !== null) {
                continue;
            }
            $paymentPlans[] = ['payment_id' => $payment->id, 'entry_date' => $day->toDateString(), 'amount_cents' => $paymentAmount,
                'original_entry_ids' => $journals->pluck('id')->all(), 'proposed_lines' => [
                    ['account_code' => $accountCode, 'debit' => $paymentAmount / 100, 'credit' => 0],
                    ['account_code' => $oldCode, 'debit' => 0, 'credit' => $paymentAmount / 100],
                ]];
        }
        $revision = hash('sha256', json_encode([$expense->toArray(), $supplier->toArray(), $account?->toArray(), $oldAccount?->toArray(),
            $entries->toArray(), $payments->toArray(), $years->toArray(), $period?->toArray(), $returns->toArray(), $paymentEvidence, $capitalizing], JSON_THROW_ON_ERROR));

        return ['read_only' => true, 'expense_id' => $expenseId, 'number' => $expense->number,
            'supplier_id' => $supplierId, 'from_account' => $oldCode, 'to_account' => $accountCode,
            'entry_date' => $date->toDateString(), 'amount_cents' => $amount, 'revision' => $revision,
            'blockers' => array_values(array_unique($blockers)), 'eligible_for_reviewed_correction' => $blockers === [],
            'original_entry_ids' => $entries->pluck('id')->all(),
            'paid_cents' => $paidCents, 'outstanding_cents' => $amount - $paidCents,
            'payment_corrections' => $blockers === [] ? $paymentPlans : [],
            'proposed_lines' => $blockers === [] ? [
                ['account_code' => $oldCode, 'debit' => $amount / 100, 'credit' => 0],
                ['account_code' => $accountCode, 'debit' => 0, 'credit' => $amount / 100],
            ] : []];
    }

    public function apply(int $expenseId, int $supplierId, string $accountCode, string $revision, string $reason, User $actor, bool $capitalizing = false): JournalEntry
    {
        abort_unless($actor->hasRole('admin') && $actor->can('manage-catalog'), 403);
        if (mb_strlen(trim($reason)) < 10) {
            throw ValidationException::withMessages(['correction_reason' => __('Explain the creditor correction with at least 10 characters.')]);
        }

        return DB::transaction(function () use ($expenseId, $supplierId, $accountCode, $revision, $reason, $actor, $capitalizing) {
            $expense = Expense::lockForUpdate()->findOrFail($expenseId);
            $payments = SupplierPayment::withoutGlobalScopes()->where('expense_id', $expenseId)->orderBy('id')->lockForUpdate()->get();
            $dates = $payments->toBase()->map(fn ($payment) => $payment->paid_at->toDateString())->push($expense->expense_date->toDateString())->unique()->sort()->values();
            // VAT posting locks the return before the year: use the same order.
            TaxReturn::where(function ($query) use ($dates) {
                foreach ($dates as $date) {
                    $query->orWhere(fn ($query) => $query->whereDate('period_from', '<=', $date)->whereDate('period_to', '>=', $date));
                }
            })->orderBy('id')->lockForUpdate()->get();
            FiscalYear::where(function ($query) use ($dates) {
                foreach ($dates as $date) {
                    $query->orWhere(fn ($query) => $query->whereDate('starts_on', '<=', $date)->whereDate('ends_on', '>=', $date));
                }
            })->orderBy('id')->lockForUpdate()->get();
            Supplier::whereKey($supplierId)->lockForUpdate()->firstOrFail();
            LedgerAccount::whereIn('code', [$accountCode, $expense->supplier?->payable_account_code ?: '410', '40000000', '41000000'])->orderBy('id')->lockForUpdate()->get();
            $plan = $this->preview($expenseId, $supplierId, $accountCode, $capitalizing);
            if (! hash_equals($plan['revision'], $revision) || ! $plan['eligible_for_reviewed_correction']) {
                throw ValidationException::withMessages(['correction_reason' => __('The creditor correction is blocked or its evidence has changed. Generate a new preview.')]);
            }
            abort_unless($plan['payment_corrections'] === [] || $actor->can('manage-purchase-payments'), 403);
            $before = $expense->getAttributes();
            $entry = app(JournalPoster::class)->post($plan['entry_date'], $expense->number.' — creditor correction',
                $plan['proposed_lines'], $actor->id, 'creditor_correction', $expense, 'creditor_reclassification');
            $paymentEntryIds = [];
            foreach ($plan['payment_corrections'] as $paymentPlan) {
                $paymentEntryIds[] = app(JournalPoster::class)->post($paymentPlan['entry_date'], $expense->number.' — payment creditor correction',
                    $paymentPlan['proposed_lines'], $actor->id, 'creditor_correction', $payments->firstWhere('id', $paymentPlan['payment_id']), 'creditor_reclassification')->id;
            }
            $expense->update(['supplier_id' => $supplierId, 'creditor_account_code' => $accountCode]);
            AuditLog::create(['user_id' => $actor->id, 'event' => 'historical_creditor_corrected',
                'auditable_type' => $expense->getMorphClass(), 'auditable_id' => $expense->id,
                'old_values' => $before, 'new_values' => ['supplier_id' => $supplierId, 'creditor_account_code' => $accountCode,
                    'correction_reason' => trim($reason), 'journal_entry_id' => $entry->id, 'payment_journal_entry_ids' => $paymentEntryIds, 'reviewed_plan' => $plan]]);

            return $entry;
        });
    }

    private function cents(mixed $value): int
    {
        return (int) round((float) $value * 100);
    }
}
