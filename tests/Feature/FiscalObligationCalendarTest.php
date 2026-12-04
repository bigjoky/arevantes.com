<?php

namespace Tests\Feature;

use App\Models\CompanyCensusVersion;
use App\Models\CompanyProfile;
use App\Models\FinancialForecastItem;
use App\Models\FiscalCalendarDeadline;
use App\Models\FiscalObligation;
use App\Models\FiscalObligationEvent;
use App\Models\TaxReturn;
use App\Models\User;
use App\Services\Tax\Calendar\AeatCalendar2026;
use App\Services\Tax\Calendar\FiscalCalendarLoader;
use App\Services\Tax\Calendar\FiscalObligationCalendar;
use App\Services\Tax\Calendar\FiscalObligationRegistry;
use App\Services\Tax\CompanyCensus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class FiscalObligationCalendarTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function register(array $data, ?User $user = null): FiscalObligation
    {
        return app(FiscalObligationRegistry::class)->register($data + ['reason' => 'Synthetic obligation for tests'], $user ?? $this->admin());
    }

    private function entry(array $overview, string $model, int $year, string $period, string $periodicity): array
    {
        return collect($overview['entries'])->sole(fn ($e) => $e['model'] === $model && $e['fiscal_year'] === $year
            && $e['period'] === $period && $e['periodicity'] === $periodicity);
    }

    private function reviewedCensus(array $settings): CompanyCensusVersion
    {
        $company = CompanyProfile::firstOrFail();

        return CompanyCensusVersion::create(['company_profile_id' => $company->id, 'year' => 2026, 'status' => 'reviewed',
            'settings' => $settings + ['model303' => 'yes', 'vat_regime' => 'general', 'periodicity' => 'quarterly',
                'territory' => 'common', 'cash_accounting' => 'no', 'cash_recipient' => 'no', 'prorrata' => 'none', 'redeme' => 'no', 'sii' => 'no'],
            'company_snapshot' => app(CompanyCensus::class)->identity($company),
            'company_fingerprint' => app(CompanyCensus::class)->fingerprint($company),
            'author_name' => 'Synthetic reviewer', 'source_reference' => 'Synthetic census', 'reason' => 'Synthetic census for tests']);
    }

    public function test_the_2026_catalog_loads_idempotently_and_2027_stays_unavailable(): void
    {
        $this->artisan('fiscal:calendar-load', ['year' => 2026])->assertExitCode(0);
        $this->assertSame(100, FiscalCalendarDeadline::where('status', 'published')->count());
        $this->assertSame(['created' => 0, 'superseded' => 0, 'unchanged' => 100], app(FiscalCalendarLoader::class)->load(2026));
        $this->artisan('fiscal:calendar-load', ['year' => 2027])->assertExitCode(1);
        $this->assertSame(0, FiscalCalendarDeadline::where('calendar_year', 2027)->count());

        $overview = app(FiscalObligationCalendar::class)->overview(2027, $this->admin());
        $this->assertFalse($overview['available']);
        $this->assertSame('not_published_by_aeat', $overview['reason']);
        $this->assertSame([], $overview['entries']);
        $this->assertSame([], $overview['cash_events']);
        $this->assertFalse($overview['ready']);
    }

    public function test_the_2026_overview_shows_only_published_dates_with_their_source_and_no_cash_events(): void
    {
        app(FiscalCalendarLoader::class)->load(2026);
        $overview = app(FiscalObligationCalendar::class)->overview(2026, $this->admin());

        $q1 = $this->entry($overview, '303', 2026, '1T', 'quarterly');
        $this->assertSame(['2026-04-01', '2026-04-20'], [$q1['filing']['starts_on'], $q1['filing']['ends_on']]);
        $this->assertSame('2026-04-15', $q1['direct_debit']['ends_on']);
        $this->assertSame(AeatCalendar2026::DIRECT_DEBIT_PAGE, $q1['filing']['source_url']);
        $this->assertSame('2026-10-07', $q1['filing']['source_updated_on']);
        $this->assertSame('pending_census', $q1['applicability']);
        $this->assertSame(['2026-02-01', '2026-03-02'], array_values(array_intersect_key(
            $this->entry($overview, '303', 2026, '01', 'monthly')['filing'], array_flip(['starts_on', 'ends_on']))));

        $q4 = $this->entry($overview, '303', 2026, '4T', 'quarterly');
        $this->assertSame([null, '2027-02-01'], [$q4['filing']['starts_on'], $q4['filing']['ends_on']]);
        $this->assertNull($q4['direct_debit'], 'Not shown by the source: unavailable, never invented.');
        $this->assertNull($this->entry($overview, '390', 2025, '0A', 'annual')['filing']['starts_on']);
        $corporate = $this->entry($overview, '200', 2025, '0A', 'annual');
        $this->assertFalse($corporate['filing']['verified']);
        $this->assertSame(AeatCalendar2026::CONDITION_CALENDAR_YEAR_TAX_PERIOD, $corporate['filing']['condition']);

        $this->assertSame(['190'], $overview['unavailable_models']);
        $this->assertSame([], $overview['cash_events']);
        $this->assertSame('read_only', $overview['treasury_link']);
        $this->assertFalse($overview['ready']);
        $this->assertTrue(collect($overview['entries'])->every(fn ($e) => $e['cash_event'] === null && $e['obligation'] === null));
        $this->assertSame(0, FiscalObligation::count());
    }

    public function test_a_corrected_date_supersedes_the_published_one_without_rewriting_history(): void
    {
        app(FiscalCalendarLoader::class)->load(2026);
        $obligation = $this->register(['model' => '303', 'fiscal_year' => 2026, 'period' => '1T', 'periodicity' => 'quarterly']);
        $old = $obligation->filingDeadline;
        $old->forceFill(['source_hash' => str_repeat('0', 64), 'ends_on' => '2026-04-21'])->save();

        $this->assertSame(['created' => 1, 'superseded' => 1, 'unchanged' => 99], app(FiscalCalendarLoader::class)->load(2026));
        $old->refresh();
        $this->assertSame('superseded', $old->status);
        $this->assertNotNull($old->valid_to);
        $this->assertSame('2026-04-21', $old->ends_on->toDateString());
        $current = FiscalCalendarDeadline::findOrFail($old->superseded_by_id);
        $this->assertSame(['published', '2026-04-20'], [$current->status, $current->ends_on->toDateString()]);
        $this->assertSame($old->id, $obligation->fresh()->filing_deadline_id);

        $entry = $this->entry(app(FiscalObligationCalendar::class)->overview(2026, $this->admin()), '303', 2026, '1T', 'quarterly');
        $this->assertTrue($entry['obligation']['deadline_superseded']);
        $this->assertSame($current->id, $entry['filing']['id']);
    }

    public function test_registration_without_census_stays_pending_and_is_audited_once(): void
    {
        app(FiscalCalendarLoader::class)->load(2026);
        $forecasts = FinancialForecastItem::count();
        $obligation = $this->register(['model' => '303', 'fiscal_year' => 2026, 'period' => '1T', 'periodicity' => 'quarterly']);

        $this->assertSame(['pending_census', null, 'open'], [$obligation->applicability, $obligation->census_version_id, $obligation->status]);
        $this->assertSame('2026-04-20', $obligation->filingDeadline->ends_on->toDateString());
        $event = FiscalObligationEvent::sole();
        $this->assertSame(['created', $obligation->filingDeadline->source_hash], [$event->event, $event->payload['deadline_source_hash']]);
        $this->assertSame($forecasts, FinancialForecastItem::count());
        $this->assertSame(0, TaxReturn::count());

        $this->expectException(\LogicException::class);
        $event->update(['event' => 'tampered']);
    }

    public function test_identity_is_unique_and_periodicity_cannot_be_mixed(): void
    {
        $this->register(['model' => '111', 'fiscal_year' => 2026, 'period' => '2T', 'periodicity' => 'quarterly']);
        foreach ([['period' => '2T', 'periodicity' => 'quarterly'], ['period' => '05', 'periodicity' => 'monthly'],
            ['period' => '05', 'periodicity' => 'quarterly'], ['period' => '0A', 'periodicity' => 'annual']] as $case) {
            try {
                $this->register(['model' => '111', 'fiscal_year' => 2026] + $case);
                $this->fail('Registration must be rejected: '.json_encode($case));
            } catch (ValidationException) {
            }
        }
        try {
            app(FiscalObligationRegistry::class)->register(['model' => '115', 'fiscal_year' => 2026, 'period' => '1T',
                'periodicity' => 'quarterly', 'reason' => ''], $this->admin());
            $this->fail('A reason is required.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('reason', $exception->errors());
        }
        $this->assertSame(1, FiscalObligation::count());
        $this->assertSame(1, FiscalObligationEvent::count());
    }

    public function test_obligations_without_a_verified_date_have_no_deadline_link(): void
    {
        app(FiscalCalendarLoader::class)->load(2026);
        $this->assertNull($this->register(['model' => '200', 'fiscal_year' => 2025, 'period' => '0A', 'periodicity' => 'annual'])->filing_deadline_id);
        $this->assertNull($this->register(['model' => '190', 'fiscal_year' => 2026, 'period' => '0A', 'periodicity' => 'annual'])->filing_deadline_id);
        $this->assertNull($this->register(['model' => '303', 'fiscal_year' => 2027, 'period' => '1T', 'periodicity' => 'quarterly'])->filing_deadline_id);
        $this->assertSame(['pending_census'], FiscalObligation::pluck('applicability')->unique()->values()->all());
    }

    public function test_only_an_explicit_reviewed_census_decides_303_applicability(): void
    {
        $census = $this->reviewedCensus([]);
        $obligation = $this->register(['model' => '303', 'fiscal_year' => 2026, 'period' => '2T', 'periodicity' => 'quarterly']);
        $this->assertSame(['applicable', $census->id], [$obligation->applicability, $obligation->census_version_id]);
        $this->assertSame('pending_census', $this->register(['model' => '111', 'fiscal_year' => 2026, 'period' => '2T', 'periodicity' => 'quarterly'])->applicability);
        try {
            $this->register(['model' => '303', 'fiscal_year' => 2026, 'period' => '07', 'periodicity' => 'monthly']);
            $this->fail('Periodicity contradicting the census must be rejected.');
        } catch (ValidationException) {
        }

        $exempt = $this->reviewedCensus(['model303' => 'no']);
        $this->assertSame(['not_applicable', $exempt->id], array_values($this->register(['model' => '303', 'fiscal_year' => 2026,
            'period' => '3T', 'periodicity' => 'quarterly'])->only(['applicability', 'census_version_id'])));
    }

    public function test_a_draft_or_outdated_census_does_not_decide_applicability(): void
    {
        $this->reviewedCensus([])->update(['status' => 'draft']);
        $this->assertSame('pending_census', $this->register(['model' => '303', 'fiscal_year' => 2026, 'period' => '1T', 'periodicity' => 'quarterly'])->applicability);
        $this->reviewedCensus([]);
        CompanyProfile::firstOrFail()->update(['legal_name' => 'Identidad cambiada después del censo']);
        $this->assertSame('pending_census', $this->register(['model' => '303', 'fiscal_year' => 2026, 'period' => '2T', 'periodicity' => 'quarterly'])->applicability);
    }

    public function test_users_without_tax_permissions_cannot_read_or_register(): void
    {
        $client = User::factory()->create(['role' => 'client']);
        foreach ([fn () => app(FiscalObligationCalendar::class)->overview(2026, $client),
            fn () => $this->register(['model' => '303', 'fiscal_year' => 2026, 'period' => '1T', 'periodicity' => 'quarterly'], $client)] as $call) {
            try {
                $call();
                $this->fail('Expected 403.');
            } catch (HttpException $exception) {
                $this->assertSame(403, $exception->getStatusCode());
            }
        }
        $this->assertSame(0, FiscalObligation::count());
    }
}
