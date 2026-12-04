<?php

namespace App\Services\Accounting;

use App\Models\Expense;
use App\Models\FiscalEntity;
use App\Models\JournalLine;
use App\Models\Supplier;

/** Read-only evidence, never an instruction to rewrite a posted entry. */
class HistoricalCreditorAudit
{
    public function make(): array
    {
        $suppliers = Supplier::get()->groupBy(fn ($supplier) => ($supplier->country ?: 'ES').':'.FiscalEntity::taxKey($supplier->tax_id ?? ''));
        $rows = [];
        foreach (Expense::with('supplier')->orderBy('id')->lazyById(200) as $expense) {
            $key = FiscalEntity::taxKey($expense->issuer_tax_id ?? '');
            $matches = $key === '' ? collect() : $suppliers->get(($expense->issuer_country ?: 'ES').':'.$key, collect());
            $issues = [];
            if (! $expense->supplier_id) {
                $issues[] = 'missing_supplier';
            } elseif (! $expense->supplier || FiscalEntity::taxKey($expense->supplier->tax_id ?? '') !== $key
                || ($expense->supplier->country ?: 'ES') !== ($expense->issuer_country ?: 'ES')) {
                $issues[] = 'supplier_identity_mismatch';
            }
            if (! $expense->creditor_account_code) {
                $issues[] = 'unfrozen_creditor_account';
            }
            if ($expense->currency_code !== 'EUR') {
                $issues[] = 'currency_review';
            }
            if ($matches->count() > 1) {
                $issues[] = 'ambiguous_identity';
            }
            if ($issues === []) {
                continue;
            }
            $rows[] = ['expense_id' => $expense->id, 'number' => $expense->number,
                'supplier_id' => $expense->supplier_id, 'matching_supplier_ids' => $matches->pluck('id')->all(),
                'creditor_account_code' => $expense->creditor_account_code, 'issues' => $issues];
        }

        // Full posted ledger, including reversals: gross movements are not outstanding invoices.
        $balances = JournalLine::query()->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->join('ledger_accounts', 'ledger_accounts.id', '=', 'journal_lines.ledger_account_id')
            ->where('journal_entries.status', 'posted')
            ->where(fn ($query) => $query->where('ledger_accounts.code', 'like', '400%')->orWhere('ledger_accounts.code', 'like', '410%'))
            ->groupBy('ledger_accounts.code')->orderBy('ledger_accounts.code')
            ->selectRaw('ledger_accounts.code, SUM(journal_lines.debit) as debit_total, SUM(journal_lines.credit) as credit_total')->get()
            ->map(fn ($row) => ['account_code' => $row->code, 'debit_cents' => (int) round((float) $row->debit_total * 100),
                'credit_cents' => (int) round((float) $row->credit_total * 100),
                'credit_balance_cents' => (int) round((float) $row->credit_total * 100) - (int) round((float) $row->debit_total * 100)])->all();

        return ['read_only' => true, 'compliance_certified' => false, 'expenses_requiring_review' => count($rows),
            'expenses' => $rows, 'posted_creditor_balances' => $balances];
    }
}
