<?php

namespace Tests\Feature;

use App\Models\CommercialAgreementException;
use App\Models\Installation;
use App\Models\Person;
use App\Models\User;
use App\Services\Commercial\AgreementWorkflow;
use App\Services\Commercial\ExceptionWorkflow;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CommercialExceptionWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_submitted_exception_can_only_be_rejected_once_with_permission_reason_and_confirmation(): void
    {
        $this->travelTo('2026-11-13');
        $admin = User::factory()->create(['role' => 'admin']);
        $commercial = User::factory()->create(['role' => 'commercial']);
        $workflow = app(AgreementWorkflow::class);
        $version = $workflow->draft($admin, $commercial, 'all', ['type' => 'fixed', 'amount' => '50'], '2026-11-13', null, 'Acuerdo sintético inicial');
        $workflow->submit($admin, $version, 'Envío a revisión sintética');
        $workflow->approve($admin, $version, 'Aprobación sintética inicial');
        $exceptions = app(ExceptionWorkflow::class);
        $approved = $exceptions->draft($admin, $version, 'all', null, 1, '2026-11-13', null, ['type' => 'fixed', 'amount' => '80'], 'Excepción aprobada sintética');
        $exceptions->approve($admin, $approved, 'Aprobación sintética inicial', 0);
        $draft = $exceptions->draft($admin, $version, 'all', null, 2, '2026-11-13', null, ['type' => 'fixed', 'amount' => '100'], 'Excepción rechazada sintética');
        $root = '/commercial/people/'.$commercial->id.'/agreements/'.$version->id.'/exceptions/';
        $reject = ['revision' => 0, 'reason' => 'Rechazo sintético de prueba', 'confirmed' => true];
        $this->actingAs($commercial)->post($root.$draft->id.'/submit', ['revision' => 0, 'reason' => 'Envío sintético a revisión'])->assertForbidden();
        $this->actingAs($commercial)->post($root.$draft->id.'/reject', $reject)->assertForbidden();
        $this->actingAs($admin)->post($root.$draft->id.'/reject', $reject)->assertSessionHasErrors('exception');
        $this->post($root.$draft->id.'/submit', ['revision' => 0, 'reason' => 'Envío sintético a revisión'])->assertSessionHasNoErrors();
        $this->post($root.$draft->id.'/submit', ['revision' => 0, 'reason' => 'Envío sintético duplicado'])->assertSessionHasErrors('exception');
        $reject['revision'] = 1;
        $this->post($root.$draft->id.'/reject', [...$reject, 'reason' => ''])->assertSessionHasErrors('reason');
        $this->post($root.$draft->id.'/reject', [...$reject, 'confirmed' => false])->assertSessionHasErrors('confirmed');
        $this->post($root.$draft->id.'/reject', $reject)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('commercial_agreement_exceptions', ['id' => $draft->id, 'status' => 'rejected', 'revision' => 2]);
        $this->assertDatabaseHas('commercial_exception_decisions', ['exception_id' => $draft->id, 'actor_id' => $admin->id, 'decision' => 'rejected', 'reason' => $reject['reason']]);
        $this->assertSame($approved->id, $exceptions->applicable($version, 'installation', 1, '2026-11-13')->id);
        $this->post($root.$draft->id.'/reject', $reject)->assertSessionHasErrors('exception');
        $this->post($root.$draft->id.'/approve', ['revision' => 2, 'reason' => 'Aprobación sintética improcedente'])->assertSessionHasErrors('exception');
        $this->post($root.$approved->id.'/reject', ['revision' => 1, 'reason' => 'Rechazo sintético improcedente', 'confirmed' => true])->assertSessionHasErrors('exception');
        $this->assertSame(1, DB::table('commercial_exception_decisions')->where('exception_id', $draft->id)->where('decision', 'rejected')->count());
    }

    public function test_http_exception_creation_and_approval_require_contract_permissions(): void
    {
        $this->travelTo('2026-11-13');
        $admin = User::factory()->create(['role' => 'admin']);
        $commercial = User::factory()->create(['role' => 'commercial']);
        $workflow = app(AgreementWorkflow::class);
        $version = $workflow->draft($admin, $commercial, 'all', ['type' => 'fixed', 'amount' => '50'], '2026-11-13', null, 'Acuerdo sintético inicial');
        $workflow->submit($admin, $version, 'Envío a revisión sintética');
        $workflow->approve($admin, $version, 'Aprobación sintética inicial');
        $url = '/commercial/people/'.$commercial->id.'/agreements/'.$version->id.'/exceptions';
        $payload = ['scope_type' => 'all', 'scope_id' => null, 'priority' => '10', 'effective_from' => '2026-11-13', 'reason' => 'Excepción general sintética', 'conditions' => ['type' => 'fixed', 'amount' => '100']];
        $this->actingAs($commercial)->post($url, $payload)->assertForbidden();
        $this->actingAs($admin)->post($url, $payload)->assertRedirect()->assertSessionHasNoErrors();
        $id = CommercialAgreementException::firstOrFail()->id;
        $this->actingAs($commercial)->post($url.'/'.$id.'/approve', ['revision' => 0, 'reason' => 'Aprobación sintética de prueba'])->assertForbidden();
        $this->actingAs($admin)->post($url.'/'.$id.'/approve', ['revision' => 0, 'reason' => 'Aprobación sintética de prueba'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('commercial_agreement_exceptions', ['id' => $id, 'status' => 'approved']);
    }

    public function test_specificity_and_priority_are_deterministic_and_approved_conditions_are_immutable(): void
    {
        $this->travelTo('2026-11-13');
        $admin = User::factory()->create(['role' => 'admin']);
        $commercial = User::factory()->create(['role' => 'commercial']);
        $person = Person::create(['category' => 'customer', 'first_name' => 'Synthetic']);
        $installation = Installation::create(['person_id' => $person->id, 'service_type' => 'solar', 'status' => 'completed', 'project_reference' => 'DEMO-COM01A2-EX', 'site_address_line_1' => 'Synthetic']);
        $agreements = app(AgreementWorkflow::class);
        $version = $agreements->draft($admin, $commercial, 'all', ['type' => 'fixed', 'amount' => '50'], '2026-11-13', null, 'Acuerdo sintético inicial');
        $agreements->submit($admin, $version, 'Envío a revisión sintética');
        $agreements->approve($admin, $version, 'Aprobación sintética inicial');
        $service = app(ExceptionWorkflow::class);
        $general = $service->draft($admin, $version, 'all', null, 100, '2026-11-13', null, ['type' => 'fixed', 'amount' => '80'], 'Excepción general sintética');
        $service->approve($admin, $general, 'Aprobación general sintética', 0);
        $specific = $service->draft($admin, $version, 'installation', $installation->id, 1, '2026-11-13', null, ['type' => 'fixed', 'amount' => '90'], 'Excepción específica sintética');
        $this->assertSame($general->id, $service->applicable($version, 'installation', $installation->id, '2026-11-13')->id);
        $specific = $service->approve($admin, $specific, 'Aprobación específica sintética', 0);
        $this->assertSame($specific->id, $service->applicable($version, 'installation', $installation->id, '2026-11-13')->id);
        $higher = $service->draft($admin, $version, 'installation', $installation->id, 2, '2026-11-13', null, ['type' => 'fixed', 'amount' => '100'], 'Excepción prioritaria sintética');
        $service->approve($admin, $higher, 'Aprobación prioritaria sintética', 0);
        $this->assertSame($higher->id, $service->applicable($version, 'installation', $installation->id, '2026-11-13')->id);
        $ambiguous = $service->draft($admin, $version, 'installation', $installation->id, 2, '2026-11-13', null, ['type' => 'fixed', 'amount' => '200'], 'Excepción ambigua sintética');
        try {
            $service->approve($admin, $ambiguous, 'Aprobación ambigua sintética', 0);
            $this->fail('Ambiguous overlapping exceptions must not be approved.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('exception', $exception->errors());
        }
        DB::table('commercial_agreement_exceptions')->where('id', $ambiguous->id)->update(['status' => 'rejected']);
        $this->assertSame($higher->id, $service->applicable($version, 'installation', $installation->id, '2026-11-13')->id);
        try {
            $specific->update(['priority' => 999]);
            $this->fail('Approved exceptions must not be changed.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('exception', $exception->errors());
        }
        $this->assertSame(1, $specific->fresh()->priority);
        if (DB::getDriverName() === 'pgsql') {
            try {
                DB::transaction(fn () => DB::table('commercial_agreement_exceptions')->where('id', $specific->id)->update(['priority' => 999]));
                $this->fail('PostgreSQL allowed an approved exception to be changed.');
            } catch (QueryException $exception) {
                $this->assertStringContainsString('immutable', $exception->getMessage());
            }
        }
        $this->assertDatabaseCount('commercial_exception_decisions', 7);
    }
}
