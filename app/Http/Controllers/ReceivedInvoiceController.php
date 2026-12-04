<?php

namespace App\Http\Controllers;

use App\Models\Country;
use App\Models\ExpenseCategory;
use App\Models\Installation;
use App\Models\PurchaseDocument;
use App\Models\Supplier;
use App\Services\HistoricalInvoices\Access;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Single screen for received supplier invoices, current or past. Writes go to
 * the existing endpoints, which share ReceivedInvoiceIntake: expenses.store
 * (no order), purchases.invoice (linked order) and the CSV staging.
 */
final class ReceivedInvoiceController extends Controller
{
    public function create(Request $request): Response
    {
        return $this->render($request, $request->query('tab') === 'csv' ? 'csv' : ($request->query('tab') === 'order' ? 'order' : 'invoice'));
    }

    /** Props of the CSV tab; null when the user cannot import. */
    public static function csvProps(Request $request): ?array
    {
        if (! app(Access::class)->allows($request->user())) {
            return null;
        }
        $selectedYear = (int) $request->attributes->get('selected_fiscal_year', now()->year);

        return app(HistoricalInvoiceController::class)->panel($request, $selectedYear);
    }

    public function render(Request $request, string $tab, ?array $csv = null): Response
    {
        $user = $request->user();
        $canRegister = $user->can('manage-catalog') && $user->can('view-finance');
        $canInvoiceOrders = $user->can('manage-purchases');
        $csv ??= self::csvProps($request);
        abort_unless($canRegister || $canInvoiceOrders || $csv, 403);

        return Inertia::render('billing/received-invoice', [
            'tab' => $tab,
            'today' => today()->toDateString(),
            'canRegister' => $canRegister,
            'canUseGroupedCalculation' => config('fiscal.grouped_expense_calculation') && $user->hasRole('admin') && $user->can('manage-catalog'),
            'categories' => $canRegister ? ExpenseCategory::where('is_active', true)->orderBy('name')->get(['id', 'name']) : [],
            'countries' => $canRegister ? Country::orderBy('name')->get(['code', 'name']) : [],
            'suppliers' => $canRegister ? Supplier::where('is_active', true)->orderBy('legal_name')->get(['id', 'legal_name', 'trade_name', 'tax_id', 'country']) : [],
            'installations' => $canRegister ? Installation::orderByDesc('created_at')->get(['id', 'project_reference', 'site_name']) : [],
            'orders' => $canInvoiceOrders ? PurchaseDocument::with('supplier:id,legal_name,tax_id')
                ->where('type', 'purchase_order')->whereIn('status', ['ordered', 'partially_received', 'received'])
                ->where(fn ($query) => $query->whereNull('invoicing_status')->orWhere('invoicing_status', '<>', 'invoiced'))
                ->latest('issue_date')->limit(200)->get(['id', 'number', 'supplier_id', 'issue_date', 'amount', 'status', 'invoicing_status']) : [],
            'csv' => $csv,
            // Rows prop kept at the top level for existing historical clients.
            ...($csv ? ['rows' => $csv['rows'], 'selectedYear' => $csv['selectedYear']] : []),
        ]);
    }
}
