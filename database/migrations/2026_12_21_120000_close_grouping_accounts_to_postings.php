<?php

use App\Models\LedgerAccount;
use App\Services\Accounting\GroupingAccounts;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /** Accounts with subaccounts stop accepting postings; posted lines and balances are not touched. */
    public function up(): void
    {
        LedgerAccount::whereNull('parent_code')->whereRaw('length(code) > 3')->get()->each(function (LedgerAccount $account) {
            $account->forceFill(['parent_code' => GroupingAccounts::parentOf($account->code)])->saveQuietly();
        });
        $grouping = app(GroupingAccounts::class);
        LedgerAccount::whereIn('code', LedgerAccount::whereNotNull('parent_code')->select('parent_code'))
            ->orderBy('code')->get()->each(fn (LedgerAccount $account) => $grouping->close($account));
    }

    public function down(): void
    {
        LedgerAccount::whereIn('code', LedgerAccount::whereNotNull('parent_code')->select('parent_code'))
            ->whereRaw('length(code) >= 3')->update(['is_postable' => true]);
    }
};
