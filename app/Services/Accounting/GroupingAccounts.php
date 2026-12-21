<?php

namespace App\Services\Accounting;

use App\Models\AccountingConfiguration;
use App\Models\LedgerAccount;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

/**
 * An account with subaccounts only groups them: postings go to the lowest level of the chart.
 *
 * What has no subaccount of its own (a sale without customer, a payment without bank account) goes
 * to the general subaccount, the grouping code padded with zeros: 430 → 43000000 «Clientes varios».
 */
class GroupingAccounts
{
    /** Entries that undo, carry forward or move what was already posted on a grouping account. */
    private const HISTORICAL_KINDS = ['closing', 'closing_reversal', 'opening', 'opening_reversal', 'reversal', 'correction', 'invoice_correction', 'expense_correction', 'creditor_correction', 'adjustment'];

    private const NAMES = ['430' => 'Clientes varios', '400' => 'Proveedores varios', '410' => 'Acreedores varios'];

    private const REFERENCES = [
        ['accounting_template_lines', 'account_code'], ['products', 'sale_account_code'], ['products', 'purchase_account_code'],
        ['expense_categories', 'expense_account_code'], ['tax_rates', 'output_account_code'], ['tax_rates', 'input_account_code'],
    ];

    public static function groups(string $code): bool
    {
        return LedgerAccount::where('parent_code', $code)->exists();
    }

    /** Nearest account of the chart (three digits or more) that $code extends. */
    public static function parentOf(string $code): ?string
    {
        return strlen($code) < 4 ? null : LedgerAccount::whereIn('code', array_map(fn ($length) => substr($code, 0, $length), range(3, strlen($code) - 1)))
            ->orderByRaw('length(code) desc')->value('code');
    }

    public static function generalCode(string $code): string
    {
        return str_pad($code, ThirdPartyAccounts::LENGTH, '0');
    }

    public static function isGeneral(string $code): bool
    {
        return strlen($code) === ThirdPartyAccounts::LENGTH && str_ends_with($code, '00000');
    }

    /** The account that takes the postings meant for $code: itself, or its general subaccount. */
    public function detail(string $code): string
    {
        if (strlen($code) < 3 || strlen($code) >= ThirdPartyAccounts::LENGTH || ! self::groups($code)) {
            return $code;
        }

        return $this->general(LedgerAccount::where('code', $code)->firstOrFail())->code;
    }

    /** Same code for a posting made before and after its account became a grouping one. */
    public function comparable(array $amounts): array
    {
        $result = [];
        foreach ($amounts as $code => $amount) {
            $code = $this->detail((string) $code);
            $result[$code] = ($result[$code] ?? 0) + $amount;
        }

        return $result;
    }

    /** Closes the account to postings and points what used it by default to its general subaccount. */
    public function close(LedgerAccount $account): void
    {
        if ($account->is_postable) {
            $account->forceFill(['is_postable' => false])->saveQuietly();
        }
        if (strlen($account->code) < 3 || strlen($account->code) >= ThirdPartyAccounts::LENGTH) {
            return;
        }
        $code = $account->code;
        $references = array_filter(self::REFERENCES, fn ($reference) => DB::table($reference[0])->where($reference[1], $code)->exists());
        $assigned = DB::table('accounting_account_assignments')->where('ledger_account_id', $account->id)->exists();
        $configuration = AccountingConfiguration::find(1);
        $defaults = array_map(fn ($value) => (string) $value === $code ? self::generalCode($code) : $value, $configuration?->defaults ?? []);
        $rules = array_map(fn ($rule) => ($rule['account_code'] ?? null) === $code ? [...$rule, 'account_code' => self::generalCode($code)] : $rule, $configuration?->rules ?? []);
        $configured = $configuration && ($defaults !== ($configuration->defaults ?? []) || $rules !== ($configuration->rules ?? []));
        if (! $references && ! $assigned && ! $configured && ! in_array($code, AccountingAccountPolicy::DEFAULTS, true)) {
            return;
        }
        $general = $this->general($account);
        foreach ($references as [$table, $column]) {
            DB::table($table)->where($column, $code)->update([$column => $general->code]);
        }
        if ($assigned) {
            DB::table('accounting_account_assignments')->where('ledger_account_id', $account->id)->update(['ledger_account_id' => $general->id]);
        }
        if ($configured) {
            $configuration->update(['defaults' => $defaults, 'rules' => $rules, 'revision' => $configuration->revision + 1]);
        }
    }

    /**
     * Account code that really receives a line. A grouping account only accepts lines that undo its
     * past postings or empty the balance it still holds; automatic entries go to its general
     * subaccount instead, and manual ones are rejected by the caller.
     */
    public function receiving(LedgerAccount $account, string $debit, string $credit, string $kind, bool $reverses): string
    {
        if ($account->is_postable || $reverses || in_array($kind, self::HISTORICAL_KINDS, true) || $kind === 'manual') {
            return $account->code;
        }
        $balance = $this->balance($account);
        $change = BigDecimal::of($debit)->minus($credit);
        if (! $balance->isZero() && $balance->isPositive() !== $change->isPositive() && $change->abs()->isLessThanOrEqualTo($balance->abs())) {
            return $account->code;
        }

        return $this->detail($account->code);
    }

    public function accepts(LedgerAccount $account, string $kind, bool $reverses): bool
    {
        return $account->is_postable || (self::groups($account->code) && ($reverses || $kind !== 'manual'));
    }

    /** Posted balance, debit minus credit; opening entries repeat the balance of earlier years. */
    public function balance(LedgerAccount $account): BigDecimal
    {
        return BigDecimal::of((string) DB::table('journal_lines as l')->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->where('e.status', 'posted')->whereNotIn('e.entry_kind', ['opening', 'opening_reversal'])->where('l.ledger_account_id', $account->id)
            ->selectRaw('coalesce(sum(l.debit - l.credit), 0) as net')->value('net'))->toScale(2, RoundingMode::HALF_UP);
    }

    /** Moves to the general subaccounts what is left on grouping accounts; without $apply only reports. */
    public function sweep(bool $apply, string $date, ?int $userId = null): array
    {
        return DB::transaction(function () use ($apply, $date, $userId) {
            $moves = [];
            $lines = [];
            foreach (LedgerAccount::whereIn('code', LedgerAccount::whereNotNull('parent_code')->select('parent_code'))->has('lines')->orderBy('code')->get() as $account) {
                $balance = $this->balance($account);
                if ($balance->isZero() || strlen($account->code) >= ThirdPartyAccounts::LENGTH) {
                    continue;
                }
                $moves[] = ['from' => $account->code, 'to' => self::generalCode($account->code), 'amount' => (string) $balance];
                if ($apply) {
                    [$debit, $credit] = $balance->isPositive() ? [(string) $balance, '0.00'] : ['0.00', (string) $balance->abs()];
                    $lines[] = ['account_code' => $account->code, 'debit' => $credit, 'credit' => $debit];
                    $lines[] = ['account_code' => $this->detail($account->code), 'debit' => $debit, 'credit' => $credit];
                }
            }
            $entry = $lines ? app(JournalPoster::class)->post($date, 'Traspaso de cuentas agrupadoras a sus subcuentas generales', $lines, $userId, 'adjustment', null, 'grouping_transfer')->number : null;

            return ['moves' => $moves, 'entry' => $entry];
        });
    }

    private function general(LedgerAccount $account): LedgerAccount
    {
        $code = self::generalCode($account->code);
        if ($existing = LedgerAccount::where('code', $code)->first()) {
            return $existing;
        }
        $parent = LedgerAccount::whereIn('code', array_map(fn ($length) => substr($code, 0, $length), range(strlen($account->code), ThirdPartyAccounts::LENGTH - 1)))
            ->orderByRaw('length(code) desc')->firstOrFail();
        $general = LedgerAccount::withoutEvents(fn () => LedgerAccount::create([
            'code' => $code, 'name' => self::NAMES[substr($account->code, 0, 3)] ?? mb_substr($account->name, 0, 240).' (general)',
            'type' => $account->type, 'parent_code' => $parent->code, 'level' => strlen($code), 'is_postable' => true, 'is_active' => true,
            'source' => 'custom', 'financial_category_id' => $account->financial_category_id,
        ]));
        if ($parent->is_postable) {
            $parent->forceFill(['is_postable' => false])->saveQuietly();
        }

        return $general;
    }
}
