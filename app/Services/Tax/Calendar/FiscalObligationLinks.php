<?php

namespace App\Services\Tax\Calendar;

use App\Models\FinancialForecastItem;
use App\Models\FiscalObligation;
use App\Models\FiscalObligationEvent;
use App\Models\FiscalObligationLink;
use App\Models\TaxReturn;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Explicit, audited links between an obligation and its declaration or a manual forecast. Targets are never modified. */
final class FiscalObligationLinks
{
    public const TAX_RETURN = 'tax_return';

    public const FORECAST = 'forecast_item';

    public function link(FiscalObligation $obligation, string $type, int $targetId, string $reason, User $user): FiscalObligationLink
    {
        $this->authorize($type, $user);
        if (! filled($reason)) {
            $this->fail('reason', 'Explain the reason for the link.');
        }

        return DB::transaction(function () use ($obligation, $type, $targetId, $reason, $user) {
            $obligation = FiscalObligation::lockForUpdate()->findOrFail($obligation->id);
            if ($obligation->status !== 'open') {
                $this->fail('obligation', 'The obligation is not open.');
            }
            [$column, $snapshot] = $type === self::TAX_RETURN
                ? ['tax_return_id', $this->checkReturn($obligation, $targetId)]
                : ['financial_forecast_item_id', $this->checkForecast($targetId)];
            if ($obligation->links()->where(['status' => 'active', 'target_type' => $type])->exists()) {
                $this->fail('target', 'The obligation already has an active link of this type.');
            }
            if (FiscalObligationLink::where(['status' => 'active', $column => $targetId])->exists()) {
                $this->fail('target', 'The record is already linked to another obligation.');
            }
            $link = FiscalObligationLink::create(['fiscal_obligation_id' => $obligation->id, 'target_type' => $type,
                $column => $targetId, 'status' => 'active', 'created_by' => $user->id, 'author_name' => $user->name, 'reason' => $reason]);
            $this->event($obligation, 'linked', ['link_id' => $link->id, 'target_type' => $type, 'target_id' => $targetId,
                'target' => $snapshot, 'reason' => $reason], $user);

            return $link;
        });
    }

    public function release(FiscalObligationLink $link, string $reason, User $user): FiscalObligationLink
    {
        $this->authorize($link->target_type, $user);
        if (! filled($reason)) {
            $this->fail('reason', 'Explain the reason for the link.');
        }

        return DB::transaction(function () use ($link, $reason, $user) {
            $link = FiscalObligationLink::lockForUpdate()->findOrFail($link->id);
            if ($link->status !== 'active') {
                $this->fail('target', 'The link is no longer active.');
            }
            $link->update(['status' => 'released', 'released_at' => now(), 'released_by' => $user->id, 'release_reason' => $reason]);
            $this->event($link->obligation, 'unlinked', ['link_id' => $link->id, 'target_type' => $link->target_type,
                'target_id' => $link->tax_return_id ?? $link->financial_forecast_item_id, 'reason' => $reason], $user);

            return $link;
        });
    }

    private function checkReturn(FiscalObligation $obligation, int $id): array
    {
        $return = TaxReturn::lockForUpdate()->find($id);
        // TaxReturn only records quarterly VAT: other models and monthly 303 have no declaration in the ERP.
        if (! $return || $obligation->model !== '303' || $obligation->periodicity !== 'quarterly' || $return->tax_type !== 'vat'
            || (int) $return->year !== $obligation->fiscal_year || (int) $return->quarter !== (int) $obligation->period[0]) {
            $this->fail('target', 'The declaration does not correspond to the obligation model and period.');
        }

        return $return->only(['tax_type', 'year', 'quarter', 'status', 'result', 'result_option', 'paid_amount']);
    }

    private function checkForecast(int $id): array
    {
        $item = FinancialForecastItem::lockForUpdate()->find($id);
        // Only a single, still planned manual item can stand for one obligation.
        if (! $item || $item->status !== 'planned' || $item->recurrence !== null
            || $item->planning_scenario_request_id !== null || $item->maintenance_plan_id !== null) {
            $this->fail('target', 'Only a planned, non-recurring manual forecast can be linked.');
        }

        return ['direction' => $item->direction, 'amount' => (string) $item->amount, 'due_on' => $item->due_on?->toDateString(), 'status' => $item->status];
    }

    private function authorize(string $type, User $user): void
    {
        abort_unless(in_array($type, [self::TAX_RETURN, self::FORECAST], true), 422);
        abort_unless($user->hasRole('admin') && $user->can('manage-tax')
            && ($type !== self::FORECAST || $user->can('manage-treasury')), 403);
    }

    private function event(FiscalObligation $obligation, string $event, array $payload, User $user): void
    {
        FiscalObligationEvent::create(['fiscal_obligation_id' => $obligation->id, 'event' => $event, 'payload' => $payload,
            'user_id' => $user->id, 'author_name' => $user->name]);
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => __($message)]);
    }
}
