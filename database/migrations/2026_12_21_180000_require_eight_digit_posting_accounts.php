<?php

use App\Models\LedgerAccount;
use App\Services\Accounting\GroupingAccounts;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Only 8-digit accounts accept postings. Every lowest-level account of the chart gets its
     * 8-digit account; posted lines and balances are not touched (accounting:grouping-accounts).
     */
    public function up(): void
    {
        $codes = DB::table('ledger_accounts')->pluck('code')->flip();
        $parents = DB::table('ledger_accounts')->whereNotNull('parent_code')->distinct()->pluck('parent_code')->flip();
        DB::table('ledger_accounts')->whereRaw('length(code) between 3 and 5')->orderBy('code')->get()
            ->reject(fn ($account) => $parents->has($account->code) || $codes->has(GroupingAccounts::generalCode($account->code)))
            ->map(fn ($account) => [
                'code' => GroupingAccounts::generalCode($account->code), 'name' => $account->name, 'type' => $account->type, 'parent_code' => $account->code,
                'level' => 8, 'is_postable' => true, 'is_active' => $account->is_active, 'source' => 'custom',
                'financial_category_id' => $account->financial_category_id, 'created_at' => now(), 'updated_at' => now(),
            ])->unique('code')->chunk(80)->each(fn ($rows) => DB::table('ledger_accounts')->insert($rows->values()->all()));
        $grouping = app(GroupingAccounts::class);
        LedgerAccount::whereRaw('length(code) <> 8')->where('is_postable', true)->orderBy('code')->get()
            ->each(fn (LedgerAccount $account) => $grouping->close($account));
    }

    /** The new accounts stay: they may already have postings. */
    public function down(): void
    {
        LedgerAccount::whereRaw('length(code) <> 8 and length(code) >= 3')
            ->whereNotIn('code', LedgerAccount::whereNotNull('parent_code')->whereRaw("(length(code) <> 8 or code not like '%000')")->select('parent_code'))
            ->update(['is_postable' => true]);
    }
};
