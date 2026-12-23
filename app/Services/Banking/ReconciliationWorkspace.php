<?php

namespace App\Services\Banking;

use App\Models\AuditLog;
use App\Models\BankFinancialProduct;
use App\Models\BankReconciliation;
use App\Models\BankTransaction;
use App\Models\SalesDocumentPayment;
use App\Models\SupplierPayment;
use App\Models\TaxReturnPayment;
use App\Models\User;
use App\Services\Finance\FinanceWorkspace;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ReconciliationWorkspace
{
    public function __construct(private ControlledReconciliation $control, private CardIdentifier $identifier) {}

    /** Cards by id; loaded once, or taken from the page that already has them. */
    private ?Collection $cards = null;

    private ?Collection $customerPool = null;

    private ?Collection $supplierPool = null;

    private array $bankBalances = [];

    private array $paymentBalances = [];

    private array $periodChecks = [];

    /** Rows loaded together by prepare(), by movement id; null when movements are read one by one. */
    private ?Collection $histories = null;

    private ?Collection $reviews = null;

    private array $duplicateIds = [];

    private const REVIEW_LIMIT = 20;

    private const POOL_LIMIT = 1000;

    /** Columns that historyQuery() adds to the reconciliation itself. */
    private const HISTORY_COLUMNS = ['payment_origin_id', 'payment_voided_at', 'reversed_by_name', 'reconciled_by_name'];

    public const CATEGORIES = ['no_erp_operation', 'no_bank_movement', 'amount_difference', 'reference_difference', 'possible_duplicate', 'voided_operation', 'already_reconciled', 'closed_period', 'bank_fee'];

    public function useCards(Collection $cards): void
    {
        $this->cards = $cards->keyBy('id');
    }

    private function cards(): Collection
    {
        return $this->cards ??= BankFinancialProduct::whereIn('type', ['credit_card', 'debit_card'])->get()->keyBy('id');
    }

    /** Card the bank names in the movement, active or not. */
    public function card(BankTransaction $bank): ?BankFinancialProduct
    {
        return $this->identifier->identify($bank, $this->cards());
    }

    /** Bank account a supplier payment leaves from; null when unknown, false when none (credit card). */
    private function fundingAccount(SupplierPayment $payment): int|false|null
    {
        if ($payment->funding_source_type === 'bank_account') {
            return (int) $payment->funding_source_id;
        }
        if ($payment->funding_source_type !== 'card' || ! $card = $this->cards()->get($payment->funding_source_id)) {
            return null;
        }

        return $card->isDebit() ? $card->bank_account_id : false;
    }

    /** Whether a payment can appear on the statement of a bank account. */
    public function reachesBank(SupplierPayment $payment, int $accountId): bool
    {
        return in_array($this->fundingAccount($payment), [null, $accountId], true);
    }

    public function prepare(Collection $banks): void
    {
        if ($banks->isEmpty()) {
            return;
        }
        $from = $banks->min('booked_on')->copy()->subDays(14)->toDateString();
        $to = $banks->max('booked_on')->copy()->addDays(14)->toDateString();
        $this->customerPool = SalesDocumentPayment::with('document')->select('sales_document_payments.*')->selectSub($this->allocatedTo('sales_document_payment_id', 'sales_document_payments.id'), 'allocated_total')->whereBetween('paid_at', [$from, $to])->latest('id')->limit(self::POOL_LIMIT)->get();
        $this->supplierPool = SupplierPayment::with(['expense', 'purchaseDocument'])->select('supplier_payments.*')->selectSub($this->allocatedTo('supplier_payment_id', 'supplier_payments.id'), 'allocated_total')->whereBetween('paid_at', [$from, $to])->latest('id')->limit(self::POOL_LIMIT)->get();
        foreach (['customer' => $this->customerPool, 'supplier' => $this->supplierPool] as $type => $payments) {
            foreach ($payments as $payment) {
                $this->paymentBalances[$type.':'.$payment->id] = BigDecimal::of($payment->amount)->minus(BigDecimal::of((string) ($payment->allocated_total ?? 0))->toScale(2, RoundingMode::HalfUp));
            }
        }
        (new \Illuminate\Database\Eloquent\Collection($banks->all()))->loadMissing('account');
        $ids = $banks->pluck('id')->all();
        $this->histories = $this->historyQuery()->whereIn('bank_transaction_id', $ids)->get()->groupBy('bank_transaction_id');
        foreach ($banks as $bank) {
            $this->setActiveReconciliations($bank);
            $sum = $bank->reconciliations->reduce(fn ($sum, $r) => $sum->plus($r->effectiveAmount()), BigDecimal::zero());
            $this->bankBalances[$bank->id] = BigDecimal::of($bank->amount)->abs()->minus($sum);
        }
        $this->reviews = $this->reviewQuery()->whereIn('auditable_id', $ids)->groupLimit(self::REVIEW_LIMIT, 'auditable_id')->get()->groupBy('auditable_id');
        $this->duplicateIds = BankTransaction::whereKey($ids)->whereExists(fn ($query) => $query->selectRaw('1')->from('bank_transactions as repeated')
            ->whereColumn('repeated.bank_account_id', 'bank_transactions.bank_account_id')
            ->whereColumn('repeated.id', '!=', 'bank_transactions.id')
            ->whereRaw('date(repeated.booked_on) = date(bank_transactions.booked_on)')
            ->whereColumn('repeated.amount', 'bank_transactions.amount')
            ->where(fn ($query) => $query->whereColumn('repeated.reference', 'bank_transactions.reference')
                ->orWhere(fn ($query) => $query->whereNull('repeated.reference')->whereNull('bank_transactions.reference'))))
            ->pluck('id')->flip()->all();
        $this->periodChecks += $this->control->openDates(collect($banks->pluck('booked_on'))->concat($this->customerPool->pluck('paid_at'))->concat($this->supplierPool->pluck('paid_at'))
            ->map(fn ($date) => $date->toDateString())->unique()->values()->all());
    }

    /** Amount of a payment already matched; null when it has no active match. */
    private function allocatedTo(string $field, string $payment): QueryBuilder
    {
        return DB::table('bank_reconciliations as r')->join('bank_transactions as t', 't.id', '=', 'r.bank_transaction_id')->whereNull('r.reversed_at')->whereColumn('r.'.$field, $payment)->selectRaw('sum(abs(coalesce(r.allocated_amount, t.amount)))');
    }

    /** Payments near the prepared movements without an active match; null when the window did not fit in the pool. */
    public function unallocated(string $type): ?Collection
    {
        $pool = $type === 'customer' ? $this->customerPool : $this->supplierPool;

        return $pool === null || $pool->count() >= self::POOL_LIMIT ? null : $pool->whereNull('allocated_total')->sortBy('id')->values();
    }

    /** Same relations as loading reconciliation and reconciliations.transaction, taken from the history. */
    private function setActiveReconciliations(BankTransaction $bank): void
    {
        $plain = $bank->withoutRelations();
        $active = $this->histories->get($bank->id, collect())->whereNull('reversed_at')->sortBy('id')->values()->map(function (BankReconciliation $match) {
            $match = clone $match;

            return $match->setRawAttributes(array_diff_key($match->getAttributes(), array_flip(self::HISTORY_COLUMNS)), true);
        });
        $bank->setRelation('reconciliation', $active->isEmpty() ? null : clone $active->first());
        $bank->setRelation('reconciliations', $active->each->setRelation('transaction', $plain));
    }

    private function historyQuery(): Builder
    {
        $payment = fn (string $column) => "coalesce((select p.{$column} from sales_document_payments p where p.id = bank_reconciliations.sales_document_payment_id), (select p.{$column} from supplier_payments p where p.id = bank_reconciliations.supplier_payment_id))";

        return BankReconciliation::withoutGlobalScope('active_bank_reconciliation')->select('bank_reconciliations.*')
            ->selectRaw($payment('origin_bank_transaction_id').' as payment_origin_id')
            ->selectRaw($payment('voided_at').' as payment_voided_at')
            ->selectSub(User::select('name')->whereColumn('users.id', 'bank_reconciliations.reversed_by'), 'reversed_by_name')
            ->selectSub(User::select('name')->whereColumn('users.id', 'bank_reconciliations.reconciled_by'), 'reconciled_by_name')
            ->orderByDesc('id');
    }

    private function reviewQuery(): Builder
    {
        return AuditLog::where('auditable_type', BankTransaction::class)->whereIn('event', ['bank_discrepancy_review', 'bank_match_confirmed', 'bank_match_corrected'])->select('audit_logs.*')->selectSub(User::select('name')->whereColumn('users.id', 'audit_logs.user_id'), 'actor_name')->latest('id');
    }

    private function hasDuplicate(BankTransaction $bank): bool
    {
        return $bank->account->transactions()->whereKeyNot($bank->id)->whereDate('booked_on', $bank->booked_on)->where('amount', $bank->amount)->where('reference', $bank->reference)->exists();
    }

    public function candidates(BankTransaction $bank, Request $request): array
    {
        $kind = $request->input('kind', (float) $bank->amount > 0 ? 'customer' : 'supplier');
        if ($kind === 'transfer') {
            $q = BankTransaction::with('account')->where('bank_account_id', '!=', $bank->bank_account_id)->where('currency', $bank->currency)->where('amount', (string) BigDecimal::of($bank->amount)->negated());
            if ($term = trim($request->string('search')->toString())) {
                $q->where(fn ($q) => $q->whereSearch('reference', $term)->orWhereSearch('description', $term));
            }
            $page = $q->latest('booked_on')->paginate(15)->withQueryString();
            $page->through(fn ($other) => ['value' => 'transfer:'.$other->id, 'number' => $other->account->name, 'reference' => $other->reference, 'date' => $other->booked_on->toDateString(), 'amount' => (string) BigDecimal::of($other->amount)->abs()->toScale(2), 'remaining' => (string) $this->control->bankRemaining($other)->toScale(2), 'difference' => '0.00', 'account_match' => true, 'signals' => ['opposite_transfer', 'exact_amount'], 'score' => 80, 'blocked' => $other->status === 'pending' ? null : 'already_reconciled', 'href' => '/banking?account='.$other->bank_account_id.'&tab=reconciliation']);

            return $page->toArray();
        }

        $class = match ($kind) {
            'customer' => SalesDocumentPayment::class,'tax' => TaxReturnPayment::class,default => SupplierPayment::class
        };
        $query = $class::query()->with(match ($kind) {
            'customer' => ['document'],'tax' => ['taxReturn'],default => ['expense', 'purchaseDocument']
        });
        if ($request->boolean('include_voided')) {
            $query->withoutGlobalScope($kind === 'customer' ? 'active_customer_payment' : 'active_supplier_payment');
        }
        if ($term = trim($request->string('search')->toString())) {
            $query->where(fn ($q) => $q->whereSearch('reference', $term)->orWhere('id', ctype_digit($term) ? (int) $term : 0)->when($kind !== 'tax', fn ($q) => $q->orWhereHas($kind === 'customer' ? 'document' : 'purchaseDocument', fn ($d) => $d->whereSearch('number', $term)))->when($kind === 'supplier', fn ($q) => $q->orWhereHas('expense', fn ($d) => $d->whereSearch('number', $term))));
        }
        $page = $query->orderByDesc($kind === 'tax' ? 'paid_on' : 'paid_at')->orderByDesc('id')->paginate(15)->withQueryString();
        $page->through(fn ($payment) => $this->candidate($bank, $payment, $kind));

        return $page->toArray();
    }

    private function normalized(?string $value): string
    {
        return preg_replace('/[^a-z0-9]/', '', Str::lower(Str::ascii($value ?? '')));
    }

    public function candidate(BankTransaction $bank, $payment, string $type): array
    {
        $document = $type === 'customer' ? $payment->document : ($type === 'tax' ? $payment->taxReturn : ($payment->expense ?? $payment->purchaseDocument));
        $paidDate = $type === 'tax' ? $payment->paid_on : $payment->paid_at;
        $remaining = $this->paymentBalances[$type.':'.$payment->id] ??= ($payment->relationLoaded('reconciliations') ? BigDecimal::of($payment->amount)->minus($payment->reconciliations->reduce(fn ($sum, $r) => $sum->plus($r->effectiveAmount()), BigDecimal::zero())) : $this->control->paymentRemaining($payment));
        $bankRemaining = $this->bankBalances[$bank->id] ??= $this->control->bankRemaining($bank);
        $signals = [];
        $score = 0;
        if ($remaining->isEqualTo($bankRemaining)) {
            $signals[] = 'exact_amount';
            $score += 40;
        }
        $reference = $this->normalized($bank->reference);
        $bankConcept = $this->normalized($bank->description);
        $paymentReference = $this->normalized($payment->reference);
        $documentNumber = $this->normalized($document?->number);
        if ($reference !== '' && $reference === $paymentReference) {
            $signals[] = 'exact_reference';
            $score += 35;
        }
        if ($documentNumber !== '' && (str_contains($reference, $documentNumber) || str_contains($bankConcept, $documentNumber))) {
            $signals[] = 'document_reference';
            $score += 25;
        }
        if ($paymentReference !== '' && str_contains($bankConcept, $paymentReference)) {
            $signals[] = 'concept_reference';
            $score += 10;
        }
        $days = (int) abs($bank->booked_on->diffInDays($paidDate));
        if ($days <= 7) {
            $signals[] = 'near_date';
            $score += 10;
        }
        $knownAccount = $type === 'supplier' ? $this->fundingAccount($payment) : null;
        $sameAccount = $knownAccount === null ? null : $knownAccount === $bank->bank_account_id;
        if ($sameAccount) {
            $signals[] = 'same_account';
            $score += 15;
        }
        if ($type === 'supplier' && $payment->funding_source_type === 'card' && $this->card($bank)?->id === (int) $payment->funding_source_id) {
            $signals[] = 'same_card';
            $score += 20;
        }
        $blocked = null;
        if ($payment->voided_at) {
            $blocked = 'voided_operation';
        } elseif (! $remaining->isPositive()) {
            $blocked = 'already_reconciled';
        } elseif ($knownAccount === false) {
            $blocked = 'credit_card_statement';
        } elseif ($sameAccount === false || ($type === 'customer' || ($type === 'tax' && (float) $payment->taxReturn->result < 0)) !== ((float) $bank->amount > 0) || $payment->method === 'cash' || ($payment->origin_bank_transaction_id && (int) $payment->origin_bank_transaction_id !== $bank->id) || $bank->currency !== 'EUR' || ($type === 'supplier' && $payment->expense && $payment->expense->currency_code !== 'EUR')) {
            $blocked = 'incompatible_account_or_method';
        } else {
            try {
                $this->checkPeriod($bank->booked_on->toDateString());
                $this->checkPeriod($paidDate->toDateString());
            } catch (ValidationException) {
                $blocked = 'closed_period';
            }
        }

        return ['value' => $type.':'.$payment->id, 'type' => $type, 'id' => $payment->id, 'number' => $type === 'tax' ? ('VAT '.$document->year.' Q'.$document->quarter) : $document?->number, 'reference' => $payment->reference, 'date' => $paidDate->toDateString(), 'amount' => (string) $payment->amount, 'remaining' => (string) $remaining->toScale(2), 'difference' => (string) $bankRemaining->minus($remaining)->toScale(2), 'account_match' => $sameAccount, 'signals' => $signals, 'score' => min(100, $score), 'blocked' => $blocked, 'href' => $type === 'tax' ? '/tax' : ($type === 'customer' ? '/sales/'.$payment->sales_document_id : ($payment->expense_id ? '/expenses/'.$payment->expense_id : '/purchases/'.$payment->purchase_document_id))];
    }

    public function transaction(BankTransaction $bank): array
    {
        $type = (float) $bank->amount > 0 ? 'customer' : 'supplier';
        $class = $type === 'customer' ? SalesDocumentPayment::class : SupplierPayment::class;
        $pool = $type === 'customer' ? $this->customerPool : $this->supplierPool;
        $from = $bank->booked_on->copy()->subDays(14);
        $to = $bank->booked_on->copy()->addDays(14);
        $payments = $pool !== null ? $pool->filter(fn ($p) => $p->paid_at->betweenIncluded($from, $to))->take(100) : $class::with($type === 'customer' ? ['document', 'reconciliations.transaction'] : ['expense', 'purchaseDocument', 'reconciliations.transaction'])->whereBetween('paid_at', [$from->toDateString(), $to->toDateString()])->latest('id')->limit(100)->get();
        $candidates = $payments->map(fn ($p) => $this->candidate($bank, $p, $type))->whereNull('blocked')->filter(fn ($c) => $c['score'] >= 40)->sortByDesc('score')->take(5)->values();
        $flags = [];
        if ($candidates->isEmpty() && in_array($bank->status, ['pending', 'partial'])) {
            $flags[] = 'no_erp_operation';
        }
        if ($candidates->count() > 1 && $candidates[0]['score'] === $candidates[1]['score']) {
            $flags[] = 'ambiguous_reference';
        }
        if ($this->histories !== null ? isset($this->duplicateIds[$bank->id]) : $this->hasDuplicate($bank)) {
            $flags[] = 'possible_duplicate';
        }
        try {
            $this->checkPeriod($bank->booked_on->toDateString());
        } catch (ValidationException) {
            $flags[] = 'closed_period';
        }
        if (preg_match('/comisi[oó]n|commission|fee/i', $bank->description)) {
            $flags[] = 'bank_fee';
        }
        if ($bank->status === 'reconciled') {
            $flags[] = 'already_reconciled';
        }
        if ($candidates->isNotEmpty() && $candidates[0]['difference'] !== '0.00') {
            $flags[] = 'amount_difference';
        }
        if ($candidates->isNotEmpty() && ! array_intersect(['exact_reference', 'document_reference', 'concept_reference'], $candidates[0]['signals'])) {
            $flags[] = 'reference_difference';
        }
        $matches = ($this->histories !== null ? $this->histories->get($bank->id, collect()) : $this->historyQuery()->where('bank_transaction_id', $bank->id)->get())->each->setRelation('transaction', $bank);
        $history = $matches->map(fn ($m) => ['id' => $m->id, 'amount' => $m->effectiveAmount(), 'reversed_at' => $m->reversed_at?->toISOString(), 'reversal_reason' => $m->reversal_reason, 'reason' => $m->reason, 'reconciled_at' => $m->confirmed_at_utc?->toISOString(), 'legacy_reconciled_date' => substr((string) $m->getRawOriginal('reconciled_at'), 0, 10), 'reversed_by' => $m->reversed_by_name, 'reconciled_by' => $m->reconciled_by_name, 'payment' => $m->sales_document_payment_id ? 'customer:'.$m->sales_document_payment_id : ($m->supplier_payment_id ? 'supplier:'.$m->supplier_payment_id : 'tax:'.$m->tax_return_payment_id), 'journal_entry_id' => $m->journal_entry_id, 'reversal_entry_id' => $m->reversal_entry_id, 'generated_operation' => (bool) $m->payment_origin_id, 'voided_operation' => (bool) $m->payment_voided_at]);
        if ($history->contains(fn ($item) => ! $item['reversed_at'] && $item['voided_operation'])) {
            $flags[] = 'voided_operation';
        }
        $reviews = ($this->reviews !== null ? $this->reviews->get($bank->id, collect()) : $this->reviewQuery()->where('auditable_id', $bank->id)->limit(self::REVIEW_LIMIT)->get())->map(fn ($a) => ['id' => $a->id, 'event' => $a->event, 'actor' => $a->actor_name, 'date' => $a->new_values['recorded_at_utc'] ?? $a->created_at->toISOString(), 'values' => $a->new_values]);

        $remaining = $this->bankBalances[$bank->id] ??= $this->control->bankRemaining($bank);
        $activeIds = $matches->whereNull('reversed_at')->pluck('id')->sort()->values()->all();

        return ['revision' => $this->control->revision($bank, $remaining, $activeIds), 'remaining' => (string) $remaining->toScale(2), 'suggestions' => $candidates, 'flags' => $flags, 'history' => $history, 'reviews' => $reviews, 'suggestion_scan_limit' => 100, 'automatic_confirmation' => false];
    }

    private function checkPeriod(string $date): void
    {
        if (! array_key_exists($date, $this->periodChecks)) {
            try {
                $this->control->assertPeriods([$date], false);
                $this->periodChecks[$date] = true;
            } catch (ValidationException) {
                $this->periodChecks[$date] = false;
            }
        }
        if (! $this->periodChecks[$date]) {
            throw ValidationException::withMessages(['period' => __('The bank operation belongs to a closed or unavailable fiscal year.')]);
        }
    }

    public function unmatched(Request $request, ?int $accountId = null): array
    {
        $query = app(FinanceWorkspace::class)->unmatchedPayments()->where('method', '<>', 'cash');
        $accountId ??= $request->filled('account') ? $request->integer('account') : null;
        if ($accountId) {
            $query->where(fn ($q) => $q->whereNull('bank_account_id')->orWhere('bank_account_id', $accountId));
        }
        if ($request->filled('from')) {
            $query->whereDate('date', '>=', $request->input('from'));
        }
        if ($request->filled('to')) {
            $query->whereDate('date', '<=', $request->input('to'));
        }
        if ($search = trim($request->string('erp_search')->toString())) {
            $query->where(fn ($q) => $q->whereSearch('reference', $search)->orWhereSearch('description', $search));
        }

        return $query->orderByDesc('date')->orderBy('source')->orderBy('id')->paginate(15, ['*'], 'erp_page')->withQueryString()->toArray();
    }
}
