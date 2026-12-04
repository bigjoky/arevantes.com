<?php

namespace Tests\Feature;

use App\Models\CompanyCensusVersion;
use App\Models\CompanyProfile;
use App\Models\FinancialForecastItem;
use App\Models\FiscalObligation;
use App\Models\FiscalYear;
use App\Models\TaxReturn;
use App\Models\TaxReturnPayment;
use App\Models\User;
use App\Services\Finance\TreasuryForecast;
use App\Services\Tax\Calendar\FiscalCalendarLoader;
use App\Services\Tax\Calendar\FiscalObligationLinks;
use App\Services\Tax\Calendar\FiscalObligationRegistry;
use App\Services\Tax\CompanyCensus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FiscalTreasuryForecastTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['filesystems.private' => 'local']);
        Storage::disk('local')->put('receipt.pdf', 'receipt');
        $this->travelTo('2026-04-05 10:00:00');
        app(FiscalCalendarLoader::class)->load(2026);
        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    private function census(): void
    {
        $company = CompanyProfile::firstOrFail();
        CompanyCensusVersion::create(['company_profile_id' => $company->id, 'year' => 2026, 'status' => 'reviewed',
            'settings' => ['model303' => 'yes', 'vat_regime' => 'general', 'periodicity' => 'quarterly', 'territory' => 'common',
                'cash_accounting' => 'no', 'cash_recipient' => 'no', 'prorrata' => 'none', 'redeme' => 'no', 'sii' => 'no'],
            'company_snapshot' => app(CompanyCensus::class)->identity($company), 'company_fingerprint' => app(CompanyCensus::class)->fingerprint($company),
            'author_name' => 'Synthetic reviewer', 'source_reference' => 'Synthetic census', 'reason' => 'Synthetic census for tests']);
    }

    /** A filed 1T 2026 VAT return linked to its obligation and to a planned manual forecast. */
    private function scenario(): array
    {
        $obligation = app(FiscalObligationRegistry::class)->register(['model' => '303', 'fiscal_year' => 2026, 'period' => '1T',
            'periodicity' => 'quarterly', 'reason' => 'Synthetic obligation'], $this->admin);
        $return = TaxReturn::create(['tax_type' => 'vat', 'year' => 2026, 'quarter' => 1, 'period_from' => '2026-01-01',
            'period_to' => '2026-03-31', 'status' => 'filed', 'output_vat' => '0.00', 'input_vat' => '0.00', 'result' => '100.00',
            'result_option' => 'payable', 'paid_amount' => '0.00', 'snapshot' => [], 'prepared_at' => now(), 'filed_on' => '2026-04-03',
            'filing_reference' => 'SYNTHETIC-REF', 'receipt_path' => 'receipt.pdf', 'receipt_sha256' => hash('sha256', 'receipt')]);
        $linked = $this->forecast('Manual VAT estimate', '90.00', '2026-04-30');
        $links = app(FiscalObligationLinks::class);
        $links->link($obligation, FiscalObligationLinks::TAX_RETURN, $return->id, 'Synthetic link', $this->admin);
        $links->link($obligation, FiscalObligationLinks::FORECAST, $linked->id, 'Synthetic link', $this->admin);

        return [$obligation, $return, $linked, $this->forecast('Unlinked tax estimate', '50.00', '2026-04-25')];
    }

    private function forecast(string $description, string $amount, string $due): FinancialForecastItem
    {
        return FinancialForecastItem::create(['direction' => 'out', 'category' => 'taxes', 'description' => $description,
            'amount' => $amount, 'due_on' => $due, 'probability' => 50, 'status' => 'planned']);
    }

    private function events(array $forecast): Collection
    {
        return $forecast['weeks']->flatMap(fn ($week) => $week['events']);
    }

    public function test_a_filed_debt_enters_once_in_every_scenario_and_replaces_only_its_linked_forecast(): void
    {
        $this->census();
        [$obligation, , $linked, $unlinked] = $this->scenario();
        $before = [$linked->fresh()->getAttributes(), $unlinked->fresh()->getAttributes()];

        foreach (['probable', 'conservative'] as $scenario) {
            $forecast = app(TreasuryForecast::class)->build(2026, $scenario, exact: true);
            $events = $this->events($forecast);
            $fiscal = $events->where('sourceType', 'fiscal_obligation');
            $this->assertCount(1, $fiscal);
            $this->assertSame(['2026-04-20', 'out', '100.00', $obligation->id, 'Modelo 303 1T 2026'],
                array_values(collect($fiscal->first())->only(['date', 'direction', 'amount', 'sourceId', 'label'])->all()));
            $this->assertNotContains($linked->id, $events->where('sourceType', 'forecast_item')->pluck('sourceId')->all());
            if ($scenario === 'probable') {
                $this->assertSame([$unlinked->id], $events->where('sourceType', 'forecast_item')->pluck('sourceId')->all());
            }
            $this->assertSame([$linked->id], $forecast['fiscal']['replacedForecastItems']);
        }
        $legacy = app(TreasuryForecast::class)->build(2026);
        $this->assertSame(100.0, $this->events($legacy)->firstWhere('sourceType', 'fiscal_obligation')['amount']);
        $this->assertSame($before, [$linked->fresh()->getAttributes(), $unlinked->fresh()->getAttributes()]);
        $this->assertSame(0, TaxReturnPayment::count());
    }

    public function test_without_a_cash_candidate_the_linked_manual_forecast_still_counts(): void
    {
        [, $return, $linked] = $this->scenario();
        $forecast = app(TreasuryForecast::class)->build(2026, exact: true);
        $this->assertSame(0, $this->events($forecast)->where('sourceType', 'fiscal_obligation')->count());
        $this->assertContains($linked->id, $this->events($forecast)->where('sourceType', 'forecast_item')->pluck('sourceId')->all());
        $this->assertSame([], $forecast['fiscal']['replacedForecastItems']);

        $this->census();
        FiscalObligation::query()->update(['applicability' => 'applicable']);
        $return->update(['paid_amount' => '100.00']);
        TaxReturnPayment::create(['tax_return_id' => $return->id, 'paid_on' => '2026-04-04', 'amount' => '100.00', 'method' => 'direct_debit']);
        $this->assertSame([], app(TreasuryForecast::class)->build(2026, exact: true)['fiscal']['replacedForecastItems']);
    }

    public function test_an_overdue_debt_moves_to_today_and_a_debt_beyond_the_horizon_replaces_nothing(): void
    {
        $this->census();
        [, , $linked] = $this->scenario();
        $this->travelTo('2026-04-25 10:00:00');
        $event = $this->events(app(TreasuryForecast::class)->build(2026, exact: true))->firstWhere('sourceType', 'fiscal_obligation');
        $this->assertSame(['2026-04-25', 'Modelo 303 1T 2026 (vencido)'], [$event['date'], $event['label']]);

        $this->travelTo('2026-01-10 10:00:00');
        $linked->update(['due_on' => '2026-03-30']);
        $forecast = app(TreasuryForecast::class)->build(2026, exact: true);
        $this->assertSame(0, $this->events($forecast)->where('sourceType', 'fiscal_obligation')->count());
        $this->assertContains($linked->id, $this->events($forecast)->where('sourceType', 'forecast_item')->pluck('sourceId')->all());
    }

    public function test_other_years_and_several_companies_receive_no_fiscal_events(): void
    {
        $this->census();
        $this->scenario();
        $this->assertSame(0, app(TreasuryForecast::class)->build(2025, exact: true)['fiscal']['events']);
        CompanyProfile::create(['legal_name' => 'Segunda empresa sintética', 'tax_id' => 'B00000001']);
        $forecast = app(TreasuryForecast::class)->build(2026, exact: true);
        $this->assertFalse($forecast['fiscal']['available']);
        $this->assertSame(0, $this->events($forecast)->where('sourceType', 'fiscal_obligation')->count());
    }

    public function test_the_finance_workspace_exposes_the_same_count_and_the_obligation_state(): void
    {
        FiscalYear::updateOrCreate(['year' => 2026], ['starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'status' => 'open']);
        $this->census();
        [$obligation, $return] = $this->scenario();
        $this->actingAs($this->admin)->get('/finance?area=forecasts')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('fiscalPlanning.replacedForecasts', 1)
            ->where('fiscalPlanning.fiscalEvents', 1)
            ->where('fiscalPlanning.rows.0.id', $return->id)
            ->where('fiscalPlanning.rows.0.obligation.obligation_id', $obligation->id)
            ->where('fiscalPlanning.rows.0.obligation.cash_candidate.date', '2026-04-20')
            ->where('fiscalPlanning.rows.0.obligation.warnings', ['possible_double_count', 'forecast_amount_differs', 'forecast_date_differs']));
    }
}
