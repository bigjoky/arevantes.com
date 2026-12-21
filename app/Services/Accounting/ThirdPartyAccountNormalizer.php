<?php

namespace App\Services\Accounting;

use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Models\Person;
use App\Models\Supplier;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Gives every existing customer and supplier its number and normalised subaccounts, and moves
 * their balances there with one audited adjustment entry per third party:
 * - the whole balance of its former personal subaccounts (any other length or number);
 * - the part of the generic 430/4300, 400/4000 and 410/4100 attributed to it by its documents.
 * Posted lines are never edited and former accounts stay active, so their documents can still be
 * reversed; a later run moves any balance left on them. Without $apply it only reports.
 */
class ThirdPartyAccountNormalizer
{
    /** Later runs append _2, _3…; journal_entries.event holds 30 characters. */
    public const EVENT = 'subaccount_transfer';

    private const GENERIC = [
        'receivable_account_code' => ['430', '4300', '43000000'],
        'payable_account_code' => ['400', '4000', '40000000'],
        'service_payable_account_code' => ['410', '4100', '41000000'],
    ];

    public function __construct(private ThirdPartyAccounts $accounts, private PartyLedger $ledger) {}

    public function run(bool $apply, string $date, ?int $userId = null): array
    {
        $report = ['date' => $date, 'applied' => $apply, 'parties' => [], 'warnings' => []];
        if (FiscalYear::where('status', 'closed')->exists()) {
            $report['warnings'][] = 'There are closed fiscal years: balances of generic accounts brought forward by opening entries are not attributed to third parties and stay on the generic accounts.';
        }
        $taken = ['customer' => [], 'supplier' => []];
        $parties = Person::withTrashed()->where('category', 'customer')->orderBy('id')->get()->concat(Supplier::orderBy('id')->get());
        foreach ($parties as $party) {
            $kind = ThirdPartyAccounts::kind($party);
            $number = $party->account_number ?? $this->derivedNumber($party, $kind, $taken[$kind]) ?? $this->next($kind, $taken[$kind]);
            $taken[$kind][] = $number;
            $old = collect(array_keys(ThirdPartyAccounts::ACCOUNTS[$kind]))->mapWithKeys(fn ($field) => [$field => $party->$field])->all();
            $new = ThirdPartyAccounts::codes($kind, $number);
            $moves = $this->moves($party, $kind, $old, $new);
            $row = ['kind' => $kind, 'id' => $party->id, 'name' => $this->accounts->name($party), 'number' => $number, 'old' => $old, 'new' => $new, 'moves' => $moves];
            if ($old === $new && $party->account_number === $number && ! $moves && $this->accounts->staleAssignments($party, $new)->isEmpty()) {
                continue;
            }
            if ($apply) {
                DB::transaction(function () use ($party, $number, $moves, $date, $userId, &$row) {
                    $this->accounts->provision($party, $number, replace: true);
                    if ($moves) {
                        $previous = JournalEntry::whereMorphedTo('source', $party)->where('event', 'like', self::EVENT.'%')->count();
                        $event = self::EVENT.($previous ? '_'.($previous + 1) : '');
                        $lines = [];
                        foreach ($moves as $move) {
                            $amount = BigDecimal::of($move['amount']);
                            $positive = $amount->isPositive();
                            $abs = (string) $amount->abs()->toScale(2);
                            $lines[] = ['account_code' => $move['from'], 'debit' => $positive ? '0.00' : $abs, 'credit' => $positive ? $abs : '0.00'];
                            $lines[] = ['account_code' => $move['to'], 'debit' => $positive ? $abs : '0.00', 'credit' => $positive ? '0.00' : $abs];
                        }
                        $row['entry'] = app(JournalPoster::class)->post($date, 'Traspaso a la subcuenta normalizada de '.$this->accounts->name($party), $lines, $userId, 'adjustment', $party, $event)->number;
                    }
                });
            }
            $report['parties'][] = $row;
        }

        return $report;
    }

    /** Balance to move from each account to the third party's new subaccount, signed as debit minus credit. */
    private function moves(Person|Supplier $party, string $kind, array $old, array $new): array
    {
        $moves = [];
        foreach ($old as $field => $code) {
            if ($code && $code !== $new[$field] && strlen($code) > 4) {
                $net = $this->net(DB::table('journal_lines as l')->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')->join('ledger_accounts as a', 'a.id', '=', 'l.ledger_account_id')->where('e.status', 'posted')->where('a.code', $code));
                if (! $net->isZero()) {
                    $moves[] = ['from' => $code, 'to' => $new[$field], 'amount' => (string) $net, 'origin' => 'former_subaccount'];
                }
            }
            foreach (self::GENERIC[$field] as $generic) {
                $net = $this->net($this->ledger->lines($kind, $party->id)->where('a.code', $generic));
                if (! $net->isZero()) {
                    $moves[] = ['from' => $generic, 'to' => $new[$field], 'amount' => (string) $net, 'origin' => 'generic_account'];
                }
            }
        }

        return $moves;
    }

    private function net($query): BigDecimal
    {
        return BigDecimal::of((string) ($query->selectRaw('coalesce(sum(l.debit - l.credit), 0) as net')->value('net') ?? '0'))->toScale(2);
    }

    /** The number already present in a legacy subaccount (43000007 → 7; 400000000711 → 711), if usable. */
    private function derivedNumber(Person|Supplier $party, string $kind, array $taken): ?int
    {
        // When the codes disagree, the longest one comes from the former accounting numbering.
        foreach (collect(ThirdPartyAccounts::ACCOUNTS[$kind])->sortByDesc(fn ($account, $field) => strlen((string) $party->$field)) as $field => $account) {
            $code = (string) $party->$field;
            if (str_starts_with($code, $account) && strlen($code) > strlen($account) + 1) {
                $number = (int) substr($code, strlen($account));
                if ($number >= 1 && $number <= ThirdPartyAccounts::max() && ! in_array($number, $taken, true) && $this->accounts->available($kind, $number, $party->id)) {
                    return $number;
                }
            }
        }

        return null;
    }

    private function next(string $kind, array $taken): int
    {
        $number = max([0, ...$taken]) + 1;
        while (in_array($number, $taken, true) || ! $this->accounts->available($kind, $number)) {
            $number++;
        }

        return $number;
    }
}
