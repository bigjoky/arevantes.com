<?php

namespace App\Http\Controllers;

use App\Models\ExpenseCategory;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Models\TaxRate;
use App\Services\Accounting\AccountingAccountPolicy;
use App\Services\Accounting\AccountingPeriodManager;
use App\Services\Accounting\AccountingSynchronizer;
use App\Services\Accounting\AccountingWorkspace;
use App\Services\Accounting\FiscalYearClosing;
use App\Services\Accounting\JournalPoster;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Response;

class AccountingController extends Controller
{
    /** One accounting screen: legacy URLs land on the destination that now owns each task. */
    public function index(Request $request): Response|RedirectResponse
    {
        if ($request->filled('entry')) {
            $request->validate(['entry' => 'required|integer|min:1']);

            return app(AccountingWorkspaceController::class)->show($request, JournalEntry::findOrFail($request->integer('entry')), app(AccountingWorkspace::class));
        }
        if ($request->input('view') === 'mappings') {
            return redirect('/accounting/control?tab=mappings');
        }
        if ($request->input('area') === 'management') {
            return redirect('/accounting?'.http_build_query(array_filter(['area' => 'overview', 'year' => $request->integer('year') ?: null, 'month' => $request->integer('month') ?: null])).'#cierre-mensual');
        }
        if ($request->input('view') === 'parties') {
            $request->merge(['area' => 'reports']);
        }

        return app(AccountingWorkspaceController::class)->index($request, app(AccountingWorkspace::class));
    }

    public function sync(Request $request, AccountingSynchronizer $synchronizer): RedirectResponse
    {
        $created = $synchronizer->sync($request->user()->id);

        return back()->with('toast', ['type' => 'success', 'message' => __(':count accounting entries generated.', ['count' => $created])]);
    }

    public function store(Request $request, JournalPoster $poster): RedirectResponse
    {
        $data = $request->validate([
            'entry_date' => ['required', 'date'], 'description' => ['required', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:2', 'max:50'],
            'lines.*.account_code' => ['required', 'string', 'exists:ledger_accounts,code'],
            'lines.*.description' => ['nullable', 'string', 'max:255'],
            'lines.*.debit' => ['required', 'numeric', 'min:0'], 'lines.*.credit' => ['required', 'numeric', 'min:0'],
        ]);
        $poster->post($data['entry_date'], $data['description'], $data['lines'], $request->user()->id);

        return back()->with('toast', ['type' => 'success', 'message' => __('Manual journal entry posted.')]);
    }

    public function reverse(Request $request, JournalEntry $entry, JournalPoster $poster): RedirectResponse
    {
        $data = $request->validate(['entry_date' => ['required', 'date'], 'description' => ['nullable', 'string', 'max:255']]);
        abort_unless($entry->status === 'posted', 422, __('Only posted entries can be reversed.'));
        if ($entry->source_type || $entry->entry_kind !== 'manual') {
            throw ValidationException::withMessages(['entry' => __('Use the original business workflow to reverse an automatic or linked entry.')]);
        }
        $entry->load('lines.account:id,code');
        $lines = $entry->lines->map(fn ($line) => ['account_code' => $line->account->code, 'description' => $line->description, 'debit' => $line->credit, 'credit' => $line->debit])->all();
        $poster->post($data['entry_date'], $data['description'] ?? __('Reversal of :entry', ['entry' => $entry->number]), $lines, $request->user()->id, 'reversal', null, 'reversal', $entry);

        return back()->with('toast', ['type' => 'success', 'message' => __('Reversal entry posted.')]);
    }

    public function close(Request $request, FiscalYear $fiscalYear, FiscalYearClosing $closing): RedirectResponse
    {
        $request->validate(['confirmation' => ['required', Rule::in([(string) $fiscalYear->year])]]);
        $closing->close($fiscalYear, $request->user()->id);

        return back()->with('toast', ['type' => 'success', 'message' => __('Fiscal year closed with its closing entry.')]);
    }

    public function opening(Request $request, FiscalYear $fiscalYear, FiscalYearClosing $closing): RedirectResponse
    {
        $closing->openNext($fiscalYear, $request->user()->id);

        return back()->with('toast', ['type' => 'success', 'message' => __('Opening entry generated.')]);
    }

    public function closePeriod(Request $request, int $year, int $month, AccountingPeriodManager $periods): RedirectResponse
    {
        abort_unless($year >= 2020 && $year <= 2100 && $month >= 1 && $month <= 12, 404);
        $data = $request->validate([
            'confirmation' => ['required', Rule::in([sprintf('%04d-%02d', $year, $month)])],
            'bank_reconciled' => ['accepted'],
            'receivables_reviewed' => ['accepted'],
            'payables_reviewed' => ['accepted'],
            'tax_reviewed' => ['accepted'],
            'closure_notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $periods->close($year, $month, $request->user()->id, [
            'bankReconciled' => (bool) $data['bank_reconciled'],
            'receivablesReviewed' => (bool) $data['receivables_reviewed'],
            'payablesReviewed' => (bool) $data['payables_reviewed'],
            'taxReviewed' => (bool) $data['tax_reviewed'],
        ], $data['closure_notes'] ?? null);

        return back()->with('toast', ['type' => 'success', 'message' => __('Accounting period closed and locked.')]);
    }

    public function reopenPeriod(Request $request, int $year, int $month, AccountingPeriodManager $periods): RedirectResponse
    {
        abort_unless($year >= 2020 && $year <= 2100 && $month >= 1 && $month <= 12, 404);
        $data = $request->validate(['reopen_reason' => ['required', 'string', 'min:5', 'max:2000']]);
        $periods->reopen($year, $month, $request->user()->id, $data['reopen_reason']);

        return back()->with('toast', ['type' => 'success', 'message' => __('Accounting period reopened.')]);
    }

    public function updateExpenseCategory(Request $request, ExpenseCategory $category): RedirectResponse
    {
        $data = $request->validate(['expense_account_code' => ['required', Rule::exists('ledger_accounts', 'code')->where(fn ($query) => $query->where('type', 'expense')->where('is_postable', true)->where('is_active', true))]]);
        app(AccountingAccountPolicy::class)->valid($data['expense_account_code'], 'expense');
        $category->update($data);

        return back()->with('toast', ['type' => 'success', 'message' => __('Expense accounting mapping updated.')]);
    }

    public function updateTaxRate(Request $request, TaxRate $taxRate): RedirectResponse
    {
        $data = $request->validate(['output_account_code' => ['required', Rule::exists('ledger_accounts', 'code')->where(fn ($query) => $query->where('is_postable', true)->where('is_active', true))], 'input_account_code' => ['required', Rule::exists('ledger_accounts', 'code')->where(fn ($query) => $query->where('is_postable', true)->where('is_active', true))]]);
        app(AccountingAccountPolicy::class)->valid($data['output_account_code'], 'output_vat');
        app(AccountingAccountPolicy::class)->valid($data['input_account_code'], 'input_vat');
        $taxRate->update($data);

        return back()->with('toast', ['type' => 'success', 'message' => __('VAT accounting mapping updated.')]);
    }
}
