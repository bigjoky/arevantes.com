<?php

namespace Tests\Feature;

use App\Models\CompanyCensusVersion;
use App\Models\CompanyProfile;
use App\Models\FinancialForecastItem;
use App\Models\FiscalObligation;
use App\Models\FiscalObligationEvent;
use App\Models\FiscalObligationLink;
use App\Models\TaxReturn;
use App\Models\TaxReturnPayment;
use App\Models\User;
use App\Services\Tax\Calendar\FiscalCalendarLoader;
use App\Services\Tax\Calendar\FiscalObligationCalendar;
use App\Services\Tax\Calendar\FiscalObligationLinks;
use App\Services\Tax\Calendar\FiscalObligationRegistry;
use App\Services\Tax\Calendar\FiscalObligationSettlement;
use App\Services\Tax\CompanyCensus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class FiscalObligationSettlementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['filesystems.private' => 'local']);
        Storage::disk('local')->put('receipt.pdf', 'receipt');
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

    private function obligation(string $period = '1T', string $periodicity = 'quarterly', string $model = '303', int $year = 2026): FiscalObligation
    {
        return app(FiscalObligationRegistry::class)->register(['model' => $model, 'fiscal_year' => $year, 'period' => $period,
            'periodicity' => $periodicity, 'reason' => 'Synthetic obligation'], $this->admin);
    }

    private function vat(int $quarter, array $attributes = [], int $year = 2026): TaxReturn
    {
        return TaxReturn::create($attributes + ['tax_type' => 'vat', 'year' => $year, 'quarter' => $quarter,
            'period_from' => "{$year}-01-01", 'period_to' => "{$year}-03-31", 'status' => 'filed', 'output_vat' => '0.00',
            'input_vat' => '0.00', 'result' => '100.00', 'result_option' => 'payable', 'paid_amount' => '0.00', 'snapshot' => [],
            'prepared_at' => now(), 'filed_on' => "{$year}-04-10", 'filing_reference' => 'SYNTHETIC-REF', 'receipt_path' => 'receipt.pdf',
            'receipt_sha256' => hash('sha256', 'receipt')]);
    }

    private function forecast(array $attributes = []): FinancialForecastItem
    {
        return FinancialForecastItem::create($attributes + ['direction' => 'out', 'category' => 'taxes',
            'description' => 'Synthetic VAT forecast', 'amount' => '90.00', 'due_on' => '2026-04-30', 'probability' => 100, 'status' => 'planned']);
    }

    private function link(FiscalObligation $obligation, string $type, int $id): FiscalObligationLink
    {
        return app(FiscalObligationLinks::class)->link($obligation, $type, $id, 'Synthetic link', $this->admin);
    }

    private function settlementOf(FiscalObligation $obligation): array
    {
        return app(FiscalObligationSettlement::class)->status($obligation->fresh());
    }

    private function rejected(callable $call): void
    {
        try {
            $call();
            $this->fail('The operation must be rejected.');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_declaration_links_match_model_and_period_and_are_unique_on_both_sides(): void
    {
        $q1 = $this->obligation();
        $return = $this->vat(1);
        $this->rejected(fn () => $this->link($this->obligation('01', 'monthly', '303', 2025), FiscalObligationLinks::TAX_RETURN, $return->id));
        $this->rejected(fn () => $this->link($this->obligation('1T', 'quarterly', '111'), FiscalObligationLinks::TAX_RETURN, $return->id));
        $this->rejected(fn () => $this->link($q1, FiscalObligationLinks::TAX_RETURN, $this->vat(2)->id));
        $this->rejected(fn () => $this->link($q1, FiscalObligationLinks::TAX_RETURN, $this->vat(1, [], 2025)->id));

        $link = $this->link($q1, FiscalObligationLinks::TAX_RETURN, $return->id);
        $this->rejected(fn () => $this->link($q1, FiscalObligationLinks::TAX_RETURN, $return->id));
        $this->assertSame(1, FiscalObligationLink::count());

        app(FiscalObligationLinks::class)->release($link, 'Synthetic correction', $this->admin);
        $this->rejected(fn () => app(FiscalObligationLinks::class)->release($link->fresh(), 'Again', $this->admin));
        $this->link($q1, FiscalObligationLinks::TAX_RETURN, $return->id);
        $this->assertSame(['created', 'linked', 'unlinked', 'linked'], FiscalObligationEvent::where('fiscal_obligation_id', $q1->id)->orderBy('id')->pluck('event')->all());
        $this->assertSame(['active', 'released'], FiscalObligationLink::orderByDesc('id')->pluck('status')->all());

        $this->expectException(\LogicException::class);
        $link->fresh()->update(['reason' => 'tampered']);
    }

    public function test_links_cannot_be_deleted_and_require_permissions(): void
    {
        $link = $this->link($this->obligation(), FiscalObligationLinks::TAX_RETURN, $this->vat(1)->id);
        try {
            $link->delete();
            $this->fail('Links must not be deleted.');
        } catch (\LogicException) {
        }
        $client = User::factory()->create(['role' => 'client']);
        try {
            app(FiscalObligationLinks::class)->link($this->obligation('2T'), FiscalObligationLinks::FORECAST, $this->forecast()->id, 'x', $client);
            $this->fail('Expected 403.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $this->assertSame(1, FiscalObligationLink::count());
    }

    public function test_settlement_states_follow_the_declaration_and_its_payments(): void
    {
        $obligation = $this->obligation();
        $this->assertSame('no_declaration', $this->settlementOf($obligation)['declaration']['state']);
        $this->assertSame('link_unavailable', $this->settlementOf($this->obligation('03', 'monthly', '303', 2025))['declaration']['state']);
        $return = $this->vat(1, ['status' => 'prepared']);
        $this->link($obligation, FiscalObligationLinks::TAX_RETURN, $return->id);
        $this->assertSame('not_filed', $this->settlementOf($obligation)['declaration']['state']);
        $return->update(['status' => 'filed', 'receipt_sha256' => str_repeat('a', 64)]);
        $this->assertSame('evidence_pending', $this->settlementOf($obligation)['declaration']['state']);
        $return->update(['receipt_sha256' => hash('sha256', 'receipt')]);
        $this->assertSame(['payable', '100.00'], array_values(array_intersect_key($this->settlementOf($obligation)['declaration'], array_flip(['state', 'outstanding']))));

        TaxReturnPayment::create(['tax_return_id' => $return->id, 'paid_on' => '2026-04-15', 'amount' => '40.00', 'method' => 'bank_transfer']);
        $return->update(['paid_amount' => '40.00']);
        $status = $this->settlementOf($obligation);
        $this->assertSame(['partially_paid', '60.00'], [$status['declaration']['state'], $status['declaration']['outstanding']]);
        $this->assertSame([], $status['warnings']);
        $return->update(['paid_amount' => '50.00']);
        $this->assertContains('payments_mismatch', $this->settlementOf($obligation)['warnings']);
        TaxReturnPayment::create(['tax_return_id' => $return->id, 'paid_on' => '2026-04-16', 'amount' => '60.00', 'method' => 'bank_transfer']);
        $return->update(['paid_amount' => '100.00']);
        $this->assertSame('paid', $this->settlementOf($obligation)['declaration']['state']);

        $return->payments()->delete();
        $return->update(['result' => '-80.00', 'result_option' => 'compensate', 'paid_amount' => '0.00']);
        $this->assertSame('compensate', $this->settlementOf($obligation)['declaration']['state']);
        $return->update(['result_option' => 'refund']);
        $this->assertSame(['refund_requested', '80.00'], array_values(array_intersect_key($this->settlementOf($obligation)['declaration'], array_flip(['state', 'outstanding']))));
        $return->update(['result' => '0.00', 'result_option' => 'none']);
        $this->assertSame('zero_result', $this->settlementOf($obligation)['declaration']['state']);
        $return->update(['result' => '-5.00', 'result_option' => 'payable']);
        $status = $this->settlementOf($obligation);
        $this->assertSame('inconsistent', $status['declaration']['state']);
        $this->assertContains('declaration_inconsistent', $status['warnings']);
    }

    public function test_a_cash_candidate_needs_census_verified_date_filed_evidence_and_an_outstanding_payment(): void
    {
        $pending = $this->obligation();
        $this->link($pending, FiscalObligationLinks::TAX_RETURN, $this->vat(1)->id);
        $status = $this->settlementOf($pending);
        $this->assertNull($status['cash_candidate']);
        $this->assertSame(['applicability_pending_census'], $status['cash_blockers']);

        $this->census();
        $q2 = $this->obligation('2T');
        $this->assertSame('applicable', $q2->applicability);
        $return = $this->vat(2, ['period_from' => '2026-04-01', 'period_to' => '2026-06-30', 'filed_on' => '2026-07-10']);
        $this->link($q2, FiscalObligationLinks::TAX_RETURN, $return->id);
        $candidate = $this->settlementOf($q2)['cash_candidate'];
        $this->assertSame(['out', '100.00', '2026-07-20'], [$candidate['direction'], $candidate['amount'], $candidate['date']]);

        $return->update(['result' => '-30.00', 'result_option' => 'compensate']);
        $this->assertSame(['compensation_without_cash'], $this->settlementOf($q2)['cash_blockers']);
        $return->update(['result_option' => 'refund']);
        $this->assertSame(['refund_without_official_date'], $this->settlementOf($q2)['cash_blockers']);

        $next = app(FiscalObligationRegistry::class)->register(['model' => '303', 'fiscal_year' => 2027, 'period' => '1T',
            'periodicity' => 'quarterly', 'reason' => 'Synthetic 2027'], $this->admin);
        $this->assertContains('no_verified_deadline', $this->settlementOf($next)['cash_blockers']);
    }

    public function test_a_linked_manual_forecast_is_flagged_as_possible_double_count_and_never_modified(): void
    {
        $this->census();
        $obligation = $this->obligation();
        $return = $this->vat(1);
        $this->link($obligation, FiscalObligationLinks::TAX_RETURN, $return->id);
        $forecast = $this->forecast();
        $this->rejected(fn () => $this->link($obligation, FiscalObligationLinks::FORECAST, $this->forecast(['recurrence' => 'monthly'])->id));
        $this->rejected(fn () => $this->link($obligation, FiscalObligationLinks::FORECAST, $this->forecast(['status' => 'settled'])->id));
        $this->link($obligation, FiscalObligationLinks::FORECAST, $forecast->id);
        $this->rejected(fn () => $this->link($this->obligation('2T'), FiscalObligationLinks::FORECAST, $forecast->id));
        $before = [$forecast->fresh()->getAttributes(), $return->fresh()->getAttributes(), TaxReturnPayment::count()];

        $status = $this->settlementOf($obligation);
        $this->assertSame($forecast->id, $status['forecast']['id']);
        $this->assertEqualsCanonicalizing(['possible_double_count', 'forecast_amount_differs', 'forecast_date_differs'], $status['warnings']);
        $overview = app(FiscalObligationCalendar::class)->overview(2026, $this->admin);
        $this->assertSame([['303', '1T', '100.00', '2026-04-20']], array_map(fn ($e) => [$e['model'], $e['period'], $e['amount'], $e['date']], $overview['cash_events']));
        $this->assertFalse($overview['ready']);

        $return->update(['paid_amount' => '100.00']);
        TaxReturnPayment::create(['tax_return_id' => $return->id, 'paid_on' => '2026-04-15', 'amount' => '100.00', 'method' => 'direct_debit']);
        $status = $this->settlementOf($obligation);
        $this->assertNull($status['cash_candidate']);
        $this->assertSame(['forecast_without_outstanding_amount'], $status['warnings']);
        $this->assertSame($before[0], $forecast->fresh()->getAttributes());
        $this->assertSame([], app(FiscalObligationCalendar::class)->overview(2026, $this->admin)['cash_events']);
    }
}
