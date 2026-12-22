<?php

namespace App\Http\Controllers;

use App\Models\BankAccount;
use App\Models\CompanyProfile;
use App\Models\Expense;
use App\Models\ImportVatReview;
use App\Models\LedgerAccount;
use App\Models\SelfAssessedVatReview;
use App\Services\Tax\BulkFiscalReview;
use App\Services\Tax\FiscalOverview;
use App\Services\Tax\ImportVat;
use App\Services\Tax\Model303Design;
use App\Services\Tax\Model303Projection;
use App\Services\Tax\SelfAssessedVat;
use App\Services\Tax\SpecialVatEntries;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Fiscal reviews that start in the VAT screen: ordinary invoices together, and self-assessed or import VAT one by one. */
class FiscalReviewController extends Controller
{
    public function bulk(Request $request, BulkFiscalReview $reviews, Model303Projection $projection): RedirectResponse
    {
        abort_unless($request->user()->hasRole('admin'), 403);
        abort_if(CompanyProfile::count() > 1, 409);
        $data = $request->validate(['year' => ['required', 'integer', 'between:2020,2100'], 'quarter' => ['required', 'integer', 'between:1,4'],
            'confirmed' => ['accepted'], 'documents' => ['required', 'array', 'min:1', 'max:'.BulkFiscalReview::LIMIT],
            'documents.*.key' => ['required', 'string', 'distinct', 'regex:/^(expense|purchase_document|sales_document):\d+$/D'],
            'documents.*.revision' => ['required', 'string', 'size:64']]);
        $count = $reviews->review($projection->make((int) $data['year'], (int) $data['quarter'])['preview'], $data['documents'],
            [...$data, 'reason' => __('Ordinary invoice confirmed in the quarterly review.')], $request);

        return back()->with('toast', ['type' => 'success', 'message' => trans_choice('{1} :count invoice reviewed.|[2,*] :count invoices reviewed.', $count, ['count' => $count])]);
    }

    public function special(Request $request, Expense $expense, SelfAssessedVat $selfAssessed, ImportVat $imports, SpecialVatEntries $entries): Response
    {
        abort_unless($request->user()->hasRole('admin'), 403);
        $import = $expense->tax_regime === 'import';
        $service = $import ? $imports : $selfAssessed;
        $history = ($import ? ImportVatReview::class : SelfAssessedVatReview::class)::where('expense_id', $expense->id)->orderByDesc('id')->get();
        $current = $service->current($expense);
        $year = $expense->expense_date->year;
        $quarter = $expense->expense_date->quarter;

        return Inertia::render('tax/special-vat', [
            // Plain dates: serialized with their time zone they would show the previous day.
            'expense' => [...$expense->only(['id', 'number', 'document_number', 'issuer_legal_name', 'issuer_country', 'issuer_tax_id', 'subtotal', 'currency_code', 'tax_regime']),
                'expense_date' => $expense->expense_date->toDateString()],
            'kind' => $import ? 'import' : 'self_assessed',
            'issues' => $service->issues($expense),
            'revision' => $service->revision($expense),
            'current' => $current ? [...$current->attributesToArray(), 'customs_date' => $current->customs_date?->toDateString(), 'entry' => $entries->current($current)?->number] : null,
            'defaults' => ['year' => $year, 'quarter' => $quarter, 'defaultQuarter' => FiscalOverview::defaultQuarter($year)],
            'rates' => array_column(Model303Design::for($year, $quarter)['rates'] ?? [], 'rate'),
            'accounts' => $import ? $this->counterparts()->orderBy('code')->get(['id', 'code', 'name']) : [],
            'history' => $history->map(fn ($review) => ['id' => $review->id, 'author' => $review->author_name, 'date' => $review->created_at?->toIso8601String(),
                'vat' => $review->output_vat ?? $review->import_vat, 'deductible' => $review->deductible_vat,
                'period' => $review->deduction_quarter.'T '.$review->deduction_year, 'reason' => $review->reason]),
        ]);
    }

    public function storeSpecial(Request $request, Expense $expense, SelfAssessedVat $selfAssessed, ImportVat $imports, SpecialVatEntries $entries): RedirectResponse
    {
        abort_unless($request->user()->hasRole('admin'), 403);
        $common = ['revision' => ['required', 'string', 'size:64'], 'investment' => ['boolean'], 'deductible_vat' => ['required', 'string', 'max:16'],
            'deduction_year' => ['required', 'integer'], 'deduction_quarter' => ['required', 'integer', 'between:1,4'],
            'source_reference' => ['required', 'string', 'max:255'], 'reason' => ['required', 'string', 'max:1000']];
        if ($expense->tax_regime === 'import') {
            $data = $request->validate([...$common, 'customs_reference' => ['required', 'string', 'max:32'], 'customs_date' => ['required', 'string'],
                'taxable_base' => ['required', 'string', 'max:16'], 'import_vat' => ['required', 'string', 'max:16'], 'customs_document_confirmed' => ['accepted'],
                'counterpart_id' => ['nullable', 'integer'], 'entry_date' => ['nullable', 'required_with:counterpart_id', 'date_format:Y-m-d']]);
            $counterpart = filled($data['counterpart_id'] ?? null) ? $this->counterparts()->findOrFail($data['counterpart_id']) : null;
            $entry = DB::transaction(function () use ($expense, $data, $request, $imports, $entries, $counterpart) {
                $previous = ImportVatReview::where('expense_id', $expense->id)->latest('id')->first();
                $review = $imports->review($expense, $data, $request->user());
                $entries->reverse($previous, $request->user());

                return $counterpart ? $entries->import($review, $counterpart, $data['entry_date'], $request->user()) : null;
            });
        } else {
            $data = $request->validate([...$common, 'operation_kind' => ['required', Rule::in(SelfAssessedVat::KINDS)], 'tax_rate' => ['required', 'string', 'max:6'],
                'supplier_vat_number' => ['nullable', 'string', 'max:20'], 'legal_basis' => ['nullable', 'string', 'max:255'], 'invoice_mention_confirmed' => ['accepted'],
                'accrual_year' => ['required', 'integer'], 'accrual_quarter' => ['required', 'integer', 'between:1,4']]);
            $entry = DB::transaction(function () use ($expense, $data, $request, $selfAssessed, $entries) {
                $previous = SelfAssessedVatReview::where('expense_id', $expense->id)->latest('id')->first();
                $review = $selfAssessed->review($expense, $data, $request->user());
                $entries->reverse($previous, $request->user());

                return $entries->selfAssessed($review, $request->user());
            });
        }

        return back()->with('toast', $entry
            ? ['type' => 'success', 'message' => __('Review saved and entry :number posted.', ['number' => $entry->number])]
            : ['type' => 'warning', 'message' => __('Review saved. Its accounting entry has to be made by hand: the VAT check will ask for it.')]);
    }

    /** Accounts that can have paid customs: banks, suppliers and creditors. */
    private function counterparts(): Builder
    {
        return LedgerAccount::where('is_active', true)->where('is_postable', true)->where(fn ($query) => $query
            ->whereIn('id', BankAccount::where('is_active', true)->where('currency', 'EUR')->whereNotNull('ledger_account_id')->select('ledger_account_id'))
            ->orWhere('code', 'like', '40%')->orWhere('code', 'like', '41%'));
    }
}
