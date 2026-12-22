<?php

namespace App\Observers;

use App\Models\Person;
use App\Models\Supplier;
use App\Services\Accounting\AccountingAccountPolicy;
use App\Services\Accounting\SupplierLedgerAccountManager;
use App\Services\Accounting\ThirdPartyAccounts;

class PartyLedgerObserver
{
    public function saved(Person|Supplier $party): void
    {
        $this->number($party);

        if ($party instanceof Supplier) {
            if ($party->wasChanged(['payable_account_code', 'service_payable_account_code'])) {
                app(SupplierLedgerAccountManager::class)->sync($party);
            }

            return;
        }
        if ($party instanceof Person && $party->category === 'staff') {
            // Employee assignments are reviewed from the accounting panel too.

            return;
        }
        if ($party instanceof Person && $party->category !== 'customer') {
            return;
        }
        // Besides the numbered subaccounts above, saving identity data never renames or
        // reactivates a ledger account.
        if ($party->receivable_account_code && $party->wasChanged('receivable_account_code')) {
            app(AccountingAccountPolicy::class)->valid($party->receivable_account_code, 'receivable');
        }
    }

    /**
     * A customer or supplier gets its number and subaccounts when it is created (or becomes a
     * customer). Legacy parties that already have accounts and no number are left to the
     * normalisation command; a changed number moves future postings to the new subaccounts.
     */
    private function number(Person|Supplier $party): void
    {
        $kind = ThirdPartyAccounts::kind($party);
        if (! $kind) {
            return;
        }
        $fields = array_keys(ThirdPartyAccounts::ACCOUNTS[$kind]);
        $accounts = app(ThirdPartyAccounts::class);
        if ($party->wasChanged('account_number') && $party->getOriginal('account_number') !== null && $party->account_number !== null) {
            $accounts->provision($party, (int) $party->account_number, replace: true);

            return;
        }
        // Accounts chosen by hand that follow another free number: the number follows them.
        if ($party->account_number !== null && $party->wasChanged($fields) && ($number = $accounts->numberOfAccounts($party))
            && $number !== (int) $party->account_number && $accounts->available($kind, $number, $party->id)) {
            $party->forceFill(['account_number' => $number])->saveQuietly();

            return;
        }
        $hasAccounts = collect($fields)->contains(fn ($field) => filled($party->$field));
        if ($party->account_number === null && $hasAccounts) {
            return;
        }
        if ($party->account_number === null || collect($fields)->contains(fn ($field) => blank($party->$field))) {
            $accounts->provision($party, $party->account_number !== null ? (int) $party->account_number : null);
        }
    }
}
