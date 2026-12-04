<?php

namespace Tests\Feature;

use App\Models\CommercialAgreementVersion;
use App\Models\User;
use App\Services\Commercial\AgreementWorkflow;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class CommercialAgreementWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_rejects_direct_changes_to_approved_versions(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Requires PostgreSQL trigger.');
        }
        $admin = User::factory()->create(['role' => 'admin']);
        $commercial = User::factory()->create(['role' => 'commercial']);
        $workflow = app(AgreementWorkflow::class);
        $draft = $workflow->draft($admin, $commercial, 'all', ['type' => 'fixed', 'amount' => '12'], '2090-01-01', null, 'Condiciones iniciales');
        $workflow->submit($admin, $draft, 'Solicitud de revisión');
        $workflow->approve($admin, $draft, 'Aprobación de prueba');
        try {
            DB::transaction(fn () => DB::table('commercial_agreement_versions')->where('id', $draft->id)->update(['conditions' => '{"type":"fixed","amount":"999"}']));
            $this->fail('PostgreSQL allowed an approved version to be changed.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('immutable', $exception->getMessage());
        }
        $this->assertSame('12', $draft->fresh()->conditions['amount']);
    }

    public function test_http_workflow_enforces_permissions_and_stale_revisions(): void
    {
        $this->travelTo('2026-11-11');
        $admin = User::factory()->create(['role' => 'admin']);
        $commercial = User::factory()->create(['role' => 'commercial']);
        $url = '/commercial/people/'.$commercial->id.'/agreements';
        $payload = ['effective_from' => '2026-12-01', 'effective_until' => null, 'reason' => 'Condiciones de prueba', 'conditions' => ['type' => 'percentage', 'base' => 'issued_invoice_net', 'rate' => '2.5']];
        $this->actingAs($commercial)->get($url)->assertForbidden();
        $this->post($url, $payload)->assertForbidden();
        $this->actingAs($admin)->post($url, $payload)->assertRedirect()->assertSessionHasNoErrors();
        $version = CommercialAgreementVersion::firstOrFail();
        $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('commercial-people/agreements')->where('versions.0.conditions.rate', '2.5')->where('versions.0.effective_from', '2026-12-01'));
        $this->post($url.'/'.$version->id.'/submit', ['revision' => 0, 'reason' => 'Enviado para revisión'])->assertSessionHasNoErrors();
        $this->post($url.'/'.$version->id.'/approve', ['revision' => 0, 'reason' => 'Aprobación verificada'])->assertSessionHasErrors('version');
        $this->post($url.'/'.$version->id.'/approve', ['revision' => 1, 'reason' => 'Aprobación verificada'])->assertSessionHasNoErrors();
        $this->assertSame('approved', $version->fresh()->status);
    }

    public function test_versions_are_audited_immutable_and_apply_by_date(): void
    {
        $this->travelTo('2026-11-11');
        $admin = User::factory()->create(['role' => 'admin']);
        $commercial = User::factory()->create(['role' => 'commercial']);
        $workflow = app(AgreementWorkflow::class);
        $first = $workflow->draft($admin, $commercial, 'all', ['type' => 'percentage', 'rate' => '2.5'], '2026-11-11', null, 'Primer acuerdo sintético');
        $workflow->submit($admin, $first, 'Enviado para revisión');
        $approved = $workflow->approve($admin, $first, 'Condiciones comprobadas');
        $this->assertSame('approved', $approved->status);
        $this->assertSame($approved->id, $workflow->approve($admin, $first, 'Reintento de aprobación')->id);
        $this->assertDatabaseCount('commercial_agreement_decisions', 3);
        $this->assertSame($approved->id, $workflow->applicable($admin, $commercial, '2026-11-15')->id);
        try {
            $approved->update(['conditions' => ['type' => 'fixed', 'amount' => '100']]);
            $this->fail('Approved versions must not be changed.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('version', $exception->errors());
        }
        $second = $workflow->draft($admin, $commercial, 'all', ['type' => 'fixed', 'amount' => '25'], '2026-12-01', '2026-12-31', 'Revisión sintética posterior');
        $workflow->submit($admin, $second, 'Enviado para revisión');
        $workflow->approve($admin, $second, 'Condiciones comprobadas');
        $this->assertSame($approved->id, $workflow->applicable($admin, $commercial, '2026-11-30')->id);
        $this->assertSame($second->id, $workflow->applicable($admin, $commercial, '2026-12-01')->id);
        $this->assertNull($workflow->applicable($admin, $commercial, '2027-01-01'));
        $this->assertSame('2.5', $approved->fresh()->conditions['rate']);
        $this->actingAs($admin)->get('/commercial/people/'.$commercial->id.'/agreements')->assertInertia(fn (AssertableInertia $page) => $page->where('versions.1.effective_from', '2026-11-11')->where('versions.1.superseded_at', '2026-12-01'));
    }

    public function test_users_without_contract_permission_cannot_create_drafts(): void
    {
        $commercial = User::factory()->create(['role' => 'commercial']);
        $this->expectException(HttpException::class);
        app(AgreementWorkflow::class)->draft($commercial, $commercial, 'all', ['type' => 'fixed', 'amount' => '1'], '2027-01-01', null, 'Prueba sin autorización');
    }

    public function test_draft_edits_and_rejection_are_recorded_without_approval(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $commercial = User::factory()->create(['role' => 'commercial']);
        $workflow = app(AgreementWorkflow::class);
        $draft = $workflow->draft($admin, $commercial, 'all', ['type' => 'fixed', 'amount' => '1'], '2090-01-01', null, 'Condición inicial ficticia');
        $workflow->edit($admin, $draft, ['type' => 'fixed', 'amount' => '2'], '2090-01-01', null, 'Ajuste de importe ficticio');
        $workflow->submit($admin, $draft, 'Solicitud de revisión');
        $workflow->reject($admin, $draft, 'Condición aún sin aceptar');
        $this->assertSame('draft', $draft->fresh()->status);
        $this->assertSame('2', $draft->fresh()->conditions['amount']);
        $decision = DB::table('commercial_agreement_decisions')->where('version_id', $draft->id)->where('decision', 'edited')->first();
        $this->assertSame('1', json_decode($decision->before, true)['conditions']['amount']);
        $this->assertSame('2', json_decode($decision->after, true)['conditions']['amount']);
        $this->assertNull($workflow->applicable($admin, $commercial, '2090-01-02'));
    }

    public function test_retroactive_approval_is_blocked(): void
    {
        $this->travelTo('2026-11-11');
        $admin = User::factory()->create(['role' => 'admin']);
        $commercial = User::factory()->create(['role' => 'commercial']);
        $workflow = app(AgreementWorkflow::class);
        $draft = $workflow->draft($admin, $commercial, 'all', ['type' => 'fixed', 'amount' => '1'], '2026-11-10', null, 'Prueba de fecha anterior');
        $workflow->submit($admin, $draft, 'Enviado para revisión');
        $this->expectException(ValidationException::class);
        $workflow->approve($admin, $draft, 'Intento de aprobación');
    }
}
