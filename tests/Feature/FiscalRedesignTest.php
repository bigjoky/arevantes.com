<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CompanyCensusVersion;
use App\Models\CompanyProfile;
use App\Models\ExpenseCategory;
use App\Models\FiscalYear;
use App\Models\Permission;
use App\Models\PermissionProfile;
use App\Models\SalesDocument;
use App\Models\TaxRate;
use App\Models\TaxReturn;
use App\Models\User;
use App\Services\Tax\CompanyCensus;
use App\Support\WorkspaceNavigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\EconomicFixture;
use Tests\TestCase;

class FiscalRedesignTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $user = User::factory()->create(['role' => 'admin']);
        $this->actingAs($user);

        return $user;
    }

    private function invoice(string $vat, array $extra = []): SalesDocument
    {
        return SalesDocument::create([...['number' => 'INV-'.str()->random(8), 'type' => 'invoice', 'status' => 'issued', 'issue_date' => '2026-08-01', 'subtotal' => '100.00', 'tax_amount' => $vat, 'amount' => '121.00', 'paid_amount' => '0.00', 'customer_snapshot' => ['company_name' => 'Cliente'], 'locked_at' => now()], ...$extra]);
    }

    private function reviewCensus(): CompanyProfile
    {
        $company = CompanyProfile::firstOrFail();
        CompanyCensusVersion::create(['company_profile_id' => $company->id, 'year' => 2026, 'status' => 'reviewed', 'settings' => ['model303' => 'yes', 'vat_regime' => 'general', 'periodicity' => 'quarterly', 'territory' => 'common', 'cash_accounting' => 'no', 'cash_recipient' => 'no', 'prorrata' => 'none', 'redeme' => 'no', 'sii' => 'no'], 'company_snapshot' => app(CompanyCensus::class)->identity($company), 'company_fingerprint' => app(CompanyCensus::class)->fingerprint($company), 'author_name' => 'Revisor', 'reason' => 'Comprobado', 'source_reference' => 'Referencia real de prueba']);

        return $company;
    }

    private function declaration(array $extra = []): TaxReturn
    {
        return TaxReturn::create([...['tax_type' => 'vat', 'year' => 2026, 'quarter' => 3, 'period_from' => '2026-07-01', 'period_to' => '2026-09-30', 'status' => 'draft', 'output_vat' => '21.00', 'input_vat' => '10.00', 'result' => '11.00', 'prepared_at' => now(), 'snapshot' => ['version' => 'historical-v1']], ...$extra]);
    }

    public function test_summary_result_is_the_one_of_the_vat_books_quarter_by_quarter(): void
    {
        $user = $this->admin();
        $invoice = $this->invoice('21.01');
        $this->invoice('1.02', ['type' => 'credit_note', 'source_document_id' => $invoice->id]);
        $this->invoice('100.00', ['status' => 'draft', 'locked_at' => null]);
        $this->invoice('100.00', ['status' => 'cancelled']);
        $this->invoice('100.00', ['issue_date' => '2025-08-01']);
        $this->invoice('50.00', ['issue_date' => '2026-10-02']);
        EconomicFixture::expense(['expense_category_id' => ExpenseCategory::firstOrFail()->id, 'created_by' => $user->id, 'number' => 'EXP-EUR', 'type' => 'invoice', 'expense_date' => '2026-08-01', 'currency_code' => 'EUR', 'subtotal' => '100.00', 'tax_amount' => '21.03', 'withholding_amount' => '15.01', 'amount' => '106.02', 'status' => 'pending']);

        $props = $this->get('/fiscal?year=2026&quarter=3')->assertOk()->assertInertia(fn (Assert $p) => $p->component('fiscal/summary')
            ->where('quarter', 3)->has('quarters', 4)->where('quarters.0.documents', 0)->where('quarters.0.status', 'not_started')
            ->where('deadline', null)->where('warnings.foreignExpenses', 0))->inertiaProps();
        foreach ([1, 2, 3, 4] as $quarter) {
            $books = $this->get("/tax?year=2026&quarter={$quarter}")->assertOk()->inertiaProps('summary');
            $this->assertEqualsWithDelta((float) $books['result'], (float) $props['quarters'][$quarter - 1]['result'], 0.001, "Q{$quarter}");
        }
        $this->assertSame('50.00', $props['quarters'][3]['result']);
        $this->get('/fiscal/modelos?year=2026')->assertInertia(fn (Assert $p) => $p->where('withholding', '15.01'));
        $this->get('/fiscal/modelos?year=2025')->assertInertia(fn (Assert $p) => $p->where('withholding', '0.00'));
    }

    public function test_summary_shows_the_saved_result_once_posted_and_warns_about_what_it_does_not_count(): void
    {
        $user = $this->admin();
        $this->invoice('21.00');
        $this->declaration(['quarter' => 2, 'period_from' => '2026-04-01', 'period_to' => '2026-06-30', 'status' => 'filed', 'result' => '-30.00', 'result_option' => 'compensate', 'filed_on' => '2026-07-10', 'filing_reference' => 'R']);
        $return = $this->declaration(['status' => 'draft', 'result' => '11.00']);
        EconomicFixture::expense(['expense_category_id' => ExpenseCategory::firstOrFail()->id, 'created_by' => $user->id, 'number' => 'EXP-USD', 'type' => 'invoice', 'expense_date' => '2026-08-01', 'currency_code' => 'USD', 'subtotal' => '100.00', 'tax_amount' => '0.00', 'amount' => '100.00', 'status' => 'pending']);
        $this->get('/fiscal?year=2026&quarter=3')->assertInertia(fn (Assert $p) => $p->where('quarters.2.saved', false)->where('quarters.2.result', '0.00')->where('quarters.2.carried', '21.00')
            ->where('warnings', ['carry' => ['amount' => '30.00', 'known' => true, 'year' => 2026, 'quarter' => 2], 'foreignExpenses' => 1]));
        $return->update(['status' => 'prepared']);
        $this->get('/fiscal?year=2026&quarter=3')->assertInertia(fn (Assert $p) => $p->where('quarters.2.saved', true)->where('quarters.2.result', '11.00')
            ->where('filing', ['settlement' => false, 'entry' => false, 'receipt' => false]));
        $this->get('/fiscal?year=2026&quarter=2')->assertInertia(fn (Assert $p) => $p->where('filing', ['settlement' => true, 'entry' => false, 'receipt' => false]));
    }

    public function test_pending_steps_are_the_blockers_of_the_filing_file(): void
    {
        $this->admin();
        // The seeded company has no tax id unless the environment provides one.
        CompanyProfile::query()->update(['legal_name' => 'Empresa de Prueba SL', 'tax_id' => 'B12345674']);
        $this->reviewCensus();
        $this->invoice('21.00');
        $of = ['census_not_supported' => ['census'], 'documents_pending_review' => ['issued', 'received'], 'books_do_not_match_accounting' => ['accounting'],
            'previous_period_not_recorded' => ['previous'], 'company_identity_incomplete' => ['company'], 'model_390_obligation_unknown' => ['model390']];
        $compare = function (int $quarter) use ($of) {
            $pending = $this->get("/fiscal?year=2026&quarter={$quarter}")->inertiaProps('pending.steps');
            $left = array_column(array_filter($pending, fn ($step) => ! $step['done']), 'code');
            $blockers = $this->get("/tax/declarations?model=303&year=2026&period={$quarter}T")->assertOk()->inertiaProps('blockers');
            $this->assertSame([], array_diff($blockers, array_keys($of)));
            foreach ($of as $blocker => $codes) {
                $this->assertSame(in_array($blocker, $blockers, true), array_intersect($codes, $left) !== [], "{$blocker} {$quarter}T");
            }

            return $left;
        };
        foreach ([1, 2, 3, 4] as $quarter) {
            $compare($quarter);
        }
        $this->assertContains('issued', $compare(3));
        $this->assertContains('previous', $compare(3));
        CompanyProfile::query()->update(['tax_id' => '']);
        $this->assertContains('company', $compare(3));
        $this->assertContains('census', $compare(3));
    }

    public function test_default_quarter_is_the_one_being_filed(): void
    {
        $this->admin();
        foreach (['2026-05-10' => 2, '2026-07-10' => 2, '2026-08-10' => 3, '2026-10-20' => 3, '2026-12-22' => 4] as $day => $quarter) {
            $this->travelTo($day);
            $this->get('/fiscal')->assertInertia(fn (Assert $p) => $p->where('quarter', $quarter)->where('previousYearDue', null));
            $this->get('/tax')->assertInertia(fn (Assert $p) => $p->where('period.quarter', $quarter));
        }
        $this->get('/tax?year=2026&annual=1')->assertInertia(fn (Assert $p) => $p->where('period.quarter', null));
        $this->travelTo('2027-01-15');
        $this->flushSession();
        $this->admin();
        $this->get('/fiscal')->assertInertia(fn (Assert $p) => $p->where('year', 2027)->where('quarter', 1)->where('previousYearDue', 2026));
        $this->get('/fiscal?year=2026')->assertInertia(fn (Assert $p) => $p->where('quarter', 4));
    }

    public function test_former_addresses_lead_to_the_screen_that_replaces_them(): void
    {
        $this->admin();
        $this->get('/fiscal/impuestos?year=2025&tab=other')->assertRedirect('/fiscal/ajustes?year=2025');
        $this->get('/fiscal/periodos?year=2026&quarter=3')->assertRedirect('/fiscal?year=2026&quarter=3');
        $this->get('/fiscal/periodos?year=2026&tab=years')->assertRedirect('/fiscal/ajustes?year=2026');
    }

    public function test_unknown_census_never_decides_obligations_and_is_not_created_by_reading(): void
    {
        $this->admin();
        $this->get('/fiscal/modelos?year=2026')->assertOk()->assertInertia(fn (Assert $p) => $p->component('fiscal/models')
            ->where('models.0.code', '390')->where('models.0.reason', 'census_not_reviewed')->where('models.2.obligation', null));
        $this->get('/fiscal/ajustes?year=2026')->assertInertia(fn (Assert $p) => $p->component('fiscal/settings')->where('census.current', false));
        $this->assertSame(0, CompanyCensusVersion::count());
    }

    public function test_census_change_of_identity_asks_for_a_new_review(): void
    {
        $this->admin();
        FiscalYear::updateOrCreate(['year' => 2026], ['starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'status' => 'open']);
        $company = $this->reviewCensus();
        $this->get('/fiscal?year=2026&quarter=3')->assertInertia(fn (Assert $p) => $p->where('pending.steps.0', ['code' => 'census', 'done' => true]));
        $this->get('/fiscal/ajustes?year=2026')->assertInertia(fn (Assert $p) => $p->where('census.current', true)
            ->where('fiscalYears', fn ($years) => collect($years)->contains(fn ($y) => $y['year'] === 2026 && $y['starts_on'] === '2026-01-01' && $y['ends_on'] === '2026-12-31')));
        $company->update(['legal_name' => 'Identidad cambiada']);
        $this->get('/fiscal?year=2026&quarter=3')->assertInertia(fn (Assert $p) => $p->where('pending.steps.0.done', false));
    }

    public function test_filing_requires_matching_real_evidence_and_read_does_not_mutate_state(): void
    {
        Storage::fake('local');
        $this->admin();
        $return = $this->declaration(['status' => 'filed', 'filed_on' => '2026-10-10', 'filing_reference' => 'REAL-REF', 'receipt_path' => 'fiscal/test.pdf', 'receipt_sha256' => hash('sha256', 'receipt')]);
        $this->get('/fiscal?year=2026')->assertInertia(fn (Assert $p) => $p->where('declarations.0.status', 'evidence_pending')->where('declarations.0.receiptHref', null));
        Storage::disk('local')->put('fiscal/test.pdf', 'receipt');
        $this->get('/fiscal?year=2026')->assertInertia(fn (Assert $p) => $p->where('declarations.0.status', 'filed')->where('declarations.0.evidence', true));
        Storage::disk('local')->put('fiscal/test.pdf', 'changed');
        $this->get('/fiscal/declaraciones/303/'.$return->id)->assertOk()->assertInertia(fn (Assert $p) => $p->component('fiscal/declaration')->where('declaration.evidence', false)->where('summary.calculationVersion', 'historical-v1'));
        $this->assertSame('filed', $return->fresh()->status);
        $this->assertSame(1, TaxReturn::count());
    }

    public function test_receipt_uses_configured_private_storage_and_requires_filing_metadata(): void
    {
        config(['filesystems.private' => 'fiscal-private-test']);
        Storage::fake('fiscal-private-test');
        $this->admin();
        $return = $this->declaration(['status' => 'filed', 'filed_on' => '2026-10-10', 'filing_reference' => 'REF-PRIVATE', 'receipt_path' => 'proof.pdf', 'receipt_sha256' => hash('sha256', 'proof')]);
        Storage::disk('fiscal-private-test')->put('proof.pdf', 'proof');
        $this->get('/fiscal/declaraciones/303/'.$return->id)->assertInertia(fn (Assert $p) => $p->where('declaration.evidence', true));
        $return->update(['filing_reference' => null]);
        $this->get('/fiscal/declaraciones/303/'.$return->id)->assertInertia(fn (Assert $p) => $p->where('declaration.evidence', false)->where('declaration.receiptHref', null));
    }

    public function test_read_only_finance_permission_cannot_create_or_reconfigure_taxes(): void
    {
        $profile = PermissionProfile::create(['name' => 'Consulta Fiscal', 'slug' => 'read-fiscal', 'is_system' => false]);
        $profile->permissions()->sync(Permission::where('key', 'view-finance')->pluck('id'));
        $this->actingAs(User::factory()->create(['role' => 'commercial', 'permission_profile_id' => $profile->id]));
        $this->get('/fiscal/ajustes')->assertOk()->assertInertia(fn (Assert $p) => $p->where('capabilities.manageTax', false)->where('capabilities.manageCensus', false)->where('capabilities.manageYears', false));
        $this->post('/fiscal/tax-rates', ['name' => 'Forbidden', 'rate' => '10', 'kind' => 'vat'])->assertForbidden();
        $this->get('/company-fiscal/census')->assertForbidden();
    }

    public function test_tax_rate_creation_is_append_only_audited_and_authorized(): void
    {
        $this->admin();
        $existing = TaxRate::firstOrFail();
        $original = $existing->getAttributes();
        $this->post('/fiscal/tax-rates', ['name' => 'Tipo nuevo', 'rate' => '7.25', 'kind' => 'vat'])->assertRedirect()->assertSessionHasNoErrors();
        $created = TaxRate::where('name', 'Tipo nuevo')->sole();
        $this->assertSame('7.25', $created->rate);
        $this->assertFalse($created->is_default);
        $this->assertSame($original, $existing->fresh()->getAttributes());
        $this->assertTrue(AuditLog::where('auditable_type', TaxRate::class)->where('auditable_id', $created->id)->where('event', 'created')->exists());
        $this->post('/fiscal/tax-rates', ['name' => 'Retención no integrada', 'rate' => '15', 'kind' => 'withholding'])->assertSessionHasErrors('kind');
        $this->post('/fiscal/tax-rates', ['name' => 'Inválido', 'rate' => '100.01', 'kind' => 'vat'])->assertSessionHasErrors('rate');
        $this->actingAs(User::factory()->create(['role' => 'commercial']))->post('/fiscal/tax-rates', ['name' => 'Prohibido', 'rate' => '7.00', 'kind' => 'vat'])->assertForbidden();
        $this->assertFalse(TaxRate::where('name', 'Prohibido')->exists());
    }

    public function test_settings_list_every_rate_and_invalid_periods_are_refused(): void
    {
        $this->admin();
        TaxRate::create(['name' => 'Tipo objetivo', 'rate' => '8.00', 'kind' => 'vat', 'is_active' => false]);
        $this->get('/fiscal/ajustes')->assertInertia(fn (Assert $p) => $p->has('rates', TaxRate::count())
            ->where('rates', fn ($rates) => collect($rates)->contains(fn ($r) => $r['name'] === 'Tipo objetivo' && ! $r['is_active'])));
        $this->get('/fiscal?year=1900')->assertSessionHasErrors('year');
        $this->get('/fiscal?quarter=5')->assertSessionHasErrors('quarter');
    }

    public function test_routes_and_sidebar_respect_permissions_and_do_not_claim_multi_company(): void
    {
        $admin = $this->admin();
        $module = collect(app(WorkspaceNavigation::class)->for($admin))->firstWhere('id', 'tax');
        $this->assertSame('/fiscal', $module['href']);
        $this->assertTrue($module['navigable']);
        $this->assertSame(['/tax', '/tax/issued', '/fiscal/modelos', '/fiscal/ajustes'], array_column($module['children'], 'href'));
        foreach (['/fiscal', '/fiscal/modelos', '/fiscal/ajustes'] as $url) {
            $this->get($url)->assertOk();
        }
        $profile = PermissionProfile::create(['name' => 'Sin Fiscal', 'slug' => 'without-fiscal', 'is_system' => false]);
        $commercial = User::factory()->create(['role' => 'commercial', 'permission_profile_id' => $profile->id]);
        $this->actingAs($commercial);
        foreach (['/fiscal', '/fiscal/modelos', '/fiscal/ajustes', '/fiscal/impuestos', '/fiscal/periodos'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->assertNull(collect(app(WorkspaceNavigation::class)->for($commercial))->firstWhere('id', 'tax'));
        $this->actingAs($admin);
        CompanyProfile::create(['legal_name' => 'Segunda empresa', 'tax_id' => 'B00000001']);
        $this->get('/fiscal')->assertStatus(409);
        $this->post('/fiscal/tax-rates', ['name' => 'Scope unknown', 'rate' => '5', 'kind' => 'vat'])->assertStatus(409);
    }

    public function test_filing_files_open_only_for_who_can_file(): void
    {
        $this->admin();
        $this->get('/fiscal/modelos?year=2026')->assertInertia(fn (Assert $p) => $p->has('models', 3)
            ->where('models.0.href', '/tax/declarations?model=390&year=2026&period=0A')
            ->where('models.1.href', '/tax/declarations?model=347&year=2026&period=0A')
            ->where('models.2.href', '/corporate-tax?year=2026'));
        $this->get('/tax/declarations?model=390&year=2026&period=0A')->assertOk();
        $this->get('/tax')->assertInertia(fn (Assert $p) => $p->where('canFile', true));

        $this->actingAs(User::factory()->create(['role' => 'manager']));
        $this->get('/fiscal/modelos?year=2026')->assertOk()->assertInertia(fn (Assert $p) => $p->where('models.0.href', null)->where('models.1.href', null));
        $this->get('/fiscal')->assertInertia(fn (Assert $p) => $p->where('capabilities.file', false));
        $this->get('/tax')->assertInertia(fn (Assert $p) => $p->where('canFile', false));
    }
}
