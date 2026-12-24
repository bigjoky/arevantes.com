<?php

namespace App\Services\Banking;

use App\Models\BankCardMovement;
use App\Models\BankFinancialProduct;
use App\Models\BankTransaction;
use App\Models\BankTransactionPosting;
use App\Models\SupplierPayment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Proposal to split the single bill of a shared credit limit between its cards, by what each one
 * bought in the period being charged. It never posts nor invents amounts: what the purchases do not
 * explain is returned as a difference for a person to assign.
 */
class CardBillSplit
{
    public function __construct(private BankMovementGroups $groups, private CardSettlementSchedule $schedule) {}

    /** @param Collection<int, BankFinancialProduct> $products products with their linked cards */
    public function applies(BankTransaction $transaction, Collection $products): bool
    {
        return $transaction->status === 'pending' && $this->groups->isCardBill($transaction)
            && $products->contains(fn (BankFinancialProduct $product) => $product->type === 'credit_facility'
                && $product->bank_account_id === $transaction->bank_account_id && $product->currency === $transaction->currency && $product->linkedCards->isNotEmpty());
    }

    /** @return array<string, mixed>|null null when it is not known which shared limit the bill belongs to */
    public function propose(BankTransaction $transaction): ?array
    {
        $facilities = BankFinancialProduct::with('linkedCards.ledgerAccount')->where('type', 'credit_facility')
            ->where('bank_account_id', $transaction->bank_account_id)->where('currency', $transaction->currency)->whereHas('linkedCards')->orderBy('id')->get();
        if (! $this->applies($transaction, $facilities)) {
            return null;
        }
        $proposals = $facilities->map(fn (BankFinancialProduct $facility) => $this->proposal($transaction, $facility));
        $exact = $proposals->where('difference', 0.0);

        return match (true) {
            $proposals->count() === 1 => $proposals->first(),
            $exact->count() === 1 => $exact->first(),
            default => null,
        };
    }

    /** @return array<string, mixed> */
    private function proposal(BankTransaction $transaction, BankFinancialProduct $facility): array
    {
        $period = $this->schedule->charged($facility, CarbonImmutable::parse($transaction->booked_on));
        $cards = $facility->linkedCards->sortBy('id')->values()->map(fn (BankFinancialProduct $card) => $this->purchases($card, $period['from'], $period['closingOn']));
        $paid = $this->alreadyCharged($transaction, $period['paymentOn'], $period['nextPaymentOn']);
        $bill = abs($this->cents($transaction->amount));
        // Two cards may share the ledger account of their debt: the entry needs one line for both.
        $lines = $cards->groupBy(fn (array $card) => $card['account']['id'] ?? 'card-'.$card['id'])->map(fn (Collection $group, int|string $account) => [
            'code' => $group->first()['account']['code'] ?? '',
            'cards' => $group->pluck('label')->all(),
            'cents' => $group->sum('cents') - (int) $paid->get($account, 0),
        ])->values();
        $explained = (int) $lines->sum('cents');
        // Without purchases a card has no part in an exact bill; otherwise its amount is left to be filled in.
        $exact = $explained === $bill && $lines->every(fn (array $line) => $line['cents'] >= 0 && ($line['cents'] === 0 || $line['code'] !== ''));

        return [
            'facility' => $facility->name,
            'from' => $period['from']->toDateString(),
            'to' => $period['closingOn']->toDateString(),
            'bill' => $bill / 100,
            'explained' => $explained / 100,
            'difference' => ($bill - $explained) / 100 + 0.0,
            'exact' => $exact,
            'already_charged' => $this->charged($cards, $paid) / 100,
            'cards' => $cards->map(fn (array $card) => ['id' => $card['id'], 'label' => $card['label'], 'account_code' => $card['account']['code'] ?? null, 'amount' => $card['cents'] / 100, 'source' => $card['source'], 'count' => $card['count']])->all(),
            'allocations' => $lines->reject(fn (array $line) => $exact && $line['cents'] === 0)
                ->map(fn (array $line) => ['code' => $line['code'], 'cards' => $line['cards'], 'amount' => $line['cents'] > 0 ? number_format($line['cents'] / 100, 2, '.', '') : ''])->values()->all(),
        ];
    }

    /** The imported statement is what the bank charges; the registered payments stand in while there is none. */
    private function purchases(BankFinancialProduct $card, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $account = $card->ledgerAccount?->is_active && $card->ledgerAccount->is_postable ? $card->ledgerAccount->only(['id', 'code']) : null;
        $movements = BankCardMovement::where('bank_financial_product_id', $card->id)->where('status', '!=', 'dismissed')
            ->whereDate('booked_on', '>=', $from->toDateString())->whereDate('booked_on', '<=', $to->toDateString())->get(['id', 'amount']);
        $source = $movements->isNotEmpty() ? 'statement' : 'payments';
        $amounts = $source === 'statement'
            ? $movements->map(fn (BankCardMovement $movement) => -$this->cents($movement->amount))
            : SupplierPayment::with('expense:id,currency_code')->where('funding_source_type', 'card')->where('funding_source_id', $card->id)
                ->whereDate('paid_at', '>=', $from->toDateString())->whereDate('paid_at', '<=', $to->toDateString())->get()
                ->filter(fn (SupplierPayment $payment) => ($payment->expense?->currency_code ?? $card->currency) === $card->currency)
                ->map(fn (SupplierPayment $payment) => $this->cents($payment->amount));

        return [
            'id' => $card->id, 'account' => $account, 'cents' => (int) $amounts->sum(), 'count' => $amounts->count(),
            'label' => $card->name.($card->identifier_last_four ? ' · •••• '.$card->identifier_last_four : ''),
            'source' => $amounts->isEmpty() ? 'none' : $source,
        ];
    }

    /**
     * What other charges of the same bill already paid on each account: the bank may collect an unpaid one in parts.
     *
     * @return Collection<int, int>
     */
    private function alreadyCharged(BankTransaction $transaction, CarbonImmutable $from, CarbonImmutable $until): Collection
    {
        $from = $from->subDays(CardSettlementSchedule::EARLY_DAYS);
        $until = $until->subDays(CardSettlementSchedule::EARLY_DAYS);

        return BankTransactionPosting::with('transaction:id,amount')->whereNull('reversed_at')
            ->whereHas('transaction', fn ($query) => $query->whereKeyNot($transaction->id)->where('bank_account_id', $transaction->bank_account_id)
                ->whereDate('booked_on', '>=', $from->toDateString())->whereDate('booked_on', '<', $until->toDateString()))->get()
            ->flatMap(fn (BankTransactionPosting $posting) => collect($posting->allocation_data ?: [['account_id' => $posting->counterpart_account_id, 'amount' => abs((float) $posting->transaction->amount)]])
                ->map(fn (array $line) => ['account' => (int) ($line['account_id'] ?? 0), 'cents' => $this->cents($line['amount']) * ((float) $posting->transaction->amount < 0 ? 1 : -1)]))
            ->groupBy('account')->map(fn (Collection $lines) => (int) $lines->sum('cents'));
    }

    private function charged(Collection $cards, Collection $paid): int
    {
        return (int) $paid->only($cards->pluck('account.id')->filter()->unique()->all())->sum();
    }

    private function cents(mixed $amount): int
    {
        return (int) round((float) $amount * 100);
    }
}
