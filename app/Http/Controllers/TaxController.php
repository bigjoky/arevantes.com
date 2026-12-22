<?php

namespace App\Http\Controllers;

use App\Models\BankAccount;
use App\Models\CompanyProfile;
use App\Models\TaxReturn;
use App\Models\TaxReturnPayment;
use App\Services\Accounting\JournalPoster;
use App\Services\Tax\BulkFiscalReview;
use App\Services\Tax\CompanyCensus;
use App\Services\Tax\FiscalOverview;
use App\Services\Tax\Model303Projection;
use App\Services\Tax\Model303Reconciliation;
use App\Services\Tax\Model303SavedComparison;
use App\Services\Tax\VatFiling;
use App\Services\Tax\VatReport;
use App\Services\Tax\VatSettlement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TaxController extends Controller
{
    public function model303(Request $request): Response
    {
        $data = $request->validate(['year' => ['nullable', 'integer', 'between:2020,2100'], 'quarter' => ['nullable', 'integer', 'between:1,4']]);
        $year = (int) ($data['year'] ?? now()->year);
        $quarter = (int) ($data['quarter'] ?? FiscalOverview::defaultQuarter($year));
        ['books' => $originalBooks, 'preview' => $projection] = app(Model303Projection::class)->make($year, $quarter);
        $reconciliation = app(Model303Reconciliation::class)->make($originalBooks, $projection);
        $saved = TaxReturn::where(['tax_type' => 'vat', 'year' => $year, 'quarter' => $quarter])
            ->first(['id', 'status', 'output_vat', 'input_vat', 'result', 'snapshot']);

        return Inertia::render('tax/model303', ['preview' => $projection,
            'reconciliation' => $reconciliation,
            'canFile' => $request->user()->hasRole('admin'),
            'review' => app(BulkFiscalReview::class)->pending($projection),
            'savedComparison' => app(Model303SavedComparison::class)->make($saved, $originalBooks, $reconciliation),
            'census' => app(CompanyCensus::class)->check(CompanyProfile::firstOrFail(), $year)]);
    }

    public function index(Request $request, VatReport $report, VatSettlement $settlement): Response
    {
        [$year, $quarter] = $this->period($request);
        // The settlement opens on the quarter being worked on; the whole year is an explicit choice.
        if ($quarter === null && $request->route()->getName() === 'tax.index' && ! $request->boolean('annual')) {
            $quarter = FiscalOverview::defaultQuarter($year);
        }
        $data = $report->make($year, $quarter);
        $taxReturn = $quarter ? TaxReturn::with(['journalEntry:id,number', 'payments:id,tax_return_id,paid_on,amount,method,reference,bank_account_id', 'payments.bankAccount:id,name'])->where(['tax_type' => 'vat', 'year' => $year, 'quarter' => $quarter])->first() : null;

        return Inertia::render('tax/index', [
            ...$data,
            'settlementPreview' => $quarter ? $settlement->preview($data) : null,
            'initialSection' => match ($request->route()->getName()) {
                'tax.issued' => 'issued',
                'tax.received' => 'received',
                default => 'summary',
            },
            'canManageTax' => $request->user()->can('manage-tax'),
            'canFile' => $request->user()->hasRole('admin') && $request->user()->can('manage-tax'),
            'taxReturn' => $taxReturn,
            'settlementIssues' => $taxReturn ? app(VatFiling::class)->issues($taxReturn) : [],
            'pending' => $quarter && $request->route()->getName() === 'tax.index' ? app(FiscalOverview::class)->documents($year, $quarter) : null,
            'bankAccounts' => $request->user()->can('manage-tax') ? $this->bankAccounts()->orderBy('name')->get(['id', 'name']) : [],
        ]);
    }

    public function prepare(Request $request, VatSettlement $settlement): RedirectResponse
    {
        $data = $request->validate(['year' => ['required', 'integer', 'between:2020,2100'], 'quarter' => ['required', 'integer', 'between:1,4']]);
        $settlement->prepare((int) $data['year'], (int) $data['quarter'], $request->user()->id);

        return back()->with('toast', ['type' => 'success', 'message' => __('VAT settlement draft created.')]);
    }

    public function review(Request $request, TaxReturn $taxReturn, VatSettlement $settlement): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000'], 'refresh' => ['nullable', 'boolean']]);
        $settlement->review($taxReturn, $request->user()->id, $data['reason'], (bool) ($data['refresh'] ?? false));

        return back()->with('toast', ['type' => 'success', 'message' => __('VAT settlement review saved.')]);
    }

    public function post(Request $request, TaxReturn $taxReturn, VatSettlement $settlement, VatFiling $filing): RedirectResponse
    {
        if ($taxReturn->status === 'filed') {
            // The receipt was recorded before the books could explain it.
            $filing->complete($taxReturn, $request->user());

            return back()->with('toast', ['type' => 'success', 'message' => __('Settlement entry posted.')]);
        }
        $settlement->post($taxReturn, $request->user()->id);

        return back()->with('toast', ['type' => 'success', 'message' => __('VAT return prepared and settlement entry posted.')]);
    }

    public function receipt(TaxReturn $taxReturn): StreamedResponse
    {
        abort_unless($taxReturn->receipt_path && Storage::disk(config('filesystems.private'))->exists($taxReturn->receipt_path), 404);

        return Storage::disk(config('filesystems.private'))->download($taxReturn->receipt_path, "vat-{$taxReturn->year}-Q{$taxReturn->quarter}-receipt.pdf", ['Content-Type' => 'application/pdf']);
    }

    public function pay(Request $request, TaxReturn $taxReturn, JournalPoster $poster): RedirectResponse
    {
        $rules = fn (TaxReturn $return) => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:'.$this->outstanding($return)];
        $data = $request->validate(['paid_on' => ['required', 'date'], 'amount' => $rules($taxReturn), 'method' => ['required', Rule::in(['bank_transfer', 'direct_debit', 'cash'])],
            'bank_account_id' => ['nullable', 'prohibited_if:method,cash', Rule::exists('bank_accounts', 'id')->where('is_active', true)->where('currency', 'EUR')],
            'reference' => ['nullable', 'string', 'max:255'], 'notes' => ['nullable', 'string', 'max:1000']]);
        $bankAccount = filled($data['bank_account_id'] ?? null) ? BankAccount::with('ledgerAccount')->findOrFail($data['bank_account_id']) : null;
        if ($bankAccount && ! $bankAccount->ledgerAccount) {
            throw ValidationException::withMessages(['bank_account_id' => __('This bank account has no accounting account. Assign it in Banks first.')]);
        }
        // Several accounts: the movement must say which one, or the ledger would not match the bank.
        if (! $bankAccount && $data['method'] !== 'cash' && $this->bankAccounts()->exists()) {
            throw ValidationException::withMessages(['bank_account_id' => __('Choose the bank account of the payment.')]);
        }

        DB::transaction(function () use ($request, $taxReturn, $poster, $data, $bankAccount, $rules) {
            // Route binding may precede another payment; revalidate under the row lock.
            $taxReturn = TaxReturn::query()->lockForUpdate()->findOrFail($taxReturn->id);
            $request->validate(['amount' => $rules($taxReturn)]);

            $payment = TaxReturnPayment::create([...$data, 'tax_return_id' => $taxReturn->id, 'created_by' => $request->user()->id]);
            $bank = $data['method'] === 'cash' ? '570' : ($bankAccount?->ledgerAccount->code ?? '572');
            $payable = (float) $taxReturn->due() > 0;
            $lines = $payable
                ? [['account_code' => '4750', 'debit' => $data['amount'], 'credit' => 0], ['account_code' => $bank, 'debit' => 0, 'credit' => $data['amount']]]
                : [['account_code' => $bank, 'debit' => $data['amount'], 'credit' => 0], ['account_code' => '4700', 'debit' => 0, 'credit' => $data['amount']]];
            $entry = $poster->post($data['paid_on'], __('VAT :direction :year Q:quarter', ['direction' => $payable ? __('payment') : __('refund'), 'year' => $taxReturn->year, 'quarter' => $taxReturn->quarter]), $lines, $request->user()->id, 'tax_payment', $payment, 'tax_payment');
            $payment->update(['journal_entry_id' => $entry->id]);
            $paid = round((float) $taxReturn->payments()->sum('amount'), 2);
            $taxReturn->update(['paid_amount' => $paid, 'settlement_status' => $paid >= abs((float) $taxReturn->due()) ? 'settled' : 'partial']);
        });

        return back()->with('toast', ['type' => 'success', 'message' => __('Tax settlement movement registered.')]);
    }

    /** Accounts that can pay or collect a tax: active, in euros and with their ledger account. */
    private function bankAccounts(): Builder
    {
        return BankAccount::where('is_active', true)->where('currency', 'EUR')->whereNotNull('ledger_account_id');
    }

    /** Amount left to pay or collect; only a filed result that moves money has one. */
    private function outstanding(TaxReturn $return): float
    {
        $due = (float) $return->due();
        abort_unless($return->status === 'filed' && ($due > 0 || ($due < 0 && $return->result_option === 'refund')), 422);

        return round(abs($due) - (float) $return->paid_amount, 2);
    }

    public function export(Request $request, VatReport $report): StreamedResponse
    {
        [$year, $quarter] = $this->period($request);
        $data = $report->make($year, $quarter);
        $book = $request->validate(['book' => ['required', Rule::in(['issued', 'received'])]])['book'];

        return response()->streamDownload(function () use ($data, $book) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            $headers = ['date', 'number', 'tax_id', 'party', 'vat_rate', 'taxable_base', $book === 'received' ? 'supported_vat' : 'vat', $book === 'received' ? 'base_plus_vat' : 'total'];
            if ($book === 'received') {
                $headers = [...$headers, 'deductible_vat', 'non_deductible_vat'];
            }
            fputcsv($out, $headers, ';');
            foreach ($data[$book] as $row) {
                $values = [$row['date'], $row['number'], $row['tax_id'], $row['party'], number_format($row['rate'], 2, ',', ''), number_format($row['base'], 2, ',', ''), number_format($row['vat'], 2, ',', ''), number_format($row['total'], 2, ',', '')];
                if ($book === 'received') {
                    $values = [...$values, number_format($row['deductible_vat'], 2, ',', ''), number_format($row['non_deductible_vat'], 2, ',', '')];
                }
                fputcsv($out, $values, ';');
            }
            fclose($out);
        }, "vat-book-{$book}-{$year}".($quarter ? "-Q{$quarter}" : '').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function period(Request $request): array
    {
        $data = $request->validate(['year' => ['nullable', 'integer', 'between:2020,2100'], 'quarter' => ['nullable', 'integer', 'between:1,4']]);

        return [(int) ($data['year'] ?? now()->year), isset($data['quarter']) ? (int) $data['quarter'] : null];
    }
}
