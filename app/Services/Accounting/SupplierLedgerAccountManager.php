<?php

namespace App\Services\Accounting;

use App\Models\LedgerAccount;
use App\Models\Supplier;
use Illuminate\Validation\ValidationException;

/** Validate explicit associations without creating or silently repairing accounts. */
class SupplierLedgerAccountManager
{
    public function sync(Supplier $supplier): void
    {
        foreach (['payable_account_code' => 'supplier', 'service_payable_account_code' => 'creditor'] as $field => $role) {
            if ($supplier->$field) {
                app(AccountingAccountPolicy::class)->valid($supplier->$field, $role);
            }
        }
        if ($supplier->fixed_asset_payable_account_code) {
            $account = LedgerAccount::where('code', $supplier->fixed_asset_payable_account_code)->first();
            if (! $account || ! str_starts_with($account->code, '523') || $account->type !== 'liability' || ! $account->is_active || ! $account->is_postable) {
                throw ValidationException::withMessages(['accounting' => __('Review the supplier accounting account before continuing.')]);
            }
        }
    }
}
