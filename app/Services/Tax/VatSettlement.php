<?php

namespace App\Services\Tax;

use App\Models\AccountingPeriod;
use App\Models\FiscalYear;
use App\Models\LedgerAccount;
use App\Models\TaxReturn;
use App\Services\Accounting\GroupingAccounts;
use App\Services\Accounting\JournalPoster;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VatSettlement
{
    public function __construct(private VatReport $report, private JournalPoster $poster, private VatCarryForward $carry) {}

    /** @param  ?string  $applied  Box 78 of a receipt; null applies as much of the pending VAT as the result allows. */
    public function preview(array $data, ?string $applied = null): array
    {
        $carry = $data['carry'] ?? $this->carried($data);
        // Postings made before the 8-digit rule are settled on the equivalent account.
        $accounting = app(GroupingAccounts::class);
        $net = [];
        $lines = [];
        foreach (['output', 'input'] as $direction) {
            foreach ($data['accountingCheck']['accounts'][$direction]['accounts'] as $account) {
                $balance = (float) $account['balance'];
                if ($balance === 0.0) {
                    continue;
                }
                $debit = $direction === 'output' ? $balance : -$balance;
                $code = $accounting->detail((string) $account['account_code']);
                $net[$code] = round(($net[$code] ?? 0) + $debit, 2);
            }
        }
        // Invoices deducted in another quarter: their 472 is settled in that quarter, not where it was posted.
        foreach ($data['deferrals'] ?? [] as $row) {
            foreach ($row['accounts'] as $code => $amount) {
                $code = $accounting->detail((string) $code);
                $net[$code] = round(($net[$code] ?? 0) - $amount, 2);
            }
        }
        foreach (array_filter($net) as $code => $debit) {
            $lines[] = ['account_code' => (string) $code, 'debit' => max($debit, 0), 'credit' => max(-$debit, 0)];
        }
        $result = (float) $data['summary']['result'];
        $used = $applied !== null ? (float) $applied : min((float) $carry['amount'], max($result, 0));
        $due = round($result - $used, 2);
        if ($used > 0) {
            // The claim recorded in earlier quarters pays part of this one.
            $lines[] = ['account_code' => $accounting->detail('4700'), 'debit' => 0, 'credit' => $used];
        }
        if ($due > 0) {
            $lines[] = ['account_code' => $accounting->detail('4750'), 'debit' => 0, 'credit' => $due];
        } elseif ($result < 0) {
            $lines[] = ['account_code' => $accounting->detail('4700'), 'debit' => abs($result), 'credit' => 0];
        }
        $debit = round(array_sum(array_column($lines, 'debit')), 2);
        $credit = round(array_sum(array_column($lines, 'credit')), 2);
        $date = $data['period']['to'];
        $year = FiscalYear::whereDate('starts_on', '<=', $date)->whereDate('ends_on', '>=', $date)->first();
        $periodClosed = AccountingPeriod::where('year', substr($date, 0, 4))->where('month', (int) substr($date, 5, 2))->where('status', 'closed')->exists();
        $accounts = LedgerAccount::whereIn('code', array_column($lines, 'account_code'))->get()->keyBy('code');
        $invalidAccounts = array_values(array_filter(array_column($lines, 'account_code'), function ($code) use ($accounts) {
            $account = $accounts->get($code);

            return ! $account || ! $account->is_active || ! $account->is_postable;
        }));
        $checks = [
            ['code' => 'reconciliation', 'label' => 'VAT books match accounting', 'passed' => $data['accountingCheck']['matches']],
            ['code' => 'movements', 'label' => 'VAT movements are available', 'passed' => $debit > 0],
            ['code' => 'balanced', 'label' => 'Settlement entry is balanced', 'passed' => abs($debit - $credit) < 0.001],
            ['code' => 'year', 'label' => 'Settlement date belongs to an open fiscal year', 'passed' => $year?->status === 'open'],
            ['code' => 'period', 'label' => 'Settlement accounting period is open', 'passed' => ! $periodClosed],
            ['code' => 'accounts', 'label' => 'Settlement accounts are active and postable', 'passed' => $invalidAccounts === [], 'details' => $invalidAccounts],
        ];

        return ['lines' => $lines, 'debit' => $debit, 'credit' => $credit,
            'carry' => [...$carry, 'applied' => number_format($used, 2, '.', '')], 'due' => number_format($due, 2, '.', ''),
            'checks' => $checks, 'ready' => ! in_array(false, array_column($checks, 'passed'), true)];
    }

    private function carried(array $data): array
    {
        return $data['period']['quarter'] ?? null ? $this->carry->into((int) $data['period']['year'], (int) $data['period']['quarter'])
            : ['amount' => '0.00', 'known' => false, 'year' => null, 'quarter' => null];
    }

    /** Columns of the settlement that follow from its entry. */
    private function amounts(array $data, array $entry): array
    {
        $due = (float) $entry['due'];

        return ['output_vat' => $data['summary']['outputVat'], 'input_vat' => $data['summary']['deductibleVat'], 'result' => $data['summary']['result'],
            'carried_in' => $entry['carry']['amount'], 'carried_applied' => $entry['carry']['applied'],
            'result_option' => $due > 0 ? 'payable' : ($due < 0 ? 'compensate' : 'none')];
    }

    public function readiness(TaxReturn $return, array $data): array
    {
        $evidence = $this->evidence($data);
        $unchanged = ($return->snapshot['fingerprint'] ?? null) === $evidence['fingerprint'];
        $checks = [...$evidence['entry']['checks'], ['code' => 'evidence', 'label' => 'Draft evidence matches current VAT books', 'passed' => $unchanged]];

        return ['ready' => $evidence['entry']['ready'] && $unchanged, 'checks' => $checks,
            'comparison' => app(VatDraftComparison::class)->make($return->snapshot['sources'] ?? [], $evidence['sources'])];
    }

    private function assertReady(array $preview, string $field): void
    {
        if (! $preview['ready']) {
            $labels = array_map(fn ($check) => __($check['label']), array_filter($preview['checks'], fn ($check) => ! $check['passed']));
            throw ValidationException::withMessages([$field => __('Resolve the following settlement checks: :checks.', ['checks' => implode('; ', $labels)])]);
        }
    }

    public function prepare(int $year, int $quarter, int $userId): TaxReturn
    {
        if (TaxReturn::where(['tax_type' => 'vat', 'year' => $year, 'quarter' => $quarter])->exists()) {
            throw ValidationException::withMessages(['quarter' => __('This VAT period has already been prepared.')]);
        }

        return DB::transaction(function () use ($year, $quarter, $userId) {
            // Serialize creation with other settlements and accounting posting in the year.
            FiscalYear::where('year', $year)->lockForUpdate()->firstOrFail();
            if (TaxReturn::where(['tax_type' => 'vat', 'year' => $year, 'quarter' => $quarter])->exists()) {
                throw ValidationException::withMessages(['quarter' => __('This VAT period has already been prepared.')]);
            }
            // Build the snapshot only after acquiring the posting lock: otherwise
            // a confirmation could commit between the report and draft creation.
            $data = $this->report->make($year, $quarter);
            if (! $data['accountingCheck']['matches']) {
                throw ValidationException::withMessages(['quarter' => __('Resolve VAT differences between documents and accounting before preparing the return.')]);
            }
            $output = (float) $data['summary']['outputVat'];
            $input = (float) $data['summary']['deductibleVat'];
            if ($output === 0.0 && $input === 0.0) {
                throw ValidationException::withMessages(['quarter' => __('There are no VAT movements in this period.')]);
            }
            $evidence = $this->evidence($data);
            $this->assertReady($evidence['entry'], 'quarter');
            $return = TaxReturn::create(['tax_type' => 'vat', 'year' => $year, 'quarter' => $quarter, 'period_from' => $data['period']['from'], 'period_to' => $data['period']['to'], 'status' => 'draft', 'settlement_status' => 'unposted', ...$this->amounts($data, $evidence['entry']), 'snapshot' => $evidence, 'prepared_by' => $userId, 'prepared_at' => now()]);

            return $return;
        });
    }

    public function evidence(array $data, ?string $applied = null): array
    {
        $carry = $this->carried($data);
        if ((float) $carry['amount'] > 0) {
            // Part of the evidence only when it changes the entry: earlier drafts keep their fingerprint.
            $data['carry'] = $carry;
        }
        // Convert collections to stable, persisted JSON and preserve document identities.
        $data = json_decode(json_encode($data, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
        foreach (['issued', 'received'] as $book) {
            usort($data[$book], fn ($a, $b) => strcmp(json_encode($a), json_encode($b)));
        }

        return ['version' => 'vat-settlement-v1', 'sources' => $data,
            'fingerprint' => hash('sha256', json_encode($data, JSON_THROW_ON_ERROR)),
            'summary' => $data['summary'], 'rates' => $data['rates'],
            'vat_accounts' => $data['accountingCheck']['accounts'], 'entry' => $this->preview([...$data, 'carry' => $carry], $applied)];
    }

    public function review(TaxReturn $return, int $userId, string $reason, bool $refresh = false): TaxReturn
    {
        return DB::transaction(function () use ($return, $userId, $reason, $refresh) {
            $return = TaxReturn::lockForUpdate()->findOrFail($return->id);
            abort_unless($return->tax_type === 'vat' && in_array($return->status, ['draft', 'approved'], true) && ! $return->journal_entry_id, 422);
            abort_unless($refresh || $return->status === 'draft', 422);
            $data = $this->report->make($return->year, $return->quarter);
            $evidence = $this->evidence($data);
            $this->assertReady($evidence['entry'], 'review');
            if (! $refresh && ($return->snapshot['fingerprint'] ?? null) !== $evidence['fingerprint']) {
                throw ValidationException::withMessages(['review' => __('The VAT books have changed. Refresh and review the draft again.')]);
            }
            $history = $return->snapshot['review_history'] ?? [];
            $history[] = ['action' => $refresh ? 'refreshed' : 'approved', 'user_id' => $userId, 'reason' => $reason, 'at' => now()->toISOString(), 'fingerprint' => $evidence['fingerprint']];
            if ($refresh) {
                $history[array_key_last($history)]['previous_fingerprint'] = $return->snapshot['fingerprint'] ?? null;
                $history[array_key_last($history)]['comparison'] = app(VatDraftComparison::class)->make($return->snapshot['sources'] ?? [], $evidence['sources']);
            }
            $return->update(['status' => $refresh ? 'draft' : 'approved',
                ...$this->amounts($data, $evidence['entry']), 'snapshot' => [...$evidence, 'review_history' => $history]]);

            return $return;
        });
    }

    public function post(TaxReturn $return, int $userId): TaxReturn
    {
        return DB::transaction(function () use ($return, $userId) {
            // All paths that post received invoices acquire the fiscal-year lock first.
            // The return cannot be locked first: confirmation holds this year while
            // checking protected returns, which would invert the lock order.
            $expectedYear = $return->year;
            FiscalYear::where('year', $expectedYear)->lockForUpdate()->firstOrFail();
            $return = TaxReturn::lockForUpdate()->findOrFail($return->id);
            abort_unless($return->year === $expectedYear, 409);
            abort_unless($return->tax_type === 'vat' && $return->status === 'approved' && ! $return->journal_entry_id, 422);
            $evidence = $this->evidence($this->report->make($return->year, $return->quarter));
            $this->assertReady($evidence['entry'], 'review');
            if (($return->snapshot['fingerprint'] ?? null) !== $evidence['fingerprint']) {
                throw ValidationException::withMessages(['review' => __('The VAT books have changed. Refresh and review the draft again.')]);
            }
            $this->postEntry($return, $evidence, $userId);
            $due = (float) $return->due();
            $return->update(['status' => 'prepared', 'settlement_status' => $due > 0 ? 'pending' : ($due < 0 ? 'awaiting_election' : 'settled')]);

            return $return;
        });
    }

    /** Posts the entry of a settlement already locked and checked. */
    public function postEntry(TaxReturn $return, array $evidence, int $userId): void
    {
        $entry = $this->poster->post($return->period_to->toDateString(), __('VAT settlement :year Q:quarter', ['year' => $return->year, 'quarter' => $return->quarter]),
            $evidence['entry']['lines'], $userId, 'tax_settlement', $return, 'vat_settlement');
        $return->update([...$this->amounts($evidence['sources'], $evidence['entry']), 'journal_entry_id' => $entry->id,
            'snapshot' => [...$evidence, ...array_intersect_key($return->snapshot ?? [], ['review_history' => 1]),
                'posted_by' => $userId, 'posted_at' => now()->toISOString()]]);
    }
}
