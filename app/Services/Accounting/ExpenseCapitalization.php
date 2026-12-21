<?php

namespace App\Services\Accounting;

use App\Models\AccountingFixedAsset;
use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\LedgerAccount;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** First acquisition from a reviewed legacy expense; no depreciation policy is inferred. */
class ExpenseCapitalization
{
    public function preview(int $expenseId, int $supplierId, string $assetCode): array
    {
        $expense = Expense::with(['category', 'taxLines'])->findOrFail($expenseId);
        $supplier = Supplier::findOrFail($supplierId);
        $assetCode = app(GroupingAccounts::class)->detail($assetCode);
        $assetAccount = LedgerAccount::where('code', $assetCode)->first();
        if (AccountingFixedAsset::where('expense_id', $expenseId)->exists()) {
            return ['expense_id' => $expenseId, 'supplier_id' => $supplierId, 'asset_account' => $assetCode,
                'eligible' => false, 'blockers' => ['asset_already_registered'], 'revision' => '', 'depreciation_status' => 'policy_pending'];
        }
        $creditor = app(HistoricalCreditorCorrection::class)->preview($expenseId, $supplierId, $supplier->fixed_asset_payable_account_code ?? '', true);
        $blockers = $creditor['blockers'];
        if (! $assetAccount?->is_active || ! $assetAccount?->is_postable || $assetAccount?->type !== 'asset' || ! str_starts_with($assetCode, '21')) {
            $blockers[] = 'invalid_asset_account';
        }
        if (AccountingFixedAsset::where('expense_id', $expenseId)->exists()) {
            $blockers[] = 'asset_already_registered';
        }
        if ($expense->due_date?->gt($expense->expense_date->copy()->addYear()) && (float) $expense->paid_amount < (float) $expense->amount) {
            $blockers[] = 'long_term_asset_supplier_requires_review';
        }
        $costCode = $expense->category?->expense_account_code ?: '629';
        $costLines = app(AccountingSynchronizer::class)->expenseLines($expense);
        $cost = (int) round((float) $costLines[0][1] * 100);
        if (! str_starts_with($costCode, '6') || $cost <= 0 || $cost > (int) round((float) $expense->amount * 100)) {
            $blockers[] = 'acquisition_cost_requires_review';
        }

        return ['expense_id' => $expenseId, 'supplier_id' => $supplierId, 'asset_account' => $assetCode,
            'original_cost_account' => $costCode, 'acquisition_cost_cents' => $cost, 'creditor_plan' => $creditor,
            'blockers' => $blockers, 'eligible' => $blockers === [], 'depreciation_status' => 'policy_pending',
            'revision' => hash('sha256', json_encode([$creditor['revision'], $assetAccount?->toArray(), $cost, $costCode], JSON_THROW_ON_ERROR))];
    }

    public function apply(int $expenseId, int $supplierId, string $assetCode, string $revision, string $name, string $reason, User $actor): AccountingFixedAsset
    {
        abort_unless($actor->hasRole('admin') && $actor->can('manage-catalog'), 403);
        if (trim($name) === '' || mb_strlen($name) > 255) {
            throw ValidationException::withMessages(['name' => __('A fixed asset name is required and must not exceed 255 characters.')]);
        }

        return DB::transaction(function () use ($expenseId, $supplierId, $assetCode, $revision, $name, $reason, $actor) {
            $expense = Expense::lockForUpdate()->findOrFail($expenseId);
            $assetCode = app(GroupingAccounts::class)->detail($assetCode);
            $assetAccount = LedgerAccount::where('code', $assetCode)->lockForUpdate()->firstOrFail();
            $plan = $this->preview($expenseId, $supplierId, $assetCode);
            if (! $plan['eligible'] || ! hash_equals($plan['revision'], $revision)) {
                throw ValidationException::withMessages(['capitalization' => __('The capitalization is blocked or its evidence has changed. Generate a new preview.')]);
            }
            app(HistoricalCreditorCorrection::class)->apply($expenseId, $supplierId, $plan['creditor_plan']['to_account'],
                $plan['creditor_plan']['revision'], $reason, $actor, true);
            $cost = $plan['acquisition_cost_cents'] / 100;
            $entry = app(JournalPoster::class)->post($expense->expense_date->toDateString(), $expense->number.' — capitalization', [
                ['account_code' => $assetCode, 'debit' => $cost, 'credit' => 0],
                ['account_code' => $plan['original_cost_account'], 'debit' => 0, 'credit' => $cost],
            ], $actor->id, 'asset_capitalization', $expense, 'asset_capitalization');
            $category = ExpenseCategory::where('expense_account_code', $assetCode)->where('code', 'like', 'asset_%')->first()
                ?? ExpenseCategory::firstOrCreate(['code' => 'asset_'.$assetCode], ['name' => $assetAccount->name, 'expense_account_code' => $assetCode, 'is_active' => true]);
            if ($category->expense_account_code !== $assetCode) {
                throw ValidationException::withMessages(['capitalization' => __('The capitalization is blocked or its evidence has changed. Generate a new preview.')]);
            }
            $expense->update(['expense_category_id' => $category->id]);
            $asset = AccountingFixedAsset::create(['expense_id' => $expenseId, 'supplier_id' => $supplierId, 'ledger_account_id' => $assetAccount->id,
                'journal_entry_id' => $entry->id, 'created_by' => $actor->id, 'name' => trim($name), 'acquired_on' => $expense->expense_date,
                'acquisition_cost' => $cost, 'status' => 'depreciation_policy_pending']);
            AuditLog::create(['user_id' => $actor->id, 'event' => 'expense_capitalized', 'auditable_type' => $expense->getMorphClass(), 'auditable_id' => $expenseId,
                'new_values' => ['asset_id' => $asset->id, 'journal_entry_id' => $entry->id, 'reason' => $reason, 'reviewed_plan' => $plan]]);

            return $asset;
        });
    }
}
