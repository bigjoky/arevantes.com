<?php

namespace App\Services\Accounting;

use App\Models\Expense;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use App\Models\Person;
use App\Models\PurchaseDocument;
use App\Models\SalesDocument;
use App\Models\Supplier;
use Illuminate\Support\Collection;

/** Ledger balance of each customer and supplier account against what is still pending, with ageing. */
class ThirdPartyBalances
{
    public function __construct(private ThirdPartyAccounts $accounts) {}

    /** @return array{customers: Collection, suppliers: Collection} */
    public function for(int $year): array
    {
        $balances = $this->balances($year);
        $sales = SalesDocument::where('type', 'invoice')->whereNotNull('person_id')->whereIn('status', ['issued', 'partial', 'overdue'])->get()->groupBy('person_id');
        $purchases = PurchaseDocument::whereIn('type', ['supplier_invoice', 'supplier_credit_note'])->whereIn('status', ['registered', 'pending', 'partial', 'overdue'])->get()->groupBy('supplier_id');
        $expenses = Expense::whereNotNull('supplier_id')->whereIn('status', ['pending', 'partial', 'overdue'])->get()->groupBy('supplier_id');
        $customers = Person::where('category', 'customer')->whereNotNull('receivable_account_code')->get()->map(function ($person) use ($sales, $balances) {
            return $this->row($person->id, $person->company_name ?: trim($person->first_name.' '.$person->last_name), $person->receivable_account_code, (float) ($balances[$person->receivable_account_code] ?? 0), $sales->get($person->id, collect()), 'customer');
        })->filter(fn ($row) => $row['outstanding'] != 0 || $row['ledgerBalance'] != 0)->values();
        $suppliers = Supplier::whereNotNull('payable_account_code')->get()->flatMap(function ($supplier) use ($purchases, $expenses, $balances) {
            $name = $supplier->trade_name ?: $supplier->legal_name;
            $documents = $purchases->get($supplier->id, collect());
            $supplierExpenses = $expenses->get($supplier->id, collect());
            // Expenses keep the code they were posted with; their balance may have moved since.
            $code = fn ($expense) => $this->accounts->settlement($expense->creditor_account_code, $supplier);
            $goods = $supplierExpenses->filter(fn ($expense) => ! $expense->creditor_account_code || $code($expense) === $supplier->payable_account_code);
            $rows = [$this->row($supplier->id, $name, $supplier->payable_account_code, (float) ($balances[$supplier->payable_account_code] ?? 0), $documents->concat($goods), 'supplier')];
            if ($supplier->service_payable_account_code) {
                $rows[] = $this->row($supplier->id, $name, $supplier->service_payable_account_code, (float) ($balances[$supplier->service_payable_account_code] ?? 0),
                    $supplierExpenses->filter(fn ($expense) => $expense->creditor_account_code && $code($expense) === $supplier->service_payable_account_code), 'supplier-services');
            }
            $assetExpenses = $supplierExpenses->filter(fn ($expense) => $expense->creditor_account_code && GroupingAccounts::generalCode($expense->creditor_account_code) === $supplier->fixed_asset_payable_account_code);
            if ($supplier->fixed_asset_payable_account_code && ($assetExpenses->isNotEmpty() || (float) ($balances[$supplier->fixed_asset_payable_account_code] ?? 0) != 0)) {
                $rows[] = $this->row($supplier->id, $name, $supplier->fixed_asset_payable_account_code, (float) ($balances[$supplier->fixed_asset_payable_account_code] ?? 0), $assetExpenses, 'supplier-assets');
            }

            return $rows;
        })->filter(fn ($row) => $row['outstanding'] != 0 || $row['ledgerBalance'] != 0)->values();

        return compact('customers', 'suppliers');
    }

    /** Natural-sign balance of every postable account for the posted entries of the year. */
    private function balances(int $year): Collection
    {
        $sums = JournalLine::query()->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_entries.status', 'posted')->whereYear('journal_entries.entry_date', $year)
            ->groupBy('journal_lines.ledger_account_id')
            ->selectRaw('journal_lines.ledger_account_id, coalesce(sum(debit), 0) debit, coalesce(sum(credit), 0) credit')
            ->get()->keyBy('ledger_account_id');

        return LedgerAccount::whereIn('id', $sums->keys())->get()->mapWithKeys(function (LedgerAccount $account) use ($sums) {
            $debit = (float) $sums[$account->id]->debit;
            $credit = (float) $sums[$account->id]->credit;
            $creditNature = in_array(AccountingAccountPolicy::nature($account), ['liability', 'equity', 'income'], true);

            return [$account->code => round($creditNature ? $credit - $debit : $debit - $credit, 2)];
        });
    }

    private function row(int $id, string $name, string $code, float $ledgerBalance, $items, string $kind): array
    {
        $buckets = ['current' => 0.0, 'days30' => 0.0, 'days60' => 0.0, 'days90' => 0.0, 'older' => 0.0];
        foreach ($items as $item) {
            $amount = round((float) $item->amount - (float) $item->paid_amount, 2);
            $days = $item->due_date ? $item->due_date->diffInDays(today(), false) : 0;
            $bucket = ! $item->due_date || $days <= 0 ? 'current' : ($days <= 30 ? 'days30' : ($days <= 60 ? 'days60' : ($days <= 90 ? 'days90' : 'older')));
            $buckets[$bucket] += $amount;
        }

        return ['id' => $id, 'kind' => $kind, 'name' => $name, 'accountCode' => $code, 'ledgerBalance' => round($ledgerBalance, 2), 'outstanding' => round(array_sum($buckets), 2), ...array_map(fn ($value) => round($value, 2), $buckets)];
    }
}
