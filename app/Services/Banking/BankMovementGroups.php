<?php

namespace App\Services\Banking;

use App\Models\BankAccount;
use App\Models\BankFinancialProduct;
use App\Models\BankTransaction;
use App\Models\Expense;
use App\Models\LedgerAccount;
use App\Models\SupplierPayment;
use App\Models\TaxReturnPayment;
use Illuminate\Support\Collection;

/**
 * Pending bank movements whose bank code already says what they are, grouped so they can be posted
 * together. It only proposes: transfers and direct debits are left out because each one is
 * different, and what a rule already covers is applied from the rules.
 */
class BankMovementGroups
{
    /** AEB concept/own concept of the bank => kind of movement. */
    private const KINDS = [
        '15/317' => 'payroll', '15/321' => 'social_security', '15/121' => 'social_security',
        '03/120' => 'card', '99/720' => 'card', '98/203' => 'card',
        '17/313' => 'fees', '17/614' => 'fees', '12/040' => 'fees',
        '17/326' => 'taxes',
    ];

    private const ACCOUNTS = ['payroll' => '465', 'social_security' => '476', 'fees' => '626', 'taxes' => '631'];

    /** The bulk posting accepts 100 movements at a time. */
    public const LIMIT = 100;

    public function __construct(private BankConcept $concepts, private BankReconciliationRuleEngine $rules) {}

    /** @return list<array<string, mixed>> */
    public function build(BankAccount $account): array
    {
        $rules = $this->rules->rules($account);
        $movements = $account->transactions()->where('status', 'pending')->where('description', 'like', 'Concept %')->orderBy('booked_on')->orderBy('id')->limit(1000)->get()
            ->filter(fn (BankTransaction $movement) => $this->kind($movement) && ! $this->rules->suggest($movement, $rules))->values();
        if ($movements->isEmpty()) {
            return [];
        }
        $registered = $this->registered($movements);
        $accounts = [];

        return $movements->groupBy(fn (BankTransaction $movement) => $this->code($movement).((float) $movement->amount > 0 ? '+' : '-'))
            ->map(function (Collection $items, string $key) use ($account, $registered, &$accounts) {
                $kind = $this->kind($items->first());
                $accounts[$kind] ??= ['code' => $this->account($kind, $account)];
                $concept = $this->concepts->describe($items->first());

                return [
                    'key' => $key,
                    'kind' => $kind,
                    'title' => $concept['title'],
                    'account_code' => $accounts[$kind]['code'],
                    'count' => $items->count(),
                    'total' => round((float) $items->sum('amount'), 2),
                    'movements' => $items->take(self::LIMIT)->map(fn (BankTransaction $movement) => [
                        'id' => $movement->id,
                        'booked_on' => $movement->booked_on->toDateString(),
                        'amount' => (float) $movement->amount,
                        'registered' => $this->looksRegistered($movement, $registered),
                    ])->values()->all(),
                ];
            })->sortByDesc('count')->values()->all();
    }

    private function code(BankTransaction $movement): ?string
    {
        return preg_match('/^Concept\s+(\d{2}\/\d{3})/', (string) $movement->description, $match) ? $match[1] : null;
    }

    private function kind(BankTransaction $movement): ?string
    {
        return self::KINDS[$this->code($movement)] ?? null;
    }

    /** Bill of a credit card, by the code of the bank or, in statements without codes, by its text. */
    public function isCardBill(BankTransaction $movement): bool
    {
        return (float) $movement->amount < 0 && ($this->kind($movement) === 'card'
            || preg_match('/\b(?:adeudo|recibo|liquidaci[oó]n|recobro)\b.{0,40}\btarjeta/iu', $movement->description.' '.$movement->reference) === 1);
    }

    private function account(string $kind, BankAccount $account): ?string
    {
        if ($kind === 'card') {
            $codes = BankFinancialProduct::with('ledgerAccount:id,code,is_active,is_postable')->where('bank_account_id', $account->id)->where('is_active', true)->get()
                ->pluck('ledgerAccount')->filter(fn (?LedgerAccount $ledger) => $ledger?->is_active && $ledger->is_postable)->pluck('code')->unique();

            // With several cards on different accounts, a person has to say which one.
            return $codes->count() === 1 ? $codes->first() : null;
        }

        return LedgerAccount::where('code', str_pad(self::ACCOUNTS[$kind], 8, '0'))->where('is_active', true)->where('is_postable', true)->value('code');
    }

    /** Payments and unpaid expenses that could be the same operation: [amount in cents => dates]. */
    private function registered(Collection $movements): Collection
    {
        $from = $movements->min('booked_on')->copy()->subDays(10)->toDateString();
        $to = $movements->max('booked_on')->copy()->addDays(10)->toDateString();
        $row = fn ($amount, $date) => ['cents' => (int) round((float) $amount * 100), 'date' => $date];

        return SupplierPayment::whereDoesntHave('reconciliation')->whereDate('paid_at', '>=', $from)->whereDate('paid_at', '<=', $to)->get()->map(fn ($payment) => $row($payment->amount, $payment->paid_at))
            ->concat(TaxReturnPayment::whereDoesntHave('reconciliation')->whereDate('paid_on', '>=', $from)->whereDate('paid_on', '<=', $to)->get()->map(fn ($payment) => $row($payment->amount, $payment->paid_on)))
            ->concat(Expense::whereIn('status', ['pending', 'partial', 'overdue'])->whereDate('expense_date', '>=', $from)->whereDate('expense_date', '<=', $to)->get()->map(fn ($expense) => $row($expense->amount, $expense->expense_date)))
            ->groupBy('cents');
    }

    private function looksRegistered(BankTransaction $movement, Collection $registered): bool
    {
        return (float) $movement->amount < 0 && collect($registered->get((int) round(abs((float) $movement->amount) * 100)))
            ->contains(fn (array $item) => abs($movement->booked_on->diffInDays($item['date'])) <= 10);
    }
}
