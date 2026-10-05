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
        // Fixed asset creditors (523) are assigned explicitly; never provisioned here.
        $code = $supplier->fixed_asset_payable_account_code ?? null;
        if ($code) {
            $account = LedgerAccount::where('code', $code)->first();
            if (! $account?->is_active || ! $account->is_postable || AccountingAccountPolicy::nature($account) !== 'liability' || ! str_starts_with($code, '523')) {
                throw ValidationException::withMessages(['accounting' => __('Review the supplier accounting account before continuing.')]);
            }
        }
    }
}
