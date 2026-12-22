<?php

namespace App\Services\Tax\Calendar;

use App\Models\FiscalObligation;
use App\Models\TaxReturn;
use App\Services\Tax\FiscalWorkspace;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Read-only settlement state of an obligation from its linked declaration, payments and manual forecast.
 * It never writes payments, declarations or forecasts; the cash candidate is informative only.
 */
final class FiscalObligationSettlement
{
    public function __construct(private readonly FiscalWorkspace $fiscal) {}

    public function status(FiscalObligation $obligation): array
    {
        $links = $obligation->links()->where('status', 'active')->with(['taxReturn.payments', 'forecastItem'])->get()->keyBy('target_type');
        $warnings = [];
        $declaration = $this->declaration($obligation, $links->get(FiscalObligationLinks::TAX_RETURN)?->taxReturn, $warnings);
        $deadline = FiscalObligationRegistry::filingDeadline($obligation->model, $obligation->fiscal_year, $obligation->period, $obligation->periodicity);
        if ($obligation->filing_deadline_id !== null && $obligation->filing_deadline_id !== $deadline?->id) {
            $warnings[] = 'deadline_superseded';
        }
        $blockers = [];
        if ($obligation->applicability !== 'applicable') {
            $blockers[] = 'applicability_'.$obligation->applicability;
        }
        if (! $deadline) {
            $blockers[] = 'no_verified_deadline';
        }
        $blockers = [...$blockers, ...match ($declaration['state']) {
            'payable', 'partially_paid' => [],
            'compensate' => ['compensation_without_cash'],
            'refund_requested' => ['refund_without_official_date'],
            'paid', 'refunded', 'zero_result' => ['nothing_outstanding'],
            default => ['declaration_not_filed_with_evidence'],
        }];
        $candidate = $blockers === [] ? ['direction' => 'out', 'amount' => $declaration['outstanding'],
            'date' => $deadline->ends_on->toDateString(), 'deadline_id' => $deadline->id, 'source_url' => $deadline->source_url] : null;
        $forecast = $this->forecast($links->get(FiscalObligationLinks::FORECAST)?->forecastItem, $candidate, $declaration, $warnings);

        return ['obligation_id' => $obligation->id, 'declaration' => $declaration, 'forecast' => $forecast,
            'cash_candidate' => $candidate, 'cash_blockers' => $blockers, 'warnings' => array_values(array_unique($warnings))];
    }

    private function declaration(FiscalObligation $obligation, ?TaxReturn $return, array &$warnings): array
    {
        if ($obligation->model !== '303' || $obligation->periodicity !== 'quarterly') {
            return ['state' => 'link_unavailable', 'tax_return_id' => null, 'outstanding' => null];
        }
        if (! $return) {
            return ['state' => 'no_declaration', 'tax_return_id' => null, 'outstanding' => null];
        }
        $result = BigDecimal::of($return->result);
        $paid = BigDecimal::of($return->paid_amount);
        $base = ['tax_return_id' => $return->id, 'status' => $return->status, 'result' => (string) $return->result,
            'result_option' => $return->result_option, 'paid' => (string) $return->paid_amount, 'outstanding' => null];
        $evidence = $this->fiscal->hasEvidence((object) ['status' => $return->status, 'filed_on' => $return->filed_on?->toDateString(),
            'filing_reference' => $return->filing_reference, 'period_to' => $return->period_to->toDateString()], $return);
        if ($return->status !== 'filed') {
            return ['state' => 'not_filed'] + $base;
        }
        if (! $evidence) {
            return ['state' => 'evidence_pending'] + $base;
        }
        $consistent = match ($return->result_option) {
            'payable' => $result->isPositive(), 'compensate', 'refund' => $result->isNegative(), 'none' => $result->isZero(), default => false,
        };
        $outstanding = $result->abs()->minus($paid);
        if (! $consistent || $paid->isNegative() || $outstanding->isNegative()) {
            $warnings[] = 'declaration_inconsistent';

            return ['state' => 'inconsistent'] + $base;
        }
        if ($return->result_option === 'payable') {
            $recorded = $return->payments->reduce(fn (BigDecimal $sum, $payment) => $sum->plus($payment->amount), BigDecimal::zero());
            if (! $recorded->isEqualTo($paid)) {
                $warnings[] = 'payments_mismatch';
            }
        }
        $amount = (string) $outstanding->toScale(2, RoundingMode::HalfUp);

        return match ($return->result_option) {
            'payable' => ['state' => $outstanding->isZero() ? 'paid' : ($paid->isZero() ? 'payable' : 'partially_paid'), 'outstanding' => $amount] + $base,
            'refund' => ['state' => $outstanding->isZero() ? 'refunded' : 'refund_requested', 'outstanding' => $amount] + $base,
            'compensate' => ['state' => 'compensate'] + $base,
            default => ['state' => 'zero_result'] + $base,
        };
    }

    private function forecast(?object $item, ?array $candidate, array $declaration, array &$warnings): ?array
    {
        if (! $item) {
            return null;
        }
        $view = ['id' => $item->id, 'direction' => $item->direction, 'amount' => (string) $item->amount,
            'due_on' => $item->due_on?->toDateString(), 'status' => $item->status];
        if ($item->status !== 'planned') {
            return $view;
        }
        if ($candidate) {
            $warnings[] = 'possible_double_count';
            if (! BigDecimal::of($item->amount)->isEqualTo($candidate['amount'])) {
                $warnings[] = 'forecast_amount_differs';
            }
            if ($view['due_on'] !== $candidate['date']) {
                $warnings[] = 'forecast_date_differs';
            }
        }
        $expected = match ($declaration['state']) {
            'payable', 'partially_paid' => 'out', 'refund_requested' => 'in', default => null,
        };
        if ($expected !== null && $item->direction !== $expected) {
            $warnings[] = 'forecast_direction_differs';
        }
        if (in_array($declaration['state'], ['paid', 'refunded', 'compensate', 'zero_result'], true)) {
            $warnings[] = 'forecast_without_outstanding_amount';
        }

        return $view;
    }
}
