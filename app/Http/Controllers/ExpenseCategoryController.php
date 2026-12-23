<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ExpenseCategory;
use App\Models\LedgerAccount;
use App\Services\Accounting\AccountingAccountPolicy;
use App\Services\Accounting\GroupingAccounts;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Expense categories of the company, each with the ledger account its new expenses propose. */
class ExpenseCategoryController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $this->save($request, new ExpenseCategory);

        return back()->with('toast', ['type' => 'success', 'message' => __('Expense category created.')]);
    }

    public function update(Request $request, ExpenseCategory $category): RedirectResponse
    {
        $this->save($request, $category);

        return back()->with('toast', ['type' => 'success', 'message' => __('Expense category updated.')]);
    }

    private function save(Request $request, ExpenseCategory $category): void
    {
        $creating = ! $category->exists;
        $data = $request->validate([
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:255', $this->uniqueName($category)],
            'is_active' => ['sometimes', 'boolean'],
            // Either an existing account or a new subaccount below a chart account.
            'expense_account_code' => [$creating ? 'required_without:parent_code' : 'sometimes', 'nullable', 'string', 'max:20',
                // A capitalized expense keeps its asset account when only the name changes.
                Rule::when($creating || $request->input('expense_account_code') !== $category->expense_account_code, [Rule::exists('ledger_accounts', 'code')->where('type', 'expense')->where('is_postable', true)->where('is_active', true)])],
            'parent_code' => ['nullable', 'string', Rule::exists('ledger_accounts', 'code')->where('type', 'expense')->where('is_active', true)],
            'account_name' => ['nullable', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($request, $category, $creating, $data) {
            if (! $creating) {
                $category = ExpenseCategory::whereKey($category->id)->lockForUpdate()->firstOrFail();
            }
            $before = $category->getAttributes();
            $category->fill(collect($data)->only(['name', 'is_active'])->all());
            if (filled($data['parent_code'] ?? null)) {
                $category->expense_account_code = $this->openSubaccount($request, $data['parent_code'], ($data['account_name'] ?? null) ?: $category->name)->code;
            } elseif (filled($data['expense_account_code'] ?? null) && $data['expense_account_code'] !== $category->expense_account_code) {
                $category->expense_account_code = app(AccountingAccountPolicy::class)->valid($data['expense_account_code'], 'expense')->code;
            }
            if ($creating) {
                $category->code = $this->newCode($category->name);
                $category->is_active ??= true;
            }
            if (! $category->isDirty()) {
                return;
            }
            $category->save();
            $this->audit($request, $creating ? 'expense_category_created' : 'expense_category_updated', $category, $creating ? null : $before);
        });
    }

    private function openSubaccount(Request $request, string $parentCode, string $name): LedgerAccount
    {
        Gate::authorize('manage-ledger-accounts');
        $parent = LedgerAccount::where('code', $parentCode)->lockForUpdate()->firstOrFail();
        $code = str_starts_with($parent->code, '6') ? GroupingAccounts::nextSubaccount($parent->code) : null;
        if (! $code) {
            throw ValidationException::withMessages(['parent_code' => __('This account cannot hold a new subaccount. Choose another one.')]);
        }
        $account = LedgerAccount::create(['code' => $code, 'name' => $name, 'type' => 'expense', 'parent_code' => $parent->code, 'level' => strlen($code), 'is_postable' => true, 'is_active' => true, 'source' => 'custom']);
        $this->audit($request, 'ledger_account_created', $account, null);

        return $account;
    }

    private function uniqueName(ExpenseCategory $category): Closure
    {
        // Spreadsheet imports find the category by its name, ignoring case.
        return function (string $attribute, mixed $value, Closure $fail) use ($category) {
            $name = mb_strtolower(trim((string) $value));
            if (ExpenseCategory::when($category->exists, fn ($q) => $q->whereKeyNot($category->id))->pluck('name')->contains(fn ($other) => mb_strtolower(trim($other)) === $name)) {
                $fail(__('Another expense category already has this name.'));
            }
        };
    }

    private function newCode(string $name): string
    {
        $base = Str::limit('own_'.(Str::slug($name, '_') ?: 'category'), 26, '');
        for ($code = $base, $n = 2; ExpenseCategory::where('code', $code)->exists(); $n++) {
            $code = $base.'_'.$n;
        }

        return $code;
    }

    private function audit(Request $request, string $event, ExpenseCategory|LedgerAccount $model, ?array $before): void
    {
        AuditLog::create(['user_id' => $request->user()->id, 'event' => $event, 'auditable_type' => $model->getMorphClass(), 'auditable_id' => $model->id, 'old_values' => $before, 'new_values' => $model->getAttributes()]);
    }
}
