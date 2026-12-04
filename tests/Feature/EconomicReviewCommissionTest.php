<?php

namespace Tests\Feature;

use App\Models\EconomicReview;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Installation;
use App\Models\Person;
use App\Models\SalesDocument;
use App\Models\User;
use App\Services\Accounting\AccountingSynchronizer;
use App\Services\Commercial\AgreementWorkflow;
use App\Services\Commercial\AssignmentWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class EconomicReviewCommissionTest extends TestCase
{
    use RefreshDatabase;

    private function payload(User $commercial, array $extra = []): array
    {
        return array_replace(['operation_key' => (string) Str::uuid(), 'type' => 'out', 'effective_date' => today()->toDateString(), 'amount' => '40.00', 'concept' => 'DEMO-CTRL03 efectivo', 'method' => 'cash', 'third_party' => 'Etiqueta ignorada: manda beneficiario', 'economic_nature' => 'commercial_commission', 'commercial_user_id' => $commercial->id, 'commission_details' => [], 'document_status' => 'pending', 'status' => 'documentation', 'needs_correction' => false], $extra);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function agreement(User $admin, User $commercial)
    {
        $w = app(AgreementWorkflow::class);
        $v = $w->draft($admin, $commercial, 'all', ['type' => 'fixed', 'amount' => '40'], today()->toDateString(), null, 'Acuerdo sintético CTRL03');
        $w->submit($admin, $v, 'Revisión sintética CTRL03');

        return $w->approve($admin, $v, 'Aprobación sintética CTRL03');
    }

    public function test_cash_without_contract_stays_pending_and_retry_is_idempotent(): void
    {
        $this->actingAs($this->admin());
        $commercial = User::factory()->create(['role' => 'commercial']);
        $data = $this->payload($commercial);
        $official = DB::table('journal_entries')->count();
        $this->post('/administration/economic-review', $data)->assertSessionHasNoErrors()->assertRedirect();
        $this->post('/administration/economic-review', $data)->assertRedirect();
        $m = EconomicReview::sole();
        $this->assertSame($commercial->name, $m->third_party);
        $this->get('/administration/economic-review/'.$m->id)->assertInertia(fn ($p) => $p->where('commission.contract_valid', false)->where('commission.reference_amount', null)->where('verification.regularization', false)->etc());
        $this->get('/administration/economic-review?economic_nature=commercial_commission')->assertInertia(fn ($p) => $p->where('advanced.commission.count', 1)->where('advanced.commission.amount', 40)->where('advanced.commission.pendingCount', 1)->where('advanced.commission.documented', 0)->etc());
        $this->post('/administration/economic-review', [...$data, 'operation_key' => (string) Str::uuid(), 'type' => 'in'])->assertSessionHasErrors('type');
        $this->post('/administration/economic-review/'.$m->id, [...$data, 'version' => 1, 'economic_nature' => 'other', 'commission_details' => [], 'commercial_user_id' => null, 'review_reason' => 'Intento de quitar clasificación'])->assertSessionHasErrors('economic_nature');
        $this->assertSame($official, DB::table('journal_entries')->count());
        $this->assertDatabaseCount('economic_reviews', 1);
    }

    public function test_aggregates_filters_and_age_do_not_double_count(): void
    {
        $this->actingAs($this->admin());
        $c = User::factory()->create(['role' => 'commercial']);
        foreach ([['10.00', today()->toDateString(), 'primero'], ['20.00', today()->toDateString(), 'segundo'], ['30.00', today()->subMonths(2)->toDateString(), 'antiguo']] as [$amount,$date,$name]) {
            $this->post('/administration/economic-review', $this->payload($c, ['amount' => $amount, 'effective_date' => $date, 'concept' => 'DEMO-CTRL03 '.$name]))->assertSessionHasNoErrors();
        }
        $url = '/administration/economic-review?from='.today()->startOfMonth()->toDateString().'&commercial_user_id='.$c->id;
        $this->get($url)->assertInertia(fn ($p) => $p->where('advanced.commission.count', 2)->where('advanced.commission.amount', 30)->where('advanced.thirdParties.0.outgoing', 30)->where('dashboard.stages.0.total', 2)->has('rows.data', 2)->etc());
        $this->get('/administration/economic-review?age_band=0-30&bucket=pending')->assertInertia(fn ($p) => $p->has('rows.data', 3)->etc());
        $this->get('/administration/economic-review?month='.today()->format('Y-m'))->assertInertia(fn ($p) => $p->where('advanced.commission.count', 2)->etc());
    }

    public function test_contract_ownership_and_sensitive_access_are_enforced(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        $c = User::factory()->create(['role' => 'commercial']);
        $other = User::factory()->create(['role' => 'commercial']);
        $v = $this->agreement($admin, $c);
        $this->post('/administration/economic-review', $this->payload($other, ['commission_details' => ['agreement_version_id' => $v->id]]))->assertSessionHasErrors('commission_details.agreement_version_id');
        $this->post('/administration/economic-review', $this->payload($c, ['commission_details' => ['agreement_version_id' => $v->id]]))->assertSessionHasNoErrors();
        $m = EconomicReview::sole();
        Gate::define('view-commercial-sensitive-amounts', fn () => false);
        $this->get('/administration/economic-review')->assertInertia(fn ($p) => $p->where('canCommissions', false)->where('advanced.commission.count', 0)->has('agreementVersions', 0)->has('rows.data', 0)->etc());
        foreach (['/administration/economic-review/'.$m->id, '/administration/economic-review/'.$m->id.'/attachments/1', '/administration/economic-review?economic_nature=commercial_commission', '/administration/economic-review?commercial_user_id='.$c->id] as $url) {
            $this->get($url)->assertForbidden()->assertDontSee('DEMO-CTRL03');
        }
        $this->actingAs($c);
        $this->get('/administration/economic-review')->assertForbidden();
    }

    public function test_cash_requires_receipt_file_and_fiscal_reference_before_completion(): void
    {
        Storage::fake('local');
        $admin = $this->admin();
        $this->actingAs($admin);
        $c = User::factory()->create(['role' => 'commercial']);
        $v = $this->agreement($admin, $c);
        $cat = ExpenseCategory::firstOrCreate(['name' => 'DEMO-CTRL03'], ['code' => 'DEMO-CTRL03', 'is_active' => true]);
        $expense = Expense::withoutEvents(fn () => Expense::create(['expense_category_id' => $cat->id, 'number' => 'DEMO-CTRL03-G', 'type' => 'invoice', 'expense_date' => today(), 'subtotal' => '40', 'tax_amount' => 0, 'amount' => '40', 'currency_code' => 'EUR', 'status' => 'pending', 'issuer_tax_id' => 'B12345678', 'issuer_country' => 'ES', 'document_number' => 'DEMO-CTRL03-G']));
        $details = ['agreement_version_id' => $v->id, 'receipt_reference' => 'Recepción sintética DEMO-CTRL03'];
        $data = $this->payload($c, ['commission_details' => $details, 'linked_type' => 'expense', 'linked_id' => $expense->id, 'document_status' => 'receipt', 'review_reason' => 'Decisión sintética CTRL03 con evidencia']);
        $this->post('/administration/economic-review', $data)->assertRedirect()->assertSessionHasNoErrors();
        $m = EconomicReview::sole();
        $url = '/administration/economic-review/'.$m->id;
        $this->post($url, [...$data, 'version' => 1, 'confirm_stage' => 'documentation'])->assertSessionHasErrors('commission_details.receipt_reference');
        $this->post($url, [...$data, 'version' => 1, 'confirm_stage' => 'documentation', 'attachment' => UploadedFile::fake()->image('DEMO-CTRL03-recibo.png')])->assertSessionHasNoErrors();
        $this->post($url, [...$data, 'version' => 2, 'confirm_stage' => 'reconciliation'])->assertSessionHasNoErrors();
        $this->post($url, [...$data, 'version' => 3, 'confirm_stage' => 'accounting'])->assertSessionHasErrors('commission_details.fiscal_reference');
        $this->get('/administration/economic-review?bucket=commission_documented')->assertInertia(fn ($p) => $p->where('advanced.commission.documented', 1)->where('advanced.commission.pendingCount', 1)->etc());
        $this->assertDatabaseCount('economic_review_attachments', 1);
        $this->assertSame('pending', $expense->fresh()->status);
        $this->actingAs($c);
        $a = DB::table('economic_review_attachments')->sole();
        $this->get($url.'/attachments/'.$a->id)->assertForbidden();
    }

    public function test_saved_simulation_is_only_a_reference_and_changes_no_commercial_or_accounting_rows(): void
    {
        $this->travelTo('2026-11-17 10:00:00');
        $admin = $this->admin();
        $this->actingAs($admin);
        $c = User::factory()->create(['role' => 'commercial']);
        $v = $this->agreement($admin, $c);
        $person = Person::create(['category' => 'customer', 'first_name' => 'DEMO-CTRL03']);
        $installation = Installation::create(['person_id' => $person->id, 'service_type' => 'solar', 'status' => 'completed', 'project_reference' => 'DEMO-CTRL03', 'site_address_line_1' => 'Sintética']);
        $invoice = SalesDocument::create(['person_id' => $person->id, 'installation_id' => $installation->id, 'number' => 'DEMO-CTRL03-ORIGEN', 'type' => 'invoice', 'status' => 'issued', 'issue_date' => today(), 'issued_at' => now(), 'locked_at' => now(), 'subtotal' => '100', 'discount_amount' => 0, 'tax_amount' => '21', 'amount' => '121', 'customer_snapshot' => []]);
        app(AccountingSynchronizer::class)->syncSalesDocument($invoice, $admin->id);
        $w = app(AssignmentWorkflow::class);
        $assignment = $w->draft($admin, 'installation', $installation->id, today()->toDateString(), 'Reparto sintético CTRL03', [['commercial_user_id' => $c->id, 'share' => '100']], 'individual');
        $w->confirm($admin, $assignment);
        $before = DB::table('journal_entries')->count();
        $versions = DB::table('commercial_agreement_versions')->get()->toJson();
        $assignments = DB::table('commercial_assignment_versions')->get()->toJson();
        $data = $this->payload($c, ['amount' => '45.00', 'installation_id' => $installation->id, 'commission_details' => ['agreement_version_id' => $v->id, 'assignment_version_id' => $assignment, 'invoice_id' => $invoice->id, 'reference_date' => today()->toDateString()]]);
        $wrong = Installation::create(['service_type' => 'solar', 'status' => 'planned', 'project_reference' => 'DEMO-CTRL03-OTRA', 'site_address_line_1' => 'Otra sintética']);
        $this->post('/administration/economic-review', [...$data, 'installation_id' => $wrong->id])->assertSessionHasErrors('commission_details.assignment_version_id');
        $this->post('/administration/economic-review', $data)->assertSessionHasNoErrors();
        $m = EconomicReview::sole();
        $this->get('/administration/economic-review/'.$m->id)->assertInertia(fn ($p) => $p->where('commission.reference_amount', '40.00')->where('commission.difference', 5)->where('commission.reference_kind', 'simulation_only')->where('verification.regularization', false)->etc());
        $this->get('/administration/economic-review?bucket=commission_differences')->assertInertia(fn ($p) => $p->where('advanced.commission.amount', 45)->where('advanced.commission.differences', 1)->has('rows.data', 1)->etc());
        $this->assertSame($before, DB::table('journal_entries')->count());
        $this->assertSame($versions, DB::table('commercial_agreement_versions')->get()->toJson());
        $this->assertSame($assignments, DB::table('commercial_assignment_versions')->get()->toJson());
    }
}
