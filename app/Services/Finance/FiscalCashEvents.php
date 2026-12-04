<?php

namespace App\Services\Finance;

use App\Models\CompanyProfile;
use App\Models\FiscalObligation;
use App\Services\Tax\Calendar\FiscalObligationLinks;
use App\Services\Tax\Calendar\FiscalObligationSettlement;

/**
 * Single source for fiscal cash in treasury: the verified cash candidates of open obligations and the
 * planned manual forecasts they replace. Read-only; it never writes forecasts, payments or declarations.
 */
final class FiscalCashEvents
{
    public function __construct(private readonly FiscalObligationSettlement $settlement) {}

    /** @return array{available: bool, events: list<array<string, mixed>>, replaced_forecast_ids: list<int>} */
    public function current(): array
    {
        // A single company is the only supported scope: several profiles cannot be told apart in treasury.
        if (CompanyProfile::count() !== 1) {
            return ['available' => false, 'events' => [], 'replaced_forecast_ids' => []];
        }
        $events = [];
        $replaced = [];
        FiscalObligation::where('status', 'open')
            ->whereHas('links', fn ($q) => $q->where(['status' => 'active', 'target_type' => FiscalObligationLinks::TAX_RETURN]))
            ->orderBy('fiscal_year')->orderBy('period')->get()
            ->each(function (FiscalObligation $obligation) use (&$events, &$replaced) {
                $status = $this->settlement->status($obligation);
                if (! $status['cash_candidate']) {
                    return;
                }
                $events[] = $status['cash_candidate'] + ['obligation_id' => $obligation->id, 'model' => $obligation->model,
                    'fiscal_year' => $obligation->fiscal_year, 'period' => $obligation->period,
                    'tax_return_id' => $status['declaration']['tax_return_id'],
                    'replaces_forecast_id' => ($status['forecast']['status'] ?? null) === 'planned' ? $status['forecast']['id'] : null];
                if ($events[array_key_last($events)]['replaces_forecast_id'] !== null) {
                    $replaced[] = $status['forecast']['id'];
                }
            });

        return ['available' => true, 'events' => $events, 'replaced_forecast_ids' => $replaced];
    }
}
