<?php

namespace App\Services\Tax;

use App\Models\FiledTaxDeclaration;
use App\Models\FiscalYear;
use App\Models\TaxReturn;
use App\Models\User;
use App\Services\Finance\ReceivedInvoiceNumbering;
use App\Services\Tax\Calendar\FiscalObligationSync;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * One registration per filed declaration. The AEAT receipt is recorded once and, for an original quarterly 303, it also
 * files the settlement: the period is protected, its entry posted, the payment enabled and the VAT to compensate passed
 * to the next quarter. What was filed is a fact: when the books do not explain it the receipt is recorded all the same
 * and the entry stays pending with the reasons, never forced.
 */
final class VatFiling
{
    public function __construct(private readonly FiledDeclarationRegistry $registry, private readonly VatSettlement $settlement,
        private readonly VatReport $report, private readonly FiscalObligationSync $obligations,
        private readonly ReceivedInvoiceNumbering $numbering) {}

    /** @return array{filing: FiledTaxDeclaration, return: ?TaxReturn, issues: list<string>, numbered: int} */
    public function record(array $data, UploadedFile $receipt, User $user): array
    {
        abort_unless($user->hasRole('admin') && $user->can('manage-tax'), 403);
        $files = ($data['model'] ?? null) === '303' && ($data['filing_kind'] ?? null) === 'original' && preg_match('/^[1-4]T$/D', (string) ($data['period'] ?? ''));
        if ($files) {
            $this->validate($data);
        }
        $filing = null;
        try {
            return DB::transaction(function () use ($data, $receipt, $user, $files, &$filing) {
                // Same order as every fiscal writer: the year first.
                $files && FiscalYear::where('year', (int) $data['fiscal_year'])->lockForUpdate()->first();
                $filing = $this->registry->record($data, $receipt, $user);
                if (! $files) {
                    return ['filing' => $filing, 'return' => null, 'issues' => [], 'numbered' => 0];
                }
                [$return, $issues] = $this->file($filing, $data['negative_result_option'] ?? null, $user);
                $this->obligations->link($return->refresh(), $user);

                return ['filing' => $filing, 'return' => $return, 'issues' => $issues,
                    // The filed quarter admits no more documents: its received invoices take their numbers now.
                    'numbered' => $this->numbering->numberFiledQuarters((int) $data['fiscal_year'])];
            });
        } catch (\Throwable $exception) {
            // The registry removes the receipt when it fails itself; this covers what follows it.
            $filing && Storage::disk(config('filesystems.private'))->delete($filing->receipt_path);

            throw $exception;
        }
    }

    /** Posts the entry of a filed quarter that could not be posted when it was recorded. */
    public function complete(TaxReturn $return, User $user): void
    {
        DB::transaction(function () use ($return, $user) {
            FiscalYear::where('year', $return->year)->lockForUpdate()->firstOrFail();
            $return = TaxReturn::lockForUpdate()->findOrFail($return->id);
            abort_unless($return->status === 'filed' && ! $return->journal_entry_id && $return->filing, 422);
            [$evidence, $issues] = $this->evidence($return->year, $return->quarter, $return->filing->boxes);
            if ($issues !== []) {
                throw ValidationException::withMessages(['settlement' => implode(' ', $issues)]);
            }
            $option = $return->result_option;
            $this->settlement->postEntry($return, $evidence, $user->id);
            $return->update(['result_option' => $option]);
        });
    }

    /** Reasons that keep the entry of a filed quarter pending today. */
    public function issues(TaxReturn $return): array
    {
        return $return->status === 'filed' && ! $return->journal_entry_id && $return->filing
            ? $this->evidence($return->year, $return->quarter, $return->filing->boxes)[1] : [];
    }

    private function validate(array $data): void
    {
        $result = $data['boxes']['71'] ?? null;
        if (! is_string($result) || ! preg_match('/^-?\d{1,12}(\.\d{1,2})?$/D', $result)) {
            throw ValidationException::withMessages(['boxes' => __('Type box 71 of the receipt: it is the amount to pay or to compensate.')]);
        }
        if (! BigDecimal::of($result)->isNegative()) {
            return;
        }
        $option = $data['negative_result_option'] ?? null;
        if ($option === 'refund' && $data['period'] !== '4T') {
            throw ValidationException::withMessages(['negative_result_option' => __('A VAT refund outside the final period requires monthly REDEME treatment, which is not configured in this module.')]);
        }
        if ($data['period'] === '4T' && ! in_array($option, ['compensate', 'refund'], true)) {
            throw ValidationException::withMessages(['negative_result_option' => __('Choose whether the fourth quarter is compensated or refunded.')]);
        }
    }

    /** @return array{0: TaxReturn, 1: list<string>} */
    private function file(FiledTaxDeclaration $filing, ?string $option, User $user): array
    {
        [$year, $quarter, $boxes] = [(int) $filing->fiscal_year, (int) $filing->period[0], $filing->boxes];
        $return = TaxReturn::where(['tax_type' => 'vat', 'year' => $year, 'quarter' => $quarter])->lockForUpdate()->first();
        $due = BigDecimal::of($boxes['71']);
        $refund = $due->isNegative() && $option === 'refund';
        if ($return?->status === 'filed') {
            // Filed before both registers were joined: the receipt is linked and nothing already recorded changes.
            $return->update(['filed_tax_declaration_id' => $filing->id,
                'carried_out' => VatCarryForward::out($boxes, $return->result_option === 'refund')]);

            return [$return, BigDecimal::of($return->due())->isEqualTo($due) ? [] : [__('The amount of the receipt differs from the settlement already filed.')]];
        }
        if ($return?->status === 'prepared') {
            $issues = BigDecimal::of($return->due())->isEqualTo($due) ? []
                : [__('The settlement entry already posted does not match box 71 of the receipt. Review it in accounting.')];
        } else {
            [$evidence, $issues] = $this->evidence($year, $quarter, $boxes);
            $start = CarbonImmutable::create($year, ($quarter - 1) * 3 + 1, 1);
            $summary = $evidence['summary'];
            $return ??= new TaxReturn(['tax_type' => 'vat', 'year' => $year, 'quarter' => $quarter, 'period_from' => $start->toDateString(),
                'period_to' => $start->endOfQuarter()->toDateString()]);
            $return->fill(['status' => 'approved', 'settlement_status' => 'unposted', 'output_vat' => $boxes['27'] ?? $summary['outputVat'],
                'input_vat' => $boxes['45'] ?? $summary['deductibleVat'], 'result' => $boxes['46'] ?? $summary['result'],
                'carried_in' => $boxes['110'] ?? $evidence['entry']['carry']['amount'], 'carried_applied' => $boxes['78'] ?? $evidence['entry']['carry']['applied'],
                'snapshot' => [...$evidence, 'review_history' => $return->snapshot['review_history'] ?? []],
                'prepared_by' => $return->prepared_by ?? $user->id, 'prepared_at' => $return->prepared_at ?? now()])->save();
            if ($issues === [] && $evidence['entry']['lines'] !== []) {
                $this->settlement->postEntry($return, $evidence, $user->id);
            }
        }
        $resultOption = $due->isPositive() ? 'payable' : ($due->isZero() ? 'none' : ($refund ? 'refund' : 'compensate'));
        $remaining = (string) BigDecimal::max(BigDecimal::zero(), BigDecimal::of((string) $return->carried_in)->minus((string) $return->carried_applied));
        $return->update(['status' => 'filed', 'result_option' => $resultOption, 'declared_due' => (string) $due->toScale(2),
            'settlement_status' => ['payable' => 'pending', 'none' => 'settled', 'refund' => 'pending_refund', 'compensate' => 'carried_forward'][$resultOption],
            'carried_out' => VatCarryForward::out($boxes, $refund, $remaining), 'filed_tax_declaration_id' => $filing->id,
            'filing_reference' => $filing->receipt_number, 'filed_on' => $filing->filed_on->toDateString(), 'filed_by' => $user->id,
            'receipt_path' => $filing->receipt_path, 'receipt_original_name' => $filing->receipt_original_name, 'receipt_sha256' => $filing->receipt_sha256]);

        return [$return, $issues];
    }

    /** The entry the books give for a receipt, and why it cannot be posted. @return array{0: array, 1: list<string>} */
    private function evidence(int $year, int $quarter, array $boxes): array
    {
        $data = $this->report->make($year, $quarter);
        $evidence = $this->settlement->evidence($data, $boxes['78'] ?? null);
        $entry = $evidence['entry'];
        $same = fn (string $box, mixed $amount) => ! isset($boxes[$box]) || BigDecimal::of($boxes[$box])->isEqualTo(BigDecimal::ofUnscaledValue((int) round((float) $amount * 100), 2));
        $issues = [];
        if (! $same('46', $data['summary']['result']) || ! $same('71', $entry['due'])) {
            $issues[] = __('The books of the quarter do not give the result of the receipt.');
        }
        // A quarter without activity has no entry to post.
        $empty = $entry['lines'] === [] && (float) $entry['due'] === 0.0;
        foreach ($empty ? [] : $entry['checks'] as $check) {
            if (! $check['passed']) {
                $issues[] = __('Pending check: :check.', ['check' => __($check['label'])]);
            }
        }

        return [$evidence, $issues];
    }
}
