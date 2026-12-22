<?php

namespace App\Services\Finance;

use App\Models\FinancialBudget;
use App\Models\FinancialCategory;
use App\Models\FinancialForecastItem;
use App\Models\JournalLine;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class FinancialTaxonomyComparison
{
    public function __construct(private CashFlowActuals $cash) {}

    /** @return array{rows: Collection<int, array<string, mixed>>, selectedCategory: ?array<string, mixed>, evidence: Collection<int, array<string, mixed>>} */
    public function build(int $year, ?int $selectedCategoryId = null, ?Collection $cashRows = null): array
    {
        $start = CarbonImmutable::create($year, 1, 1)->startOfDay();
        $end = $start->endOfYear();
        $categories = FinancialCategory::query()->orderBy('reporting_group')->orderBy('name')->get();
        $budgets = FinancialBudget::query()
            ->where('year', $year)
            ->whereNotNull('financial_category_id')
            ->selectRaw('financial_category_id, sum(amount) as total')
            ->groupBy('financial_category_id')
            ->pluck('total', 'financial_category_id');
        $forecasts = FinancialForecastItem::query()
            ->where('status', '!=', 'cancelled')
            ->whereBetween('due_on', [$start->toDateString(), $end->toDateString()])
            ->whereNotNull('financial_category_id')
            ->selectRaw('financial_category_id, sum(coalesce(baseline_amount, amount)) as total')
            ->groupBy('financial_category_id')
            ->pluck('total', 'financial_category_id');
        $actuals = JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->join('ledger_accounts', 'ledger_accounts.id', '=', 'journal_lines.ledger_account_id')
            ->whereBetween('journal_entries.entry_date', [$start->toDateString(), $end->toDateTimeString()])
            ->where('journal_entries.status', 'posted')
            ->whereNotIn('journal_entries.entry_kind', ['closing', 'closing_reversal'])
            ->whereNotNull('ledger_accounts.financial_category_id')
            ->whereIn('ledger_accounts.type', ['income', 'expense'])
            ->selectRaw("ledger_accounts.financial_category_id, sum(case when ledger_accounts.type = 'income' then journal_lines.credit - journal_lines.debit else journal_lines.debit - journal_lines.credit end) as total")
            ->groupBy('ledger_accounts.financial_category_id')
            ->pluck('total', 'ledger_accounts.financial_category_id');

        $cashRows ??= $this->cash->forYear($year);
        $cashTotals = $this->cash->totals($cashRows, $categories);
        $categories->whereIn('reporting_group', ['cash_in', 'cash_out'])->each(function (FinancialCategory $category) use ($actuals, $cashTotals) {
            $actuals[$category->id] = $cashTotals[$category->code] ?? 0;
        });

        $rows = $categories->map(function (FinancialCategory $category) use ($year, $budgets, $forecasts, $actuals) {
            $budget = round((float) ($budgets[$category->id] ?? 0), 2);
            $forecast = round((float) ($forecasts[$category->id] ?? 0), 2);
            $actual = round((float) ($actuals[$category->id] ?? 0), 2);

            return [
                'id' => $category->id,
                'code' => $category->code,
                'name' => $category->name,
                'reportingGroup' => $category->reporting_group,
                'isActive' => $category->is_active,
                'budget' => $budget,
                'forecast' => $forecast,
                'actual' => $actual,
                'budgetVariance' => round($actual - $budget, 2),
                'forecastVariance' => round($actual - $forecast, 2),
                'actualHref' => in_array($category->reporting_group, ['revenue', 'costs'], true)
                    ? '/accounting?year='.$year.'&financial_category='.$category->id
                    : '/finance?area=budget&year='.$year.'&taxonomy='.$category->id.'#taxonomy-evidence',
            ];
        })->filter(fn (array $row) => $row['isActive'] || $row['budget'] != 0 || $row['forecast'] != 0 || $row['actual'] != 0)->values();
        $selected = $selectedCategoryId ? $categories->firstWhere('id', $selectedCategoryId) : null;

        return [
            'rows' => $rows,
            'selectedCategory' => $selected ? ['id' => $selected->id, 'code' => $selected->code, 'name' => $selected->name, 'reportingGroup' => $selected->reporting_group] : null,
            'evidence' => $selected ? $this->evidence($selected, $cashRows) : collect(),
        ];
    }

    /** @return Collection<int, array<string, mixed>> */
    private function evidence(FinancialCategory $category, Collection $cashRows): Collection
    {
        $sign = $category->reporting_group === 'cash_out' ? -1 : 1;

        return $cashRows->where('category', $category->code)->sortByDesc('date')->take(200)->values()->map(fn (array $row) => [
            'id' => $row['id'],
            'date' => $row['date'],
            'reference' => $row['reference'],
            'description' => $row['description'],
            'amount' => round($sign * $row['net'], 2) + 0.0,
            'href' => $row['href'],
        ]);
    }
}
