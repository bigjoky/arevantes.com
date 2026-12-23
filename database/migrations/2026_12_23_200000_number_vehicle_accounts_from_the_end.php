<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Subaccounts are numbered from the last digit: 628 → 62800001, not 62810000. */
    private const CODES = ['62810000' => '62800001', '62910000' => '62900001'];

    private const REFERENCES = [
        ['accounting_template_lines', 'account_code'], ['products', 'sale_account_code'], ['products', 'purchase_account_code'],
        ['expense_categories', 'expense_account_code'], ['tax_rates', 'output_account_code'], ['tax_rates', 'input_account_code'],
    ];

    /** The account keeps its id, so its postings follow it without any journal entry. */
    public function up(): void
    {
        $this->renumber(self::CODES);
    }

    public function down(): void
    {
        $this->renumber(array_flip(self::CODES));
    }

    private function renumber(array $codes): void
    {
        DB::transaction(function () use ($codes) {
            foreach ($codes as $from => $to) {
                $account = DB::table('ledger_accounts')->where('code', (string) $from)->lockForUpdate()->first();
                if (! $account || DB::table('ledger_accounts')->where('code', (string) $to)->exists() || DB::table('ledger_accounts')->where('parent_code', (string) $from)->exists()) {
                    continue;
                }
                DB::table('ledger_accounts')->where('id', $account->id)->update(['code' => (string) $to, 'updated_at' => now()]);
                foreach (self::REFERENCES as [$table, $column]) {
                    DB::table($table)->where($column, (string) $from)->update([$column => (string) $to]);
                }
            }
        });
    }
};
