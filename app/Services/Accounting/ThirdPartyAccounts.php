<?php

namespace App\Services\Accounting;

use App\Models\AccountingAccountAssignment;
use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use App\Models\Person;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Customer and supplier subaccounts of the Spanish PGC (RD 1514/2007, groups 40 and 43).
 *
 * Every third party has a number; its personal accounts are the PGC account followed by that
 * number, padded with zeros to a fixed length: customer 718 → 43000718; supplier 718 →
 * 40000718 (goods) and 41000718 (services and expenses). The chart never posts the same
 * third party in two subaccounts of the same account, and every invoice of a numbered third
 * party is posted on its own subaccount without asking.
 */
class ThirdPartyAccounts
{
    public const LENGTH = 8;

    public const ACCOUNTS = [
        'customer' => ['receivable_account_code' => '430'],
        'supplier' => ['payable_account_code' => '400', 'service_payable_account_code' => '410'],
    ];

    public const FIELDS = ['receivable' => 'receivable_account_code', 'supplier' => 'payable_account_code', 'creditor' => 'service_payable_account_code'];

    public static function max(): int
    {
        return (int) str_repeat('9', self::LENGTH - 3);
    }

    public static function code(string $account, int $number): string
    {
        return $account.str_pad((string) $number, self::LENGTH - strlen($account), '0', STR_PAD_LEFT);
    }

    public static function kind(Person|Supplier $party): ?string
    {
        return $party instanceof Supplier ? 'supplier' : ($party->category === 'customer' ? 'customer' : null);
    }

    /** @return array<string, string> field => subaccount code */
    public static function codes(string $kind, int $number): array
    {
        return array_map(fn ($account) => self::code($account, $number), self::ACCOUNTS[$kind]);
    }

    /** Without a subaccount of its own: empty, or the PGC account shared by every third party. */
    public static function missing(?string $code): bool
    {
        return blank($code) || strlen($code) <= 4;
    }

    public function next(string $kind): int
    {
        $number = (int) $this->query($kind)->max('account_number') + 1;
        while (! $this->unused($kind, $number)) {
            $number++;
        }

        return $number;
    }

    /**
     * Number proposed for a new third party. Suppliers take the last three digits of their tax ID
     * (B29796539 → 539), or the last four or five when that number is taken; without a usable tax
     * ID, and for customers, the next free number.
     *
     * @return array{number: int, from_tax_id: bool, taken: ?int}
     */
    public function suggest(string $kind, ?string $taxId = null): array
    {
        $digits = $kind === 'supplier' ? preg_replace('/\D/', '', (string) $taxId) : '';
        $first = null;
        foreach (strlen($digits) >= 3 ? [3, 4, 5] : [] as $length) {
            $number = (int) substr($digits, -$length);
            if ($number < 1) {
                continue;
            }
            $first ??= $number;
            if ($this->unused($kind, $number)) {
                return ['number' => $number, 'from_tax_id' => true, 'taken' => $first === $number ? null : $first];
            }
        }

        return ['number' => $this->next($kind), 'from_tax_id' => false, 'taken' => $first];
    }

    /** Available, and without postings left on its accounts by a former owner. */
    private function unused(string $kind, int $number): bool
    {
        return $this->available($kind, $number)
            && ! DB::table('journal_lines')->join('ledger_accounts', 'ledger_accounts.id', '=', 'journal_lines.ledger_account_id')
                ->whereIn('ledger_accounts.code', self::codes($kind, $number))->exists();
    }

    /** The number its current accounts follow (40000495 and 41000495 → 495), or null. */
    public function numberOfAccounts(Person|Supplier $party): ?int
    {
        $kind = self::kind($party);
        $field = array_key_first(self::ACCOUNTS[$kind] ?? []);
        $code = (string) ($field ? $party->$field : '');
        if (strlen($code) !== self::LENGTH || ! ctype_digit($code)) {
            return null;
        }
        $number = (int) substr($code, 3);

        return $number > 0 && collect(self::codes($kind, $number))->every(fn ($expected, $field) => $expected === $party->$field) ? $number : null;
    }

    /** Why a number cannot be used, or null when it can. */
    public function problem(string $kind, int $number, ?int $ignoreId = null): ?string
    {
        if ($number < 1 || $number > self::max()) {
            return __('The number must be between 1 and :max.', ['max' => self::max()]);
        }
        if ($this->query($kind)->where('account_number', $number)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
            return __('Another :kind already has this number.', ['kind' => $kind === 'customer' ? __('customer') : __('supplier')]);
        }
        foreach (self::codes($kind, $number) as $field => $code) {
            // 43090000 or 40040000 are the 8-digit accounts of 4309 and 4004.
            if (str_ends_with($code, '0000') && LedgerAccount::where('code', substr($code, 0, 4))->exists()) {
                return __('The account :code is reserved by the chart of accounts.', ['code' => $code]);
            }
            $owner = $this->query($kind)->where($field, $code)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists();
            if ($owner) {
                return __('The account :code already belongs to another third party.', ['code' => $code]);
            }
        }

        return null;
    }

    /** Validation for the number field of the customer and supplier forms. */
    public function rules(string $kind, Person|Supplier|null $party = null): array
    {
        return ['nullable', 'integer', function (string $attribute, mixed $value, \Closure $fail) use ($kind, $party) {
            if ($value === null || $value === '') {
                return;
            }
            if ($problem = $this->problem($kind, (int) $value, $party?->id)) {
                $fail($problem);

                return;
            }
            if ($party?->account_number !== null && (int) $value !== (int) $party->account_number && (int) $value !== $this->numberOfAccounts($party) && $this->hasPostings($party)) {
                $fail(__('This third party already has postings on its accounts; its number can no longer change.'));
            }
        }];
    }

    public function hasPostings(Person|Supplier $party): bool
    {
        $kind = self::kind($party);
        $codes = array_filter(array_map(fn ($field) => $party->$field, array_keys(self::ACCOUNTS[$kind] ?? [])));

        return $codes && DB::table('journal_lines')->join('ledger_accounts', 'ledger_accounts.id', '=', 'journal_lines.ledger_account_id')->whereIn('ledger_accounts.code', $codes)->exists();
    }

    public function available(string $kind, int $number, ?int $ignoreId = null): bool
    {
        return $this->problem($kind, $number, $ignoreId) === null;
    }

    /**
     * Give the third party its number and subaccounts, creating the ledger accounts that do not
     * exist. With $replace the existing associations are moved to the new subaccounts (renumbering
     * or normalising legacy codes); posted lines are never rewritten.
     */
    public function provision(Person|Supplier $party, ?int $number = null, bool $replace = false): void
    {
        $kind = self::kind($party);
        if (! $kind) {
            return;
        }

        DB::transaction(function () use ($party, $kind, $number, $replace) {
            $number ??= $party->account_number ?? $this->suggest($kind, $party->tax_id)['number'];
            if ($problem = $this->problem($kind, $number, $party->id)) {
                throw ValidationException::withMessages(['account_number' => $problem]);
            }
            $changes = ['account_number' => $number];
            foreach (self::codes($kind, $number) as $field => $code) {
                if ($replace || self::missing($party->$field)) {
                    $this->account($code, $this->name($party));
                    $changes[$field] = $code;
                }
            }
            $party->forceFill($changes)->saveQuietly();
            if ($replace) {
                foreach ($this->staleAssignments($party, self::codes($kind, $number)) as $assignment) {
                    $assignment->update(['ledger_account_id' => LedgerAccount::where('code', $party->{self::FIELDS[$assignment->role]})->value('id')]);
                }
            }
        });
    }

    /**
     * Assignments made on former subaccounts, which would keep sending new documents there.
     *
     * @return Collection<int, AccountingAccountAssignment>
     */
    public function staleAssignments(Person|Supplier $party, array $codes): Collection
    {
        $roles = array_filter(self::FIELDS, fn ($field) => isset($codes[$field]));

        return AccountingAccountAssignment::where('entity_type', $party->getMorphClass())->where('entity_id', $party->id)->whereIn('role', array_keys($roles))->get()
            ->filter(fn ($assignment) => LedgerAccount::whereKey($assignment->ledger_account_id)->value('code') !== $codes[self::FIELDS[$assignment->role]])->values();
    }

    /**
     * Advance subaccount (438 customers, 407 suppliers) of a numbered third party, created the first
     * time an advance is posted. Null when the third party has no number yet.
     */
    public function advance(Person|Supplier $party): ?string
    {
        $kind = self::kind($party);
        if (! $kind || $party->account_number === null) {
            return null;
        }

        return $this->account(self::code($kind === 'customer' ? '438' : '407', (int) $party->account_number), $this->name($party))->code;
    }

    /**
     * Account that settles a document posted on $code. Once that balance has been moved to the third
     * party's current subaccount, collecting or paying the document must cancel it there.
     */
    public function settlement(?string $code, ?Model $party): ?string
    {
        $kind = $party instanceof Person || $party instanceof Supplier ? self::kind($party) : null;
        foreach ($kind && $code ? self::ACCOUNTS[$kind] : [] as $field => $account) {
            if (str_starts_with($code, $account) && $party->$field && $code !== $party->$field
                && JournalEntry::whereMorphedTo('source', $party)->where('event', 'like', ThirdPartyAccountNormalizer::EVENT.'%')
                    ->whereHas('lines.account', fn ($q) => $q->where('code', $code))->exists()) {
                return $party->$field;
            }
        }

        return $code;
    }

    public function name(Person|Supplier $party): string
    {
        $name = $party instanceof Supplier
            ? ($party->legal_name ?: $party->trade_name)
            : ($party->company_name ?: trim($party->first_name.' '.$party->last_name));

        return mb_substr(trim((string) $name) ?: __('Third party'), 0, 255);
    }

    private function account(string $code, string $name): LedgerAccount
    {
        $existing = LedgerAccount::where('code', $code)->first();
        if ($existing) {
            if (! $existing->is_postable) {
                throw ValidationException::withMessages(['account_number' => __('The account :code exists but does not accept postings.', ['code' => $code])]);
            }
            if (! $existing->is_active) {
                $existing->update(['is_active' => true]);
            }

            return $existing;
        }
        $parent = LedgerAccount::whereIn('code', array_map(fn ($length) => substr($code, 0, $length), range(3, self::LENGTH - 1)))
            ->orderByRaw('length(code) desc')->firstOrFail();

        return LedgerAccount::create([
            'code' => $code, 'name' => $name, 'type' => $parent->type, 'parent_code' => $parent->code,
            'level' => strlen($code), 'is_postable' => true, 'is_active' => true, 'source' => 'custom',
            'financial_category_id' => $parent->financial_category_id,
        ]);
    }

    private function query(string $kind)
    {
        return $kind === 'customer' ? Person::withTrashed()->where('category', 'customer') : Supplier::query();
    }
}
