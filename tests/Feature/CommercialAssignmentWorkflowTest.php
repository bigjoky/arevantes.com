<?php

namespace Tests\Feature;

use App\Models\Opportunity;
use App\Models\Person;
use App\Models\User;
use App\Services\Commercial\AssignmentWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class CommercialAssignmentWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_assignment_requires_explicit_mode(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $commercial = User::factory()->create(['role' => 'commercial']);
        $person = Person::create(['category' => 'customer', 'first_name' => 'Synthetic']);
        $opportunity = Opportunity::create(['person_id' => $person->id, 'title' => 'Synthetic', 'stage' => 'new', 'owner_user_id' => $admin->id, 'created_by' => $admin->id]);
        $this->expectException(ValidationException::class);
        app(AssignmentWorkflow::class)->draft($admin, 'opportunity', $opportunity->id, '2090-01-01', 'Reparto sintético sin modalidad', [['commercial_user_id' => $commercial->id, 'share' => '100']]);
    }

    public function test_http_assignment_requires_contract_permission_and_can_be_confirmed(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $commercial = User::factory()->create(['role' => 'commercial']);
        $person = Person::create(['category' => 'customer', 'first_name' => 'Synthetic']);
        $opportunity = Opportunity::create(['person_id' => $person->id, 'title' => 'HTTP assignment', 'stage' => 'new', 'owner_user_id' => $admin->id, 'created_by' => $admin->id]);
        $url = '/commercial/people/'.$commercial->id.'/assignments';
        $payload = ['commission_mode' => 'individual', 'target_type' => 'opportunity', 'target_id' => $opportunity->id, 'effective_from' => '2090-01-01', 'reason' => 'Reparto sintético de prueba', 'members' => [['commercial_user_id' => (string) $commercial->id, 'share' => '100']]];
        $this->actingAs($commercial)->post($url, $payload)->assertForbidden();
        $this->actingAs($admin)->post($url, $payload)->assertRedirect()->assertSessionHasNoErrors();
        $id = DB::table('commercial_assignment_versions')->value('id');
        $this->post($url.'/'.$id.'/confirm')->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('commercial_assignment_versions', ['id' => $id, 'status' => 'confirmed']);
    }

    public function test_shared_assignment_requires_exact_total_and_preserves_operational_owner(): void
    {
        $this->travelTo('2026-11-11');
        $admin = User::factory()->create(['role' => 'admin']);
        $first = User::factory()->create(['role' => 'commercial']);
        $second = User::factory()->create(['role' => 'commercial']);
        $person = Person::create(['category' => 'customer', 'first_name' => 'Synthetic']);
        $opportunity = Opportunity::create(['person_id' => $person->id, 'title' => 'Synthetic assignment', 'stage' => 'new', 'owner_user_id' => $admin->id, 'created_by' => $admin->id]);
        $workflow = app(AssignmentWorkflow::class);
        $incomplete = $workflow->draft($admin, 'opportunity', $opportunity->id, '2026-11-11', 'Reparto incompleto de prueba', [['commercial_user_id' => $first->id, 'share' => '40']], 'individual');
        try {
            $workflow->confirm($admin, $incomplete);
            $this->fail('An incomplete share must not be confirmed.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('assignment', $exception->errors());
        }
        $complete = $workflow->draft($admin, 'opportunity', $opportunity->id, '2026-11-11', 'Reparto compartido de prueba', [['commercial_user_id' => $first->id, 'share' => '40'], ['commercial_user_id' => $second->id, 'share' => '60']], 'individual');
        $workflow->confirm($admin, $complete);
        $workflow->confirm($admin, $complete);
        $this->assertDatabaseHas('commercial_assignment_versions', ['id' => $incomplete, 'status' => 'draft']);
        $this->assertDatabaseHas('commercial_assignment_versions', ['id' => $complete, 'status' => 'confirmed']);
        $this->assertSame(2, DB::table('commercial_assignment_members')->where('assignment_version_id', $complete)->count());
        $this->assertSame($admin->id, $opportunity->fresh()->owner_user_id);
    }

    public function test_existing_commercial_permissions_do_not_grant_assignment_management(): void
    {
        $commercial = User::factory()->create(['role' => 'commercial']);
        $this->expectException(HttpException::class);
        app(AssignmentWorkflow::class)->draft($commercial, 'opportunity', 123, '2090-01-01', 'Sin permiso contractual', []);
    }
}
