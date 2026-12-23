<?php

namespace App\Http\Controllers;

use App\Models\ExpenseCategory;
use App\Models\ExpenseClaim;
use App\Services\Finance\ExpenseClaims;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Revisión de los gastos comunicados desde la app. Solo administradores: por defecto los
 * comerciales tienen permisos de finanzas y catálogo, y podrían aprobarse sus propios gastos.
 */
class ExpenseClaimController extends Controller
{
    private const STATUSES = ['pending', 'approved', 'rejected', 'cancelled'];

    public function index(Request $request): Response
    {
        $this->authorizeReview($request);
        $status = $request->validate(['status' => ['nullable', Rule::in(self::STATUSES)]])['status'] ?? 'pending';

        return Inertia::render('expenses/claims/index', [
            'claims' => ExpenseClaim::with(['user:id,name', 'workOrder:id,number', 'installation:id,project_reference,site_name'])
                ->where('status', $status)->latest()->latest('id')->paginate(50)->withQueryString(),
            'counts' => ExpenseClaim::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'activeStatus' => $status,
            'pendingReimbursement' => (float) ExpenseClaim::where('status', 'approved')->where('paid_with', 'own_money')->whereNull('reimbursed_at')->sum('amount'),
        ]);
    }

    public function show(Request $request, ExpenseClaim $claim): Response
    {
        $this->authorizeReview($request);

        return Inertia::render('expenses/claims/show', [
            'claim' => $claim->load(['user:id,name', 'reviewer:id,name', 'workOrder:id,number,title', 'installation:id,project_reference,site_name', 'expense:id,number,document_number']),
            'categories' => ExpenseCategory::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'today' => today()->toDateString(),
        ]);
    }

    public function receipt(Request $request, ExpenseClaim $claim): StreamedResponse
    {
        $this->authorizeReview($request);
        $disk = Storage::disk(config('filesystems.private'));
        abort_unless($disk->exists($claim->receipt_path), 404);

        return $disk->response($claim->receipt_path, $claim->receipt_name, [
            'Content-Type' => $claim->receipt_mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function approve(Request $request, ExpenseClaim $claim, ExpenseClaims $claims): RedirectResponse
    {
        $this->authorizeReview($request);
        $isInvoice = fn () => $request->input('type') === 'invoice';
        $data = $request->validate([
            'expense_category_id' => ['required', Rule::exists('expense_categories', 'id')->where('is_active', true)],
            'type' => ['required', Rule::in(['receipt', 'simplified_invoice', 'invoice', 'other'])],
            'document_number' => [Rule::requiredIf($isInvoice), 'nullable', 'string', 'max:255'],
            'merchant_name' => ['nullable', 'string', 'max:255'],
            'issuer_legal_name' => [Rule::requiredIf($isInvoice), 'nullable', 'string', 'max:255'],
            'issuer_tax_id' => [Rule::requiredIf($isInvoice), 'nullable', 'string', 'max:32'],
            'expense_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'accounting_date' => ['required', 'date_format:Y-m-d'],
            'confirm_other_year' => ['sometimes', 'boolean'],
            'tax_lines' => ['required', 'array', 'min:1', 'max:5'],
            'tax_lines.*.taxable_base' => ['required', 'numeric', 'decimal:0,2', 'min:0'],
            'tax_lines.*.tax_rate' => ['required', 'numeric', 'between:0,100'],
            'tax_lines.*.tax_amount' => ['required', 'numeric', 'decimal:0,2', 'min:0'],
            'tax_lines.*.deductible_percent' => ['required', 'numeric', 'between:0,100'],
        ]);
        $lines = collect($data['tax_lines'])->values()->map(function (array $line, int $index): array {
            $expected = round((float) $line['taxable_base'] * (float) $line['tax_rate'] / 100, 2);
            if (abs((int) round($expected * 100) - (int) round((float) $line['tax_amount'] * 100)) > 2) {
                throw ValidationException::withMessages(["tax_lines.{$index}.tax_amount" => __('The tax amount does not match its taxable base and rate.')]);
            }

            return [...$line, 'kind' => 'vat', 'position' => $index + 1, 'deductible_amount' => round((float) $line['tax_amount'] * (float) $line['deductible_percent'] / 100, 2)];
        });
        if ($lines->sum(fn (array $line) => (float) $line['taxable_base']) <= 0) {
            throw ValidationException::withMessages(['tax_lines.0.taxable_base' => __('The expense total must be greater than zero.')]);
        }
        $confirm = (bool) ($data['confirm_other_year'] ?? false);
        unset($data['tax_lines'], $data['confirm_other_year']);
        $expense = $claims->approve($claim, [
            ...$data,
            'issuer_tax_id' => filled($data['issuer_tax_id'] ?? null) ? strtoupper(trim($data['issuer_tax_id'])) : null,
            'issuer_country' => 'ES',
            'installation_id' => $claim->installation_id,
            'currency_code' => $claim->currency,
            'tax_regime' => 'standard',
            'deductible_expense_percent' => 100,
            'withholding_rate' => 0,
            'withholding_amount' => 0,
            'subtotal' => round($lines->sum(fn (array $line) => (float) $line['taxable_base']), 2),
            'tax_amount' => round($lines->sum(fn (array $line) => (float) $line['tax_amount']), 2),
            'notes' => $claim->notes,
        ], $lines->all(), $request->user(), $confirm);

        return to_route('expenses.show', $expense)->with('toast', ['type' => 'success', 'message' => __('Expense created.')]);
    }

    public function reject(Request $request, ExpenseClaim $claim, ExpenseClaims $claims): RedirectResponse
    {
        $this->authorizeReview($request);
        $claims->reject($claim, $request->validate(['decision_notes' => ['required', 'string', 'min:3', 'max:2000']])['decision_notes'], $request->user());

        return to_route('expense-claims.index')->with('toast', ['type' => 'success', 'message' => __('Expense rejected.')]);
    }

    public function reimburse(Request $request, ExpenseClaim $claim, ExpenseClaims $claims): RedirectResponse
    {
        $this->authorizeReview($request);
        $claims->markReimbursed($claim, $request->user());

        return back()->with('toast', ['type' => 'success', 'message' => __('Expense marked as reimbursed.')]);
    }

    private function authorizeReview(Request $request): void
    {
        abort_unless($request->user()->hasRole('admin'), 403);
    }
}
