<?php

namespace Tests\Feature;

use App\Models\CrmActivity;
use App\Models\Installation;
use App\Models\Permission;
use App\Models\PermissionProfile;
use App\Models\Quote;
use App\Models\SalesDocument;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Projects\ProjectBilling;
use App\Services\Projects\ProjectDeletion;
use App\Services\Projects\ProjectJourney;
use App\Services\Quotes\QuoteStatusWorkflow;
use App\Services\Work\InstallationWorkOrderSynchronizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProjectDataProtectionTest extends TestCase
{
    use RefreshDatabase;

    private function project(array $attributes = []): Installation
    {
        return Installation::create([...['project_reference' => 'PRJ-DATA', 'site_name' => 'Nave', 'service_type' => 'solar', 'status' => 'approved', 'site_address_line_1' => 'Calle Sol 1', 'estimated_budget' => 100], ...$attributes]);
    }

    private function userWithPermissions(array $permissionKeys): User
    {
        $profile = PermissionProfile::create([
            'name' => 'Perfil parcial',
            'slug' => 'partial-'.str()->random(8),
            'is_system' => false,
        ]);
        $profile->permissions()->sync(
            Permission::whereIn('key', $permissionKeys)->pluck('id')->all(),
        );

        return User::factory()->create([
            'role' => 'commercial',
            'permission_profile_id' => $profile->id,
        ]);
    }

    /** A new table linked to projects must be classified before its records can be lost. */
    public function test_every_table_linked_to_a_project_is_classified_for_deletion(): void
    {
        $linked = [];
        foreach (Schema::getTables() as $table) {
            foreach (Schema::getForeignKeys($table['name']) as $key) {
                if ($key['foreign_table'] === 'installations' && $key['columns'] === ['installation_id']) {
                    $linked[] = $table['name'];
                }
            }
        }
        $classified = [...array_keys(ProjectDeletion::RECORDS), ...ProjectDeletion::AUXILIARY];

        $this->assertNotEmpty($linked);
        $this->assertSame([], array_values(array_diff($linked, $classified)));
        $this->assertSame([], array_values(array_filter($classified, fn ($table) => Schema::hasTable($table) && ! Schema::hasColumn($table, 'installation_id'))));
    }

    public function test_a_project_with_records_cannot_be_deleted_and_an_empty_one_can(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $project = $this->project();
        $quote = Quote::create(['installation_id' => $project->id, 'number' => 'PRE-1', 'status' => 'draft', 'service_type' => 'solar', 'amount' => 100]);
        $order = WorkOrder::create(['installation_id' => $project->id, 'number' => 'OT-1', 'title' => 'Montaje', 'kind' => 'installation', 'status' => 'planned']);

        $this->withExceptionHandling()->actingAs($user)->from('/execution/projects/'.$project->id)
            ->delete(route('installations.destroy', $project))->assertSessionHasErrors('project');
        $this->assertModelExists($project);
        $this->assertModelExists($quote);
        $this->assertModelExists($order);
        $this->get('/execution/projects/'.$project->id)->assertInertia(fn (Assert $page) => $page
            ->missing('deletionBlockers')
            ->reloadOnly('deletionBlockers', fn (Assert $reload) => $reload->where('deletionBlockers', ['presupuestos', 'órdenes de trabajo'])));

        $empty = $this->project(['project_reference' => 'PRJ-EMPTY']);
        $this->delete(route('installations.destroy', $empty))->assertRedirect(route('execution.projects.index'));
        $this->assertModelMissing($empty);
    }

    public function test_accepting_a_quote_never_sends_started_work_back(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        foreach (['quoted' => 'approved', 'scheduled' => 'scheduled', 'in_progress' => 'in_progress', 'completed' => 'completed'] as $before => $after) {
            $project = $this->project(['project_reference' => 'PRJ-'.$before, 'status' => $before]);
            $quote = Quote::create(['installation_id' => $project->id, 'number' => 'PRE-'.$before, 'status' => 'sent', 'service_type' => 'solar', 'amount' => 250]);
            app(QuoteStatusWorkflow::class)->apply($quote, 'accepted', $user);
            $this->assertSame($after, $project->fresh()->status);
            $this->assertEquals(250, $project->fresh()->estimated_budget);
        }
    }

    public function test_a_later_survey_never_undoes_started_work(): void
    {
        foreach (['approved' => 'survey_booked', 'in_progress' => 'in_progress', 'completed' => 'completed', 'cancelled' => 'cancelled'] as $before => $after) {
            $project = $this->project(['project_reference' => 'PRJ-'.$before, 'status' => $before]);
            $order = WorkOrder::create(['installation_id' => $project->id, 'number' => 'OT-'.$before, 'title' => 'Visita', 'kind' => 'survey', 'status' => 'planned', 'scheduled_start' => now()->addDay()]);
            app(InstallationWorkOrderSynchronizer::class)->sync($order);
            $this->assertSame($after, $project->fresh()->status);
        }
    }

    public function test_converting_an_activity_does_not_reopen_a_finished_project(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $project = $this->project(['status' => 'completed']);
        $activity = CrmActivity::create(['installation_id' => $project->id, 'created_by' => $user->id, 'type' => 'visit', 'title' => 'Revisar', 'status' => 'pending', 'priority' => 'normal', 'starts_at' => now()->addDay()]);
        $this->actingAs($user)->post(route('activities.work-order.store', $activity), ['kind' => 'survey'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNotNull($activity->fresh()->work_order_id);
        $this->assertSame('completed', $project->fresh()->status);
    }

    public function test_editing_without_finance_permission_keeps_the_hidden_amount(): void
    {
        $project = $this->project(['estimated_budget' => 4321]);
        $data = ['service_type' => 'solar', 'status' => 'approved', 'site_name' => 'Nave nueva', 'site_address_line_1' => 'Calle Sol 1', 'project_reference' => 'PRJ-DATA'];
        $without = $this->userWithPermissions(['view-installations', 'manage-installations']);
        $project->update(['technician_user_id' => $without->id]);
        $this->actingAs($without)->put(route('installations.update', $project), $data)->assertSessionHasNoErrors()
            ->assertRedirect(route('execution.projects.show', $project));
        $this->assertEquals(4321, $project->fresh()->estimated_budget);
        $this->assertSame('Nave nueva', $project->fresh()->site_name);
        $this->get('/execution/projects/'.$project->id)->assertInertia(fn (Assert $page) => $page->missing('installation.financial_status')->missing('installation.estimated_budget')->missing('advance'));

        $this->actingAs(User::factory()->create(['role' => 'admin']))->put(route('installations.update', $project), [...$data, 'estimated_budget' => 5000])->assertSessionHasNoErrors();
        $this->assertEquals(5000, $project->fresh()->estimated_budget);
    }

    public function test_a_project_created_by_hand_always_gets_a_reference(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post(route('installations.store'), ['service_type' => 'solar', 'status' => 'lead', 'site_name' => 'Manual', 'site_address_line_1' => 'Calle Sol 2'])
            ->assertSessionHasNoErrors();
        $project = Installation::where('site_name', 'Manual')->firstOrFail();
        $this->assertSame($project->generatedProjectReference(), $project->project_reference);
    }

    public function test_billing_subtracts_credit_notes_and_ignores_cancelled_documents(): void
    {
        $project = $this->project();
        foreach ([['invoice', 'issued', 1000], ['credit_note', 'issued', -200], ['invoice', 'cancelled', 700], ['invoice', 'draft', 300]] as $i => [$type, $status, $amount]) {
            SalesDocument::withoutEvents(fn () => SalesDocument::forceCreate(['installation_id' => $project->id, 'type' => $type, 'status' => $status, 'number' => 'F-'.$i, 'subtotal' => $amount, 'tax_amount' => 0, 'customer_snapshot' => [], 'amount' => $amount, 'issue_date' => '2026-10-01']));
        }
        $billing = app(ProjectBilling::class)->for($project);
        $this->assertSame(800.0, $billing['invoiced']);
        $this->assertSame(0.0, $billing['collected']);
        $this->assertCount(1, $billing['drafts']);
    }

    public function test_the_next_step_follows_the_phase_of_the_project(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $next = fn (string $status) => app(ProjectJourney::class)->for(auth()->user(), $this->project(['project_reference' => 'PRJ-N-'.$status, 'status' => $status]))['next']['key'] ?? null;
        $this->assertNull($next('cancelled'));
        $this->assertNotContains($next('completed'), ['quote', 'technical', 'materials', 'planning', 'execution']);
        $this->assertNotContains($next('in_progress'), ['quote', 'closure']);
        $this->assertSame('quote', $next('approved'));
    }
}
