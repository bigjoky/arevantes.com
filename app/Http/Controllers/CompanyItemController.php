<?php

namespace App\Http\Controllers;

use App\Models\CompanyItem;
use App\Models\CompanyItemEvent;
use App\Models\Expense;
use App\Models\PurchaseDocument;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Supply\CompanyItems;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Herramientas, equipos y material de uso propio. Costes y facturas, solo con permiso de finanzas. */
class CompanyItemController extends Controller
{
    public function __construct(private CompanyItems $items) {}

    public function index(Request $request): Response
    {
        $finance = Gate::allows('view-finance');
        $filters = $request->validate([
            'view' => ['nullable', Rule::in(['items', 'pending'])], 'search' => ['nullable', 'string', 'max:100'],
            'kind' => ['nullable', Rule::in(array_keys(CompanyItem::KINDS))], 'status' => ['nullable', Rule::in(CompanyItem::STATUSES)],
            'holder' => ['nullable', 'integer'], 'year' => ['nullable', 'integer', 'between:2000,2100'],
            'invoice' => ['nullable', Rule::in(['missing'])], 'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $view = $finance && ($filters['view'] ?? 'items') === 'pending' ? 'pending' : 'items';
        $current = CompanyItem::whereNotIn('status', ['retired', 'lost', 'consumed']);

        $pending = $view === 'pending' ? $this->items->pendingExpenses()->with('category:id,name')->orderByDesc('expense_date')->orderByDesc('id')->paginate(20)->withQueryString() : null;
        $options = $this->options($finance, expenses: $pending?->getCollection()->all() ?? []);

        return Inertia::render('supply/company-items', [
            'view' => $view,
            'filters' => $filters,
            'items' => $view === 'items' ? CompanyItem::with(['holder:id,name', 'supplier:id,legal_name'])
                ->when($filters['search'] ?? null, fn ($query, $search) => $query->where(fn ($query) => $query->whereSearch('name', $search)
                    ->orWhereSearch('code', $search)->orWhereSearch('brand', $search)->orWhereSearch('model', $search)->orWhereSearch('serial_number', $search)))
                ->when($filters['kind'] ?? null, fn ($query, $kind) => $query->where('kind', $kind))
                ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
                ->when($filters['holder'] ?? null, fn ($query, $holder) => $query->where('holder_id', $holder))
                ->when($filters['year'] ?? null, fn ($query, $year) => $query->whereYear('purchased_on', $year))
                ->when($finance && ($filters['invoice'] ?? null), fn ($query) => $query->whereNull('expense_id')->whereNull('purchase_document_id'))
                ->orderByDesc('purchased_on')->orderByDesc('id')->paginate(20)->withQueryString()->through(fn (CompanyItem $item) => $this->present($item, $finance)) : null,
            'pending' => $pending?->through(fn (Expense $expense) => [
                'id' => $expense->id, 'number' => $expense->number, 'date' => $expense->expense_date->toDateString(),
                'vendor' => $expense->merchant_name ?? $expense->issuer_legal_name, 'category' => __($expense->category->name),
                'subtotal' => $expense->subtotal, 'currency' => $expense->currency_code,
            ]),
            'summary' => [
                'in_use' => (clone $current)->count(),
                'assigned' => (clone $current)->where('status', 'assigned')->count(),
                'repair' => (clone $current)->where('status', 'repair')->count(),
                'cost' => $finance ? (float) (clone $current)->sum(DB::raw('coalesce(unit_cost, 0) * remaining_quantity')) : null,
                'missing_invoice' => $finance ? CompanyItem::whereNull('expense_id')->whereNull('purchase_document_id')->count() : null,
                'pending_expenses' => $finance ? $this->items->pendingExpenses()->count() : null,
            ],
            'years' => CompanyItem::pluck('purchased_on')->map(fn ($date) => $date->year)->unique()->sortDesc()->values(),
            ...$options,
        ]);
    }

    public function show(CompanyItem $item): Response
    {
        $finance = Gate::allows('view-finance');
        $item->load(['holder:id,name', 'supplier:id,legal_name']);

        return Inertia::render('supply/company-item', [
            'item' => $this->present($item, $finance),
            'events' => $item->events()->with(['holder:id,name', 'creator:id,name'])->orderByDesc('occurred_on')->orderByDesc('id')->get()->map(fn (CompanyItemEvent $event) => [
                'id' => $event->id, 'type' => $event->type, 'date' => $event->occurred_on->toDateString(), 'quantity' => $event->quantity,
                'holder' => $event->holder?->name, 'notes' => $event->notes, 'creator' => $event->creator?->name,
            ]),
            'actions' => CompanyItems::actions($item),
            'deletable' => ! $item->events()->where('type', '<>', 'registered')->exists(),
            ...$this->options($finance, $item),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            ...$this->purchaseRules($request),
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.kind' => ['required', Rule::in(array_keys(CompanyItem::KINDS))],
            'lines.*.name' => ['required', 'string', 'max:255'],
            'lines.*.brand' => ['nullable', 'string', 'max:120'],
            'lines.*.model' => ['nullable', 'string', 'max:120'],
            'lines.*.serial_number' => ['nullable', 'string', 'max:120'],
            'lines.*.quantity' => ['required', 'numeric', 'decimal:0,3', 'gt:0', 'max:99999'],
            'lines.*.unit_cost' => $this->costRules(),
        ]);
        foreach ($data['lines'] as $index => $line) {
            if ($line['kind'] === 'material') {
                continue;
            }
            $quantity = (float) $line['quantity'];
            if ($quantity !== floor($quantity) || $quantity > 50) {
                return back()->withErrors(["lines.{$index}.quantity" => __('Tools and equipment are registered one by one: use a whole number up to 50.')]);
            }
            if ($quantity > 1 && filled($line['serial_number'] ?? null)) {
                return back()->withErrors(["lines.{$index}.serial_number" => __('A serial number belongs to a single unit: use one line per unit.')]);
            }
        }
        $lines = array_map(fn ($line) => array_intersect_key($line, array_flip(['kind', 'name', 'brand', 'model', 'serial_number', 'quantity', 'unit_cost'])), array_values($data['lines']));
        $count = $this->items->register($this->purchase($data), $lines, $request->user());

        return to_route('company-items.index')->with('toast', ['type' => 'success', 'message' => trans_choice('{1} :count item registered.|[2,*] :count items registered.', $count, ['count' => $count])]);
    }

    public function update(Request $request, CompanyItem $item): RedirectResponse
    {
        $data = $request->validate([
            ...$this->purchaseRules($request, $item),
            'name' => ['required', 'string', 'max:255'],
            'brand' => ['nullable', 'string', 'max:120'],
            'model' => ['nullable', 'string', 'max:120'],
            'serial_number' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'unit_cost' => $this->costRules(),
        ]);
        $own = array_intersect_key($data, array_flip(['name', 'brand', 'model', 'serial_number', 'notes', 'unit_cost']));
        $purchase = $this->purchase($data);
        if (! Gate::allows('view-finance')) {
            // Quien no ve la factura tampoco la desvincula al guardar.
            unset($purchase['expense_id'], $purchase['purchase_document_id']);
        }
        $this->items->update($item, [...$purchase, ...$own]);

        return back()->with('toast', ['type' => 'success', 'message' => __('Item updated.')]);
    }

    public function destroy(CompanyItem $item): RedirectResponse
    {
        $this->items->delete($item);

        return to_route('company-items.index')->with('toast', ['type' => 'success', 'message' => __('Item deleted.')]);
    }

    public function storeEvent(Request $request, CompanyItem $item): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['assigned', 'returned', 'repair', 'repaired', 'consumed', 'lost', 'found', 'retired'])],
            'occurred_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'holder_id' => ['nullable', 'required_if:type,assigned', 'integer', Rule::exists('users', 'id')],
            'quantity' => ['nullable', 'required_if:type,consumed', 'numeric', 'decimal:0,3', 'gt:0', 'max:99999'],
            'notes' => ['nullable', 'required_if:type,lost,retired', 'string', 'max:2000'],
        ]);
        $this->items->record($item, $data, $request->user());

        return back()->with('toast', ['type' => 'success', 'message' => __('Movement recorded.')]);
    }

    public function dismissExpense(Request $request, Expense $expense): RedirectResponse
    {
        DB::table('company_item_dismissals')->insertOrIgnore(['expense_id' => $expense->id, 'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);

        return back()->with('toast', ['type' => 'success', 'message' => __('Expense removed from the pending list.')]);
    }

    /** @return array<string, mixed> */
    private function purchaseRules(Request $request, ?CompanyItem $item = null): array
    {
        return [
            'purchased_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', ...($item ? [function ($attribute, $value, $fail) use ($item) {
                $first = $item->events()->where('type', '<>', 'registered')->min('occurred_on');
                if ($first && $value > substr((string) $first, 0, 10)) {
                    $fail(__('The movement cannot be earlier than the purchase.'));
                }
            }] : [])],
            'supplier_id' => ['nullable', 'integer', Rule::exists('suppliers', 'id')],
            'vendor_name' => ['nullable', 'string', 'max:255'],
            'invoice' => ['bail', Gate::allows('view-finance') ? 'nullable' : 'prohibited', 'string', 'regex:/^(expense|purchase):\d{1,18}$/D', function ($attribute, $value, $fail) {
                [$type, $id] = explode(':', (string) $value) + [1 => 0];
                $exists = $type === 'expense' ? Expense::whereKey($id)->exists() : PurchaseDocument::whereKey($id)->where('type', 'supplier_invoice')->exists();
                if (! $exists) {
                    $fail(__('The selected invoice does not exist.'));
                }
            }],
            'warranty_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:purchased_on'],
            'location' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return list<string> */
    private function costRules(): array
    {
        return Gate::allows('view-finance') ? ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999'] : ['prohibited'];
    }

    /** @return array<string, mixed> */
    private function purchase(array $data): array
    {
        [$type, $id] = filled($data['invoice'] ?? null) ? explode(':', $data['invoice']) : [null, null];

        return [
            'purchased_on' => $data['purchased_on'], 'supplier_id' => $data['supplier_id'] ?? null, 'vendor_name' => $data['vendor_name'] ?? null,
            'warranty_until' => $data['warranty_until'] ?? null, 'location' => $data['location'] ?? null,
            'expense_id' => $type === 'expense' ? (int) $id : null, 'purchase_document_id' => $type === 'purchase' ? (int) $id : null,
        ];
    }

    /** @return array<string, mixed> */
    private function present(CompanyItem $item, bool $finance): array
    {
        return [
            ...$item->only(['id', 'code', 'kind', 'name', 'brand', 'model', 'serial_number', 'quantity', 'remaining_quantity', 'status', 'supplier_id', 'vendor_name', 'location', 'notes']),
            'purchased_on' => $item->purchased_on->toDateString(), 'warranty_until' => $item->warranty_until?->toDateString(),
            'holder' => $item->holder?->name, 'supplier' => $item->supplier?->legal_name,
            'unit_cost' => $finance ? $item->unit_cost : null,
            'invoice' => ! $finance ? null : ($item->expense_id ? 'expense:'.$item->expense_id : ($item->purchase_document_id ? 'purchase:'.$item->purchase_document_id : null)),
        ];
    }

    /** @return array<string, mixed> */
    private function options(bool $finance, ?CompanyItem $item = null, array $expenses = []): array
    {
        return [
            'today' => today()->toDateString(),
            'suppliers' => Supplier::where('is_active', true)->when($item?->supplier_id, fn ($query, $id) => $query->orWhere('id', $id))->orderBy('legal_name')->get(['id', 'legal_name']),
            'users' => User::whereIn('role', ['admin', 'commercial', 'technician'])->orderBy('name')->get(['id', 'name']),
            'invoices' => $finance ? $this->invoices($item, $expenses) : [],
            'finance' => $finance,
        ];
    }

    /**
     * Facturas y gastos ya registrados a los que se puede enlazar una compra.
     *
     * @param  list<Expense>  $listed  Los que se ven en pantalla, aunque sean antiguos.
     */
    private function invoices(?CompanyItem $item, array $listed): array
    {
        $expenses = Expense::latest('expense_date')->limit(300)->get()->concat($listed)->unique('id');
        $purchases = PurchaseDocument::with('supplier:id,legal_name')->where('type', 'supplier_invoice')->latest('issue_date')->limit(300)->get();
        // La factura ya enlazada tiene que seguir en la lista aunque sea antigua.
        if ($item?->expense_id && ! $expenses->contains('id', $item->expense_id)) {
            $expenses->push($item->expense);
        }
        if ($item?->purchase_document_id && ! $purchases->contains('id', $item->purchase_document_id)) {
            $purchases->push($item->purchaseDocument);
        }

        return $expenses->toBase()->map(fn (Expense $expense) => [
            'value' => 'expense:'.$expense->id, 'number' => $expense->document_number ?: $expense->number, 'date' => $expense->expense_date->toDateString(),
            'vendor' => $expense->merchant_name ?? $expense->issuer_legal_name, 'supplier_id' => $expense->supplier_id, 'subtotal' => $expense->subtotal, 'url' => '/expenses/'.$expense->id,
        ])->concat($purchases->toBase()->map(fn (PurchaseDocument $document) => [
            'value' => 'purchase:'.$document->id, 'number' => $document->supplier_number ?: $document->number, 'date' => $document->issue_date->toDateString(),
            'vendor' => $document->supplier?->legal_name, 'supplier_id' => $document->supplier_id, 'subtotal' => $document->subtotal, 'url' => '/purchases/'.$document->id,
        ]))->sortByDesc('date')->values()->all();
    }
}
