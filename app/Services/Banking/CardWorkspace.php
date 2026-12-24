<?php

namespace App\Services\Banking;

use App\Models\BankCardImport;
use App\Models\BankCardMovement;
use App\Models\BankFinancialProduct;
use App\Models\BankReconciliation;
use App\Models\BankTransaction;
use App\Models\BankTransactionPosting;
use App\Models\Expense;
use App\Models\PurchaseDocument;
use App\Models\SupplierPayment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Read-only view of what was paid with a card in a month, from its statement or its bank account and the registered payments. */
class CardWorkspace
{
    private const LIMIT = 500;

    public function __construct(private CardIdentifier $identifier) {}

    /** @return array<string, mixed> */
    public function month(BankFinancialProduct $card, ?string $month): array
    {
        $month = $month ? CarbonImmutable::createFromFormat('!Y-m', $month) : $this->latestMonth($card);
        $range = [$month->startOfMonth()->toDateString(), $month->endOfMonth()->toDateString()];
        // A shared limit shows the statement of every card that uses it.
        $cardIds = $card->isCard() ? [$card->id] : $card->linkedCards()->pluck('id')->all();
        $rows = $card->isDebit() ? $this->debit($card, $range) : $this->credit($cardIds, $range);
        $rows = $rows->sortBy([['date', 'desc'], ['key', 'desc']])->values();

        return [
            'card' => ['id' => $card->id, 'name' => $card->name, 'type' => $card->type, 'last_four' => $card->identifier_last_four, 'currency' => $card->currency, 'bank_account' => $card->bankAccount?->only(['id', 'name']), 'account_code' => $card->fundingLedgerAccount()?->code, 'is_active' => $card->is_active],
            'month' => $month->format('Y-m'),
            'previous' => $month->subMonthNoOverflow()->format('Y-m'),
            'next' => $month->addMonthNoOverflow()->format('Y-m'),
            'rows' => $rows->all(),
            'totals' => [
                'purchases' => -$this->sum($rows->where('amount', '<', 0)->where('status', '!=', 'dismissed')),
                'refunds' => $this->sum($rows->where('amount', '>', 0)->where('status', '!=', 'dismissed')),
                'pending' => $rows->where('status', 'pending')->count(),
                'missing' => $rows->where('status', 'missing')->count(),
            ],
            'bills' => $card->isDebit() ? [] : $this->bills($card, $range),
            'imports' => $card->type === 'credit_card' ? BankCardImport::where('bank_financial_product_id', $card->id)
                ->withCount(['movements as pending_count' => fn ($query) => $query->where('status', 'pending')])->latest('id')->limit(6)->get()
                ->map(fn (BankCardImport $import) => ['id' => $import->id, 'filename' => $import->filename, 'date' => $import->created_at->toDateString(), 'created' => $import->created_movements, 'duplicates' => $import->duplicate_movements, 'rolled_back' => $import->rolled_back_at !== null, 'can_rollback' => ! $import->rolled_back_at && $import->pending_count === $import->created_movements])->all() : [],
        ];
    }

    /** @param list<int> $cardIds */
    private function credit(array $cardIds, array $range): Collection
    {
        $names = BankFinancialProduct::whereKey($cardIds)->pluck('name', 'id');
        $movements = BankCardMovement::with(['counterpart:id,code,name', 'supplierPayment.expense', 'supplierPayment.purchaseDocument.supplier:id,legal_name'])->whereIn('bank_financial_product_id', $cardIds)
            ->whereDate('booked_on', '>=', $range[0])->whereDate('booked_on', '<=', $range[1])->orderByDesc('booked_on')->orderByDesc('id')->limit(self::LIMIT)->get();
        $pending = $movements->where('status', 'pending');
        // A purchase reaches the statement some days after it is registered, even in another month.
        $around = $this->around($range);
        $free = SupplierPayment::with(['expense', 'purchaseDocument.supplier:id,legal_name'])->where('funding_source_type', 'card')->whereIn('funding_source_id', $cardIds)
            ->whereDate('paid_at', '>=', $around[0])->whereDate('paid_at', '<=', $around[1])
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('bank_card_movements')->whereColumn('bank_card_movements.supplier_payment_id', 'supplier_payments.id'))->get();
        $documents = $pending->isEmpty() ? collect() : $this->unpaid($pending, $around);

        return $movements->toBase()->map(fn (BankCardMovement $movement) => [
            'key' => 'movement-'.$movement->id, 'movement_id' => $movement->id, 'date' => $movement->booked_on->toDateString(), 'description' => $movement->description, 'reference' => $movement->reference,
            'amount' => (float) $movement->amount, 'status' => $movement->status, 'card' => $names[$movement->bank_financial_product_id] ?? null,
            'resolution' => match ($movement->status) {
                'accounted' => $movement->counterpart?->code.' '.$movement->counterpart?->name,
                'matched' => $movement->supplierPayment ? $this->payment($movement->supplierPayment)['label'] : null,
                default => $movement->resolution_reason,
            },
            'href' => $movement->supplierPayment ? $this->payment($movement->supplierPayment)['href'] : null,
            'payments' => $movement->status !== 'pending' ? [] : $free
                ->filter(fn (SupplierPayment $payment) => (int) $payment->funding_source_id === $movement->bank_financial_product_id && $this->cents($payment->amount) === -$this->cents($movement->amount) && ($payment->expense?->currency_code ?? $movement->currency) === $movement->currency)
                ->sortBy(fn (SupplierPayment $payment) => abs($payment->paid_at->diffInDays($movement->booked_on)))->take(5)->map(fn (SupplierPayment $payment) => $this->payment($payment))->values()->all(),
            'documents' => $movement->status !== 'pending' ? [] : $documents->where('cents', -$this->cents($movement->amount))
                ->sortBy(fn (array $document) => abs($movement->booked_on->diffInDays($document['date'])))->take(5)->values()->all(),
        ])->concat($free->filter(fn (SupplierPayment $payment) => $payment->paid_at->toDateString() >= $range[0] && $payment->paid_at->toDateString() <= $range[1])
            ->toBase()->map(fn (SupplierPayment $payment) => $this->missing($payment, $names[(int) $payment->funding_source_id] ?? null)));
    }

    private function debit(BankFinancialProduct $card, array $range): Collection
    {
        $payments = SupplierPayment::with(['expense', 'purchaseDocument.supplier:id,legal_name'])->where('funding_source_type', 'card')->where('funding_source_id', $card->id);
        $registered = (clone $payments)->whereDate('paid_at', '>=', $range[0])->whereDate('paid_at', '<=', $range[1])->whereDoesntHave('reconciliations')->get();
        $linked = BankReconciliation::whereIn('supplier_payment_id', (clone $payments)->select('id'))->pluck('supplier_payment_id', 'bank_transaction_id');
        $movements = BankTransaction::where('bank_account_id', $card->bank_account_id)->whereDate('booked_on', '>=', $range[0])->whereDate('booked_on', '<=', $range[1])
            ->where(fn ($query) => $query->whereKey($linked->keys()->all())
                ->when($card->identifier_last_four, fn ($query, $digits) => $query->orWhereSearch('description', $digits)->orWhereSearch('reference', $digits)))
            ->orderByDesc('booked_on')->orderByDesc('id')->limit(self::LIMIT)->get();
        $siblings = BankFinancialProduct::where('bank_account_id', $card->bank_account_id)->whereIn('type', ['credit_card', 'debit_card'])->get();
        $concepts = app(BankConcept::class);

        return $movements->toBase()->filter(fn (BankTransaction $movement) => $linked->has($movement->id) || $this->identifier->identify($movement, $siblings)?->id === $card->id)
            ->map(fn (BankTransaction $movement) => [
                'key' => 'bank-'.$movement->id, 'movement_id' => null, 'date' => $movement->booked_on->toDateString(), 'description' => $concepts->describe($movement)['title'], 'reference' => $movement->reference,
                'amount' => (float) $movement->amount, 'status' => in_array($movement->status, ['pending', 'partial'], true) ? 'pending' : ($movement->status === 'reconciled' ? 'matched' : 'accounted'), 'card' => null, 'resolution' => null,
                'href' => '/banking?'.http_build_query(['account' => $movement->bank_account_id, 'tab' => 'movements', 'status' => '', 'from' => $movement->booked_on->toDateString(), 'to' => $movement->booked_on->toDateString()]),
                'payments' => [], 'documents' => [],
            ])->concat($registered->toBase()->map(fn (SupplierPayment $payment) => $this->missing($payment, null)));
    }

    /** Bills of the card already charged to a bank account and posted against its debt. */
    private function bills(BankFinancialProduct $card, array $range): array
    {
        // The bill of a shared limit is posted on the accounts of its cards.
        $accounts = ($card->isCard() ? collect() : $card->linkedCards()->pluck('ledger_account_id'))->push($card->ledger_account_id)->filter()->unique()->all();
        if ($accounts === []) {
            return [];
        }

        return BankTransactionPosting::with('transaction.account:id,name')->whereNull('reversed_at')
            ->whereHas('transaction', fn ($query) => $query->whereDate('booked_on', '>=', $range[0])->whereDate('booked_on', '<=', $range[1]))->get()
            ->map(function (BankTransactionPosting $posting) use ($accounts) {
                $allocations = $posting->allocation_data ?: [['account_id' => $posting->counterpart_account_id, 'amount' => abs((float) $posting->transaction->amount)]];
                $amount = collect($allocations)->filter(fn (array $allocation) => in_array((int) ($allocation['account_id'] ?? 0), $accounts, true))->sum(fn (array $allocation) => (float) $allocation['amount']);

                return $amount > 0 ? ['id' => $posting->id, 'date' => $posting->transaction->booked_on->toDateString(), 'account' => $posting->transaction->account->name, 'amount' => round((float) $posting->transaction->amount < 0 ? -$amount : $amount, 2)] : null;
            })->filter()->sortByDesc('date')->values()->all();
    }

    /** Unpaid documents with the exact amount: their payment is registered on the document itself. */
    private function unpaid(Collection $movements, array $around): Collection
    {
        $amounts = $movements->filter(fn (BankCardMovement $movement) => (float) $movement->amount < 0)->map(fn (BankCardMovement $movement) => ltrim((string) $movement->amount, '-'))->unique()->values()->all();
        $expenses = Expense::whereIn('status', ['pending', 'partial', 'overdue'])->whereIn('amount', $amounts)->where('paid_amount', 0)->where('currency_code', 'EUR')->whereDate('expense_date', '>=', $around[0])->whereDate('expense_date', '<=', $around[1])->limit(100)->get()
            ->map(fn (Expense $expense) => ['label' => ($expense->document_number ?: $expense->number).' · '.($expense->merchant_name ?? ''), 'date' => $expense->expense_date->toDateString(), 'href' => '/expenses/'.$expense->id, 'cents' => $this->cents($expense->amount)]);
        $invoices = PurchaseDocument::with('supplier:id,legal_name')->where('type', 'supplier_invoice')->whereNotIn('status', ['paid', 'cancelled', 'draft'])->whereIn('amount', $amounts)->where('paid_amount', 0)->whereDate('issue_date', '>=', $around[0])->whereDate('issue_date', '<=', $around[1])->limit(100)->get()
            ->map(fn (PurchaseDocument $invoice) => ['label' => ($invoice->supplier_number ?: $invoice->number).' · '.($invoice->supplier?->legal_name ?? ''), 'date' => $invoice->issue_date->toDateString(), 'href' => '/purchases/'.$invoice->id, 'cents' => $this->cents($invoice->amount)]);

        return $expenses->toBase()->concat($invoices);
    }

    private function missing(SupplierPayment $payment, ?string $card): array
    {
        $data = $this->payment($payment);

        return ['key' => 'payment-'.$payment->id, 'movement_id' => null, 'date' => $payment->paid_at->toDateString(), 'description' => $data['label'], 'reference' => $payment->reference, 'amount' => -(float) $payment->amount, 'status' => 'missing', 'card' => $card, 'resolution' => null, 'href' => $data['href'], 'payments' => [], 'documents' => []];
    }

    private function payment(SupplierPayment $payment): array
    {
        $document = $payment->expense ?? $payment->purchaseDocument;
        $number = $payment->expense ? ($payment->expense->document_number ?: $payment->expense->number) : ($payment->purchaseDocument?->supplier_number ?: $payment->purchaseDocument?->number);
        $name = $payment->expense ? $payment->expense->merchant_name : $payment->purchaseDocument?->supplier?->legal_name;

        return ['id' => $payment->id, 'date' => $payment->paid_at->toDateString(), 'label' => implode(' · ', array_filter([$number, $name])) ?: 'Pago '.$payment->id, 'href' => $document ? ($payment->expense_id ? '/expenses/' : '/purchases/').$document->id : null];
    }

    private function latestMonth(BankFinancialProduct $card): CarbonImmutable
    {
        $ids = $card->isCard() ? [$card->id] : $card->linkedCards()->pluck('id')->all();
        $latest = collect([BankCardMovement::whereIn('bank_financial_product_id', $ids)->max('booked_on'), SupplierPayment::where('funding_source_type', 'card')->whereIn('funding_source_id', $ids)->max('paid_at')])->filter()->max();

        return ($latest ? CarbonImmutable::parse($latest) : CarbonImmutable::today())->startOfMonth();
    }

    /** @return array{string, string} */
    private function around(array $range): array
    {
        return [CarbonImmutable::parse($range[0])->subDays(30)->toDateString(), CarbonImmutable::parse($range[1])->addDays(10)->toDateString()];
    }

    private function sum(Collection $rows): float
    {
        return round((float) $rows->sum('amount'), 2) + 0.0;
    }

    private function cents(mixed $amount): int
    {
        return (int) round((float) $amount * 100);
    }
}
