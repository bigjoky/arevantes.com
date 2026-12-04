<?php

namespace App\Services\Finance;

use App\Models\FiscalObligationLink;
use App\Models\TaxReturn;
use App\Services\Tax\Calendar\FiscalObligationSettlement;
use App\Services\Tax\FiscalWorkspace;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

class FiscalTreasuryPlanning
{
    public function __construct(private FiscalWorkspace $fiscal, private FiscalObligationSettlement $settlement) {}

    /** Registered VAT results, not a forecast or a calculation of available tax credits. */
    public function forYear(int $year): array
    {
        $returns = TaxReturn::where('tax_type', 'vat')->where('year', $year)->orderByDesc('quarter')->get();
        $links = FiscalObligationLink::with('obligation')->where('status', 'active')->whereIn('tax_return_id', $returns->pluck('id'))
            ->get()->keyBy('tax_return_id');
        $rows = $returns->map(function (TaxReturn $return) use ($links) {
            $obligation = $links->get($return->id)?->obligation;
            $result = BigDecimal::of($return->result);
            $paid = BigDecimal::of($return->paid_amount);
            $option = $return->result_option;
            $cashKind = $result->isGreaterThan('0') && $option === 'payable' ? 'payment'
                : ($result->isLessThan('0') && $option === 'refund' ? 'refund' : null);
            $evidence = $this->fiscal->hasEvidence((object) [
                'status' => $return->status, 'filed_on' => $return->filed_on?->toDateString(),
                'filing_reference' => $return->filing_reference, 'period_to' => $return->period_to->toDateString(),
            ], $return);
            $valid = $cashKind && $return->status === 'filed' && $evidence
                && ! $paid->isNegative() && $paid->isLessThanOrEqualTo($result->abs());

            return [
                'id' => $return->id, 'period' => $return->quarter.'T '.$return->year,
                'status' => $return->status === 'filed' && ! $evidence ? 'evidence_pending' : $return->status,
                'result' => $return->result, 'resultOption' => $option, 'paid' => $return->paid_amount,
                'cashKind' => $cashKind, 'outstanding' => $valid ? (string) $result->abs()->minus($paid)->toScale(2, RoundingMode::HalfUp) : null,
                'href' => '/fiscal/declaraciones/303/'.$return->id,
                // Additive contract for the pending design: obligation, verified date and settlement state.
                'obligation' => $obligation ? $this->settlement->status($obligation) + [
                    'model' => $obligation->model, 'period' => $obligation->period, 'fiscal_year' => $obligation->fiscal_year,
                    'applicability' => $obligation->applicability] : null,
            ];
        });

        return ['rows' => $rows, 'scope' => $year];
    }
}
