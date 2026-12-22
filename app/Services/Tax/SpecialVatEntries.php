<?php

namespace App\Services\Tax;

use App\Models\ImportVatReview;
use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use App\Models\SelfAssessedVatReview;
use App\Models\User;
use App\Services\Accounting\AccountingSynchronizer;
use App\Services\Accounting\JournalPoster;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Entries of the VAT that no supplier invoice carries: the one the company charges itself (472/477) and the one paid at
 * customs (472 against the bank or creditor that paid it). Without them the settlement would not match the accounts.
 */
final class SpecialVatEntries
{
    public const EVENT = 'special_vat';

    public function __construct(private readonly JournalPoster $poster, private readonly AccountingSynchronizer $accounts) {}

    /** Entry in force for a review: posted and not reversed. */
    public function current(Model $review): ?JournalEntry
    {
        return JournalEntry::whereMorphedTo('source', $review)->where('event', self::EVENT)->where('status', 'posted')
            ->whereDoesntHave('reversal')->first();
    }

    /** A new review replaces the entry of the previous one, on the same date so that no other quarter changes. */
    public function reverse(?Model $review, User $user): void
    {
        $entry = $review ? $this->current($review) : null;
        if (! $entry) {
            return;
        }
        $lines = $entry->lines()->with('account')->get()->map(fn ($line) => ['account_code' => $line->account->code,
            'description' => $line->description, 'debit' => $line->credit, 'credit' => $line->debit])->all();
        $this->poster->post($entry->entry_date->toDateString(), $entry->description, $lines, $user->id, 'reversal', null, 'reversal', $entry);
    }

    /**
     * Null when there is nothing to post or when it accrues in one quarter and is deducted in another: one entry cannot
     * belong to both, so it stays as a manual entry and the accounting check of each quarter asks for it.
     */
    public function selfAssessed(SelfAssessedVatReview $review, User $user): ?JournalEntry
    {
        if ([$review->accrual_year, $review->accrual_quarter] !== [$review->deduction_year, $review->deduction_quarter] || (float) $review->output_vat === 0.0) {
            return null;
        }
        $expense = $review->expense;
        $start = CarbonImmutable::create($review->accrual_year, $review->accrual_quarter * 3 - 2, 1);
        // The invoice date, or the nearest day of the quarter in which the VAT accrued.
        $date = max($start->toDateString(), min($start->endOfQuarter()->toDateString(), $expense->expense_date->toDateString()));
        $deductible = (float) $review->deductible_vat;
        $cost = round((float) $review->output_vat - $deductible, 2);
        $lines = array_values(array_filter([
            $deductible > 0 ? ['account_code' => $this->accounts->vatAccount((float) $review->tax_rate, 'input'), 'debit' => $deductible, 'credit' => 0] : null,
            $cost > 0 ? ['account_code' => $this->accounts->expenseLines($expense)[0][0], 'debit' => $cost, 'credit' => 0] : null,
            ['account_code' => $this->accounts->vatAccount((float) $review->tax_rate, 'output'), 'debit' => 0, 'credit' => (float) $review->output_vat],
        ]));

        return $this->poster->post($date, __('Self-assessed VAT :number', ['number' => $expense->document_number]), $lines, $user->id, 'tax_adjustment', $review, self::EVENT);
    }

    /** Import VAT: deductible part to 472, the rest to the cost, against the account that paid customs. */
    public function import(ImportVatReview $review, LedgerAccount $counterpart, string $date, User $user): JournalEntry
    {
        abort_unless($user->hasRole('admin') && $user->can('manage-tax'), 403);
        $start = CarbonImmutable::create($review->deduction_year, $review->deduction_quarter * 3 - 2, 1);
        if ($date < $start->toDateString() || $date > $start->endOfQuarter()->toDateString()) {
            throw ValidationException::withMessages(['entry_date' => __('The entry must be dated in the quarter in which the VAT is deducted.')]);
        }
        $deductible = (float) $review->deductible_vat;
        $cost = round((float) $review->import_vat - $deductible, 2);
        $lines = array_values(array_filter([
            $deductible > 0 ? ['account_code' => $this->accounts->vatAccount(21.0, 'input'), 'debit' => $deductible, 'credit' => 0] : null,
            $cost > 0 ? ['account_code' => $this->accounts->expenseLines($review->expense)[0][0], 'debit' => $cost, 'credit' => 0] : null,
            ['account_code' => $counterpart->code, 'debit' => 0, 'credit' => (float) $review->import_vat],
        ]));

        return $this->poster->post($date, __('Import VAT :number', ['number' => $review->customs_reference]), $lines, $user->id, 'tax_adjustment', $review, self::EVENT);
    }
}
