<?php

namespace App\Services\Tax\Calendar;

use App\Models\CompanyProfile;
use App\Models\FiscalCalendarDeadline;
use App\Models\FiscalObligation;
use App\Models\User;

/**
 * Read-only view of official deadlines and registered obligations. Cash events are informative candidates
 * derived by FiscalObligationSettlement; nothing is written to treasury and nothing is ready for filing or payment.
 */
final class FiscalObligationCalendar
{
    public function __construct(private readonly FiscalObligationRegistry $registry, private readonly FiscalCalendarLoader $loader,
        private readonly FiscalObligationSettlement $settlement) {}

    public function overview(int $calendarYear, User $user): array
    {
        abort_unless($user->can('manage-tax'), 403);
        $deadlines = FiscalCalendarDeadline::where(['calendar_year' => $calendarYear, 'status' => 'published'])
            ->orderBy('model')->orderBy('fiscal_year')->orderBy('periodicity')->orderBy('period')->get();
        $base = ['calendar_year' => $calendarYear, 'ready' => false, 'cash_events' => [], 'treasury_link' => 'read_only'];
        if ($deadlines->isEmpty()) {
            return $base + ['available' => false,
                'reason' => $this->loader->isPublished($calendarYear) ? 'not_loaded' : 'not_published_by_aeat',
                'entries' => [], 'unavailable_models' => FiscalObligationRegistry::models()];
        }
        $company = CompanyProfile::first();
        $obligations = $company ? FiscalObligation::where('company_profile_id', $company->id)->get()
            ->keyBy(fn ($o) => "{$o->model}|{$o->fiscal_year}|{$o->period}|{$o->periodicity}") : collect();
        $entries = $deadlines->groupBy(fn ($d) => "{$d->model}|{$d->fiscal_year}|{$d->period}|{$d->periodicity}")
            ->map(function ($group, $key) use ($company, $obligations) {
                $first = $group->first();
                $obligation = $obligations->get($key);
                $settlement = $obligation ? $this->settlement->status($obligation) : null;
                $applicability = $obligation?->applicability
                    ?? ($company ? $this->registry->applicability($company, $first->model, $first->fiscal_year)[0] : 'pending_census');

                return ['model' => $first->model, 'fiscal_year' => $first->fiscal_year, 'period' => $first->period,
                    'periodicity' => $first->periodicity, 'applicability' => $applicability,
                    'filing' => $this->deadline($group->firstWhere('deadline_kind', 'filing')),
                    'direct_debit' => $this->deadline($group->firstWhere('deadline_kind', 'direct_debit')),
                    'obligation' => $obligation ? ['id' => $obligation->id, 'status' => $obligation->status,
                        'filing_deadline_id' => $obligation->filing_deadline_id,
                        'deadline_superseded' => $obligation->filing_deadline_id !== null
                            && $obligation->filing_deadline_id !== $group->firstWhere('deadline_kind', 'filing')?->id,
                        'settlement' => $settlement] : null,
                    'cash_event' => $settlement['cash_candidate'] ?? null];
            })->values()->all();

        $cashEvents = array_values(array_filter(array_map(fn ($e) => $e['cash_event'] ? $e['cash_event'] + [
            'model' => $e['model'], 'fiscal_year' => $e['fiscal_year'], 'period' => $e['period']] : null, $entries)));

        return ['cash_events' => $cashEvents] + $base + ['available' => true, 'reason' => null, 'entries' => $entries,
            'unavailable_models' => array_values(array_diff(FiscalObligationRegistry::models(), $deadlines->pluck('model')->unique()->all()))];
    }

    /** Null means "not available" in the official source, never "no deadline". */
    private function deadline(?FiscalCalendarDeadline $deadline): ?array
    {
        return $deadline ? ['id' => $deadline->id, 'starts_on' => $deadline->starts_on?->toDateString(),
            'ends_on' => $deadline->ends_on->toDateString(), 'condition' => $deadline->condition,
            'verified' => $deadline->condition === null, 'source_url' => $deadline->source_url,
            'source_updated_on' => $deadline->source_updated_on?->toDateString(), 'catalog_version' => $deadline->catalog_version] : null;
    }
}
