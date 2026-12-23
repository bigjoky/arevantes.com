<?php

namespace App\Services\Accounting;

use App\Models\AccountingConfiguration;
use App\Models\LedgerAccount;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Only 8-digit accounts take postings; any other length groups them or belongs to the former
 * numbering.
 *
 * Each account has one 8-digit equivalent: a chart account is padded with zeros (629 → 62900000,
 * 430 → 43000000 «Clientes varios») and a former subaccount keeps its number after the first three
 * digits (5720001 → 57200001, 465000000718 → 46500718).
 */
class GroupingAccounts
{
    /** Entries that undo, carry forward or move what was already posted on a grouping account. */
    private const HISTORICAL_KINDS = ['closing', 'closing_reversal', 'opening', 'opening_reversal', 'reversal', 'correction', 'invoice_correction', 'expense_correction', 'creditor_correction', 'adjustment'];

    private const NAMES = ['430' => 'Clientes varios', '400' => 'Proveedores varios', '410' => 'Acreedores varios'];

    /** Codes used by future postings. Third-party subaccounts are moved by ThirdPartyAccountNormalizer. */
    private const REFERENCES = [
        ['accounting_template_lines', 'account_code'], ['products', 'sale_account_code'], ['products', 'purchase_account_code'],
        ['expense_categories', 'expense_account_code'], ['tax_rates', 'output_account_code'], ['tax_rates', 'input_account_code'],
        ['people', 'employee_advance_account_code'], ['people', 'employee_payable_account_code'], ['suppliers', 'fixed_asset_payable_account_code'],
    ];

    private const ID_REFERENCES = ['accounting_account_assignments', 'bank_accounts', 'bank_financial_products', 'bank_reconciliation_rules'];

    public static function groups(string $code): bool
    {
        return strlen($code) !== ThirdPartyAccounts::LENGTH;
    }

    /** Nearest account of the chart (three digits or more) that $code extends. */
    public static function parentOf(string $code): ?string
    {
        return strlen($code) < 4 ? null : LedgerAccount::whereIn('code', array_map(fn ($length) => substr($code, 0, $length), range(3, strlen($code) - 1)))
            ->orderByRaw('length(code) desc')->value('code');
    }

    /** The 8-digit equivalent of an account code; the code itself when it already has 8 digits. */
    public static function generalCode(string $code): string
    {
        if (strlen($code) <= 5) {
            return str_pad($code, ThirdPartyAccounts::LENGTH, '0');
        }
        if (strlen($code) === ThirdPartyAccounts::LENGTH) {
            return $code;
        }
        $digits = ThirdPartyAccounts::LENGTH - 3;

        return substr($code, 0, 3).str_pad(substr(substr($code, 3), -$digits), $digits, '0', STR_PAD_LEFT);
    }

    /**
     * Next free subaccount of a chart account, numbered from the last digit: 628 → 62800001, 62800002…
     * Customers and suppliers follow their own number, so their accounts have no proposal.
     *
     * @param  Collection<int, string>|null  $codes  every account code, to resolve many parents with one query
     */
    public static function nextSubaccount(string $parent, ?Collection $codes = null): ?string
    {
        if (strlen($parent) < 3 || strlen($parent) > 5 || in_array(substr($parent, 0, 3), array_merge(...array_map(array_values(...), array_values(ThirdPartyAccounts::ACCOUNTS))), true)) {
            return null;
        }
        $taken = ($codes ?? LedgerAccount::where('code', 'like', $parent.'%')->pluck('code'))->flip();
        // Below 1000 the code never reaches the general account of a longer one (6281 → 62810000).
        for ($number = 1; $number < 1000; $number++) {
            if (! $taken->has($code = ThirdPartyAccounts::code($parent, $number))) {
                return $code;
            }
        }

        return null;
    }

    public static function isGeneral(string $code): bool
    {
        return strlen($code) === ThirdPartyAccounts::LENGTH && str_ends_with($code, '00000');
    }

    /** The account that takes the postings meant for $code: itself, or its 8-digit equivalent. */
    public function detail(string $code): string
    {
        if (strlen($code) < 3 || ! self::groups($code)) {
            return $code;
        }
        $account = LedgerAccount::where('code', $code)->first();

        return $account ? $this->general($account)->code : $code;
    }

    /** A short code typed by a person (629) stands for its 8-digit account unless it has several. */
    public static function shorthand(string $code): bool
    {
        return strlen($code) >= 3 && self::groups($code)
            && ! LedgerAccount::where('code', 'like', $code.'%')->whereRaw('length(code) = ?', [ThirdPartyAccounts::LENGTH])->where('code', '<>', self::generalCode($code))->exists();
    }

    /** Same code for a posting made before and after the 8-digit rule. */
    public function comparable(array $amounts): array
    {
        $result = [];
        foreach ($amounts as $code => $amount) {
            $code = self::generalCode((string) $code);
            $result[$code] = ($result[$code] ?? 0) + $amount;
        }

        return $result;
    }

    /** Ids of the account and of the former ones it replaces, whose postings are part of its history. */
    public static function history(LedgerAccount $account): Collection
    {
        return LedgerAccount::where('code', 'like', substr($account->code, 0, 3).'%')->get(['id', 'code'])
            ->filter(fn ($candidate) => $candidate->id === $account->id || self::generalCode($candidate->code) === $account->code)->pluck('id')->values();
    }

    /** Closes every account of another length; only those in use are examined one by one. */
    public function closeAll(): void
    {
        $configuration = AccountingConfiguration::find(1);
        $codes = collect(self::REFERENCES)->filter(fn ($reference) => Schema::hasColumn(...$reference))
            ->flatMap(fn ($reference) => DB::table($reference[0])->whereNotNull($reference[1])->distinct()->pluck($reference[1]))
            ->concat($configuration?->defaults ?? [])->concat(array_column($configuration?->rules ?? [], 'account_code'))
            ->concat(AccountingAccountPolicy::DEFAULTS)->filter()->map(fn ($code) => (string) $code)->unique()->values();
        $ids = collect(self::ID_REFERENCES)->flatMap(fn ($table) => DB::table($table)->whereNotNull('ledger_account_id')->distinct()->pluck('ledger_account_id'))
            ->concat(DB::table('journal_lines')->whereIn('journal_entry_id', DB::table('journal_entries')->where('status', 'draft')->select('id'))->distinct()->pluck('ledger_account_id'))
            ->unique()->values();
        $former = fn () => LedgerAccount::whereRaw('length(code) <> ?', [ThirdPartyAccounts::LENGTH])->where('is_postable', true);
        $former()->where(fn ($query) => $query->whereIn('code', $codes)->orWhereIn('id', $ids))->orderBy('code')->get()
            ->each(fn (LedgerAccount $account) => $this->close($account));
        $former()->update(['is_postable' => false]);
    }

    /** Closes the account to postings and points what used it by default to its 8-digit equivalent. */
    public function close(LedgerAccount $account): void
    {
        if ($account->is_postable) {
            $account->forceFill(['is_postable' => false])->saveQuietly();
        }
        if (strlen($account->code) < 3 || ! self::groups($account->code)) {
            return;
        }
        if ($this->conflict($account)) {
            // Its users stay on it and appear in the accounting review as incompatible assignments.
            return;
        }
        $code = $account->code;
        $references = array_filter(self::REFERENCES, fn ($reference) => Schema::hasColumn(...$reference) && DB::table($reference[0])->where($reference[1], $code)->exists());
        // A third party's own assignment follows its number, not the digits of the former account.
        $assigned = array_filter(self::ID_REFERENCES, fn ($table) => $this->references($table, $account)->exists());
        $drafts = fn () => DB::table('journal_lines')->where('ledger_account_id', $account->id)->whereIn('journal_entry_id', DB::table('journal_entries')->where('status', 'draft')->select('id'));
        $drafted = $drafts()->exists();
        $configuration = AccountingConfiguration::find(1);
        $defaults = array_map(fn ($value) => (string) $value === $code ? self::generalCode($code) : $value, $configuration?->defaults ?? []);
        $rules = array_map(fn ($rule) => ($rule['account_code'] ?? null) === $code ? [...$rule, 'account_code' => self::generalCode($code)] : $rule, $configuration?->rules ?? []);
        $configured = $configuration && ($defaults !== ($configuration->defaults ?? []) || $rules !== ($configuration->rules ?? []));
        if (! $references && ! $assigned && ! $drafted && ! $configured && ! in_array($code, AccountingAccountPolicy::DEFAULTS, true)) {
            return;
        }
        $general = $this->general($account);
        foreach ($references as [$table, $column]) {
            DB::table($table)->where($column, $code)->update([$column => $general->code]);
        }
        foreach ($assigned as $table) {
            $this->references($table, $account)->update(['ledger_account_id' => $general->id]);
        }
        if ($drafted) {
            $drafts()->update(['ledger_account_id' => $general->id]);
        }
        if ($configured) {
            $configuration->update(['defaults' => $defaults, 'rules' => $rules, 'revision' => $configuration->revision + 1]);
        }
    }

    /**
     * Account code that really receives a line. An account closed to postings only accepts lines that
     * undo its past postings or empty the balance it still holds; the rest goes to its 8-digit account.
     */
    public function receiving(LedgerAccount $account, string $debit, string $credit, string $kind, bool $reverses): string
    {
        if ($account->is_postable || $reverses || in_array($kind, self::HISTORICAL_KINDS, true)) {
            return $account->code;
        }
        $balance = $this->balance($account);
        $change = BigDecimal::of($debit)->minus($credit);
        if ($kind !== 'manual' && ! $balance->isZero() && $balance->isPositive() !== $change->isPositive() && $change->abs()->isLessThanOrEqualTo($balance->abs())) {
            return $account->code;
        }

        return $this->detail($account->code);
    }

    public function accepts(LedgerAccount $account, string $kind, bool $reverses): bool
    {
        return $account->is_postable || (self::groups($account->code) && strlen($account->code) >= 3 && ($reverses || $kind !== 'manual' || self::shorthand($account->code)));
    }

    /** Posted balance, debit minus credit; opening entries repeat the balance of earlier years. */
    public function balance(LedgerAccount $account): BigDecimal
    {
        return BigDecimal::of((string) DB::table('journal_lines as l')->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->where('e.status', 'posted')->whereNotIn('e.entry_kind', ['opening', 'opening_reversal'])->where('l.ledger_account_id', $account->id)
            ->selectRaw('coalesce(sum(l.debit - l.credit), 0) as net')->value('net'))->toScale(2, RoundingMode::HALF_UP);
    }

    /** Moves to the 8-digit accounts what is left on any other; without $apply only reports. */
    public function sweep(bool $apply, string $date, ?int $userId = null): array
    {
        return DB::transaction(function () use ($apply, $date, $userId) {
            $moves = [];
            $conflicts = [];
            $lines = [];
            foreach (LedgerAccount::whereRaw('length(code) <> ?', [ThirdPartyAccounts::LENGTH])->has('lines')->orderBy('code')->get() as $account) {
                $balance = $this->balance($account);
                if ($balance->isZero()) {
                    continue;
                }
                $target = self::generalCode($account->code);
                if ($this->conflict($account)) {
                    $conflicts[] = ['from' => $account->code, 'to' => $target, 'amount' => (string) $balance];

                    continue;
                }
                $moves[] = ['from' => $account->code, 'to' => $target, 'amount' => (string) $balance];
                if ($apply) {
                    [$debit, $credit] = $balance->isPositive() ? [(string) $balance, '0.00'] : ['0.00', (string) $balance->abs()];
                    $lines[] = ['account_code' => $account->code, 'debit' => $credit, 'credit' => $debit];
                    $lines[] = ['account_code' => $this->detail($account->code), 'debit' => $debit, 'credit' => $credit];
                }
            }
            $entry = $lines ? app(JournalPoster::class)->post($date, 'Traspaso de saldos a las cuentas de 8 dígitos', $lines, $userId, 'adjustment', null, 'grouping_transfer')->number : null;

            return ['moves' => $moves, 'conflicts' => $conflicts, 'entry' => $entry];
        });
    }

    private function references(string $table, LedgerAccount $account)
    {
        return DB::table($table)->where('ledger_account_id', $account->id)
            ->when($table === 'accounting_account_assignments' && strlen($account->code) > 5, fn ($q) => $q->whereNotIn('role', array_keys(ThirdPartyAccounts::FIELDS)));
    }

    /** A former subaccount whose 8-digit code already belongs to something else. */
    private function conflict(LedgerAccount $account): ?LedgerAccount
    {
        $existing = strlen($account->code) > 5 ? LedgerAccount::where('code', self::generalCode($account->code))->first() : null;

        return $existing && mb_strtolower(trim($existing->name)) !== mb_strtolower(trim($account->name)) ? $existing : null;
    }

    private function general(LedgerAccount $account): LedgerAccount
    {
        $code = self::generalCode($account->code);
        if ($existing = LedgerAccount::where('code', $code)->first()) {
            if ($this->conflict($account)) {
                throw ValidationException::withMessages(['accounting' => __('The account :old has no 8-digit equivalent: :code already belongs to another one. Assign its account explicitly.', ['old' => $account->code, 'code' => $code])]);
            }

            return $existing;
        }
        $parent = LedgerAccount::where('code', self::parentOf($code))->firstOrFail();
        $shared = strlen($account->code) <= 5 && LedgerAccount::where('parent_code', $account->code)->exists();

        return LedgerAccount::withoutEvents(fn () => LedgerAccount::create([
            'code' => $code, 'name' => $shared ? (self::NAMES[substr($account->code, 0, 3)] ?? mb_substr($account->name, 0, 240).' (general)') : $account->name,
            'type' => $account->type, 'parent_code' => $parent->code, 'level' => strlen($code), 'is_postable' => true, 'is_active' => true,
            'source' => 'custom', 'financial_category_id' => $account->financial_category_id,
        ]));
    }
}
