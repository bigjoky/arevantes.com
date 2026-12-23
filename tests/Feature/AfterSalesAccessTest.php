<?php

namespace Tests\Feature;

use App\Models\Installation;
use App\Models\InstallationAsset;
use App\Models\MaintenancePlan;
use App\Models\Permission;
use App\Models\Person;
use App\Models\Product;
use App\Models\SerialNumber;
use App\Models\ServiceCorrectivePlan;
use App\Models\ServiceCycleCommitment;
use App\Models\ServiceCycleCommunication;
use App\Models\ServiceCycleDeviation;
use App\Models\ServiceTicket;
use App\Models\TaxRate;
use App\Models\Unit;
use App\Models\User;
use App\Services\Ai\RelevantBusinessContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** SEC-ASSIGN-AFTERSALES: each commercial only reaches the after-sales of their own projects. */
class AfterSalesAccessTest extends TestCase
{
    use RefreshDatabase;

    private const TABLES = ['service_tickets', 'maintenance_plans', 'maintenance_plan_materials', 'service_cycle_commitments', 'service_cycle_communications', 'service_cycle_deviations', 'service_corrective_plans', 'service_corrective_actions', 'service_corrective_proposals', 'serial_numbers', 'work_orders', 'opportunities'];

    public function test_every_action_on_a_foreign_project_is_forbidden_and_changes_nothing(): void
    {
        $commercial = $this->commercial();
        $actions = $this->actions($this->project('AJENO', User::factory()->create(['role' => 'commercial'])));
        $before = $this->snapshot();
        foreach ($actions as [$method, $url, $data]) {
            $this->assertSame(403, $this->actingAs($commercial)->json($method, $url, $data)->status(), "$method $url");
        }
        $this->assertSame($before, $this->snapshot());
    }

    public function test_the_commercial_of_the_project_and_administrators_keep_every_action(): void
    {
        $commercial = $this->commercial();
        foreach ([$commercial, User::factory()->create(['role' => 'admin'])] as $index => $user) {
            foreach ($this->actions($this->project('PROPIO-'.$index, $commercial)) as [$method, $url, $data]) {
                $status = $this->actingAs($user)->json($method, $url, $data)->status();
                $this->assertNotContains($status, [403, 404, 500], "$method $url");
            }
        }
    }

    public function test_a_plan_cannot_be_moved_to_a_foreign_project(): void
    {
        $commercial = $this->commercial();
        $plan = $this->project('PROPIO', $commercial)['plan'];
        $foreign = $this->project('AJENO', null)['installation'];
        $this->actingAs($commercial)->patchJson("/after-sales/plans/{$plan->id}", ['installation_id' => $foreign->id, 'change_note' => 'Cambio de proyecto'])->assertForbidden();
        $this->assertNotSame($foreign->id, $plan->refresh()->installation_id);
    }

    public function test_unknown_records_still_answer_not_found(): void
    {
        $this->actingAs($this->commercial())->patchJson('/after-sales/tickets/999', ['status' => 'open'])->assertNotFound();
    }

    public function test_lists_counts_and_selectors_only_include_own_projects(): void
    {
        $commercial = $this->commercial();
        $own = $this->project('PROPIO', $commercial);
        // A customer of theirs also brings their projects, whoever leads them.
        $customer = $this->project('CLIENTE', null, Person::forceCreate(['category' => 'customer', 'first_name' => 'Ana', 'owner_user_id' => $commercial->id]));
        $foreign = $this->project('AJENO', User::factory()->create(['role' => 'commercial']));

        foreach ([[$commercial, 2, true], [User::factory()->create(['role' => 'admin']), 3, false]] as [$user, $total, $limited]) {
            $this->actingAs($user);
            $this->get('/after-sales')->assertOk()->assertInertia(fn (Assert $page) => $page->has('tickets', $total)
                ->where('counts.total', $total)->where('metrics.total', $total)->where('ownProjectsOnly', $limited)
                ->reloadOnly('installations', fn (Assert $page) => $page->has('installations', $total)));
            $this->get('/maintenance')->assertInertia(fn (Assert $page) => $page->has('plans', $total)->where('counts.total', $total)
                ->where('metrics.total', $total)->where('serviceCapacity.summary.due_plans', $total));
            $this->get('/maintenance?view=installations')->assertInertia(fn (Assert $page) => $page->has('items', $total)
                ->where('counts.total', $total)->where('counts.incidents', $total)->where('ownProjectsOnly', $limited));
            $this->get('/contracts-services')->assertInertia(fn (Assert $page) => $page->has('plans', $total)
                ->where('metrics.total', $total)->has('serviceEconomics.cycles', $total));
            $this->get('/assets')->assertInertia(fn (Assert $page) => $page->has('equipment', $total)->where('counts.total', $total));
            $this->get('/assets?view=warranties')->assertInertia(fn (Assert $page) => $page->has('warranties', $total)->where('metrics.total', $total));
            $this->get('/quality/service')->assertInertia(fn (Assert $page) => $page->has('deviations', $total)
                ->where('summary.deviations', $total)->where('summary.confirmed', $total)->where('summary.plannable', $total)
                ->where('summary.affected_assets', $total)->where('summary.completed_cycles', $total)
                ->where('summary.active_corrective_plans', $total)->where('summary.corrective_plans', $total)
                ->where('summary.overdue_corrective_actions', $total)->where('summary.pending_improvement_decisions', $total)
                ->has('businessLines', $total)->where('ownProjectsOnly', $limited)
                ->reloadOnly('deviationOptions', fn (Assert $page) => $page->has('deviationOptions', $total)));
            $this->get('/quality/service?view=plans')->assertInertia(fn (Assert $page) => $page->has('correctivePlans', $total));
            $this->get('/improvement-decisions')->assertInertia(fn (Assert $page) => $page->has('proposals.data', $total)->where('summary.open', $total));
            $group = collect($this->getJson(route('action-center'))->assertOk()->json('groups'))->first(fn ($group) => str_contains(json_encode($group['items']), '/improvement-decisions'));
            $this->assertCount($total, $group['items']);
            $context = app(RelevantBusinessContext::class)->search($user, 'mantenimiento');
            $this->assertStringContainsString('Plan PROPIO', $context);
            $this->assertSame(! $limited, str_contains($context, 'Plan AJENO'));
        }

        $this->actingAs($commercial);
        $this->get('/after-sales?installation='.$foreign['installation']->id)->assertInertia(fn (Assert $page) => $page->has('tickets', 0)->where('metrics.total', 0));
        $this->get('/execution/projects/'.$foreign['installation']->id)->assertOk()->assertInertia(fn (Assert $page) => $page->where('permissions.after_sales', false));
        $this->get('/execution/projects/'.$customer['installation']->id)->assertInertia(fn (Assert $page) => $page->where('permissions.after_sales', true));
        $this->assertNotNull($own['plan']);
    }

    public function test_the_quality_analysis_only_covers_own_projects(): void
    {
        $commercial = $this->commercial();
        $own = $this->project('PROPIO', $commercial);
        $foreign = $this->project('AJENO', null);
        ServiceCycleDeviation::query()->delete();
        $this->actingAs($commercial)->post('/after-sales/quality/analyse')->assertRedirect();
        $this->assertTrue(ServiceCycleDeviation::where('service_cycle_commitment_id', $own['commitment']->id)->exists());
        $this->assertFalse(ServiceCycleDeviation::where('service_cycle_commitment_id', $foreign['commitment']->id)->exists());
    }

    /** A commercial who was also granted the finance permissions one by one. */
    private function commercial(): User
    {
        $user = User::factory()->create(['role' => 'commercial']);
        foreach (['view-finance', 'manage-treasury'] as $key) {
            $user->permissionOverrides()->attach(Permission::where('key', $key)->firstOrFail(), ['allowed' => true]);
        }

        return $user->fresh();
    }

    /** @return array<string, mixed> */
    private function project(string $name, ?User $commercial, ?Person $customer = null): array
    {
        $customer ??= Person::create(['category' => 'customer', 'first_name' => $name]);
        $installation = Installation::create(['project_reference' => $name, 'person_id' => $customer->id, 'commercial_user_id' => $commercial?->id, 'service_type' => 'solar', 'status' => 'completed', 'site_address_line_1' => 'Calle Mayor 1', 'site_city' => 'Madrid', 'site_country' => 'ES']);
        $asset = InstallationAsset::create(['installation_id' => $installation->id, 'asset_tag' => 'EQ-'.$name, 'name' => 'Inversor', 'category' => 'inverter', 'status' => 'active']);
        $product = Product::create(['type' => 'product', 'sku' => 'P-'.$name, 'name' => 'Pieza '.$name, 'unit_id' => Unit::firstOrFail()->id, 'tax_rate_id' => TaxRate::firstOrFail()->id, 'sale_price' => 1, 'cost_price' => 1, 'track_stock' => true, 'is_active' => true]);
        $ticket = ServiceTicket::create(['installation_id' => $installation->id, 'number' => 'SAT-'.$name, 'kind' => 'incident', 'priority' => 'normal', 'status' => 'open', 'title' => 'Aviso']);
        $plan = MaintenancePlan::create(['installation_id' => $installation->id, 'name' => 'Plan '.$name, 'interval_months' => 12, 'starts_on' => today()->subYear(), 'next_due_on' => today()->addWeek(), 'contract_ends_on' => today()->addMonth(), 'is_active' => true]);
        $commitment = ServiceCycleCommitment::create(['maintenance_plan_id' => $plan->id, 'maintenance_plan_version' => 1, 'period_starts_on' => today()->subMonth(), 'period_ends_on' => today(), 'status' => 'completed', 'planned_minutes' => 60, 'planned_travel_km' => 5, 'capacity_snapshot' => [], 'technical_snapshot' => [], 'completion_snapshot' => ['time' => ['minutes' => 240, 'travel_km' => 80]], 'completed_at' => now(), 'approval_note' => 'Aprobado', 'approved_at' => now()]);
        $communication = ServiceCycleCommunication::create(['service_cycle_commitment_id' => $commitment->id, 'person_id' => $customer->id, 'type' => 'service_completed', 'channel' => 'email', 'status' => 'draft', 'subject' => 'Visita', 'message' => 'Visita terminada', 'scheduled_for' => now()]);
        $deviation = ServiceCycleDeviation::create(['service_cycle_commitment_id' => $commitment->id, 'business_line' => $name, 'category' => 'duration', 'status' => 'confirmed', 'summary' => 'Más tiempo del previsto', 'review_due_on' => today(), 'detected_at' => now()]);
        $deviation->assets()->attach($asset);
        $corrective = ServiceCorrectivePlan::create(['code' => 'CAP-'.$name, 'maintenance_plan_id' => $plan->id, 'title' => 'Corregir', 'root_cause_category' => 'process', 'root_cause_analysis' => 'Falta de preparación', 'status' => 'in_progress', 'target_date' => today(), 'baseline_snapshot' => []]);

        return [
            'installation' => $installation, 'product' => $product, 'ticket' => $ticket, 'plan' => $plan, 'commitment' => $commitment,
            'communication' => $communication, 'deviation' => $deviation, 'corrective' => $corrective,
            'material' => $plan->preventiveMaterials()->create(['product_id' => $product->id, 'quantity_per_visit' => 1, 'expected_usage_percent' => 100, 'minimum_stock' => 1]),
            'serial' => SerialNumber::create(['product_id' => $product->id, 'installation_id' => $installation->id, 'serial_number' => 'SN-'.$name, 'status' => 'installed']),
            'action' => $corrective->actions()->create(['type' => 'corrective', 'title' => 'Preparar', 'status' => 'open', 'due_on' => today()->subDay()]),
            'proposal' => $corrective->proposals()->create(['type' => 'maintenance_scope', 'title' => 'Ampliar', 'rationale' => 'Hace falta revisar más', 'payload' => ['proposed_change' => 'Ampliar el alcance'], 'status' => 'prepared']),
        ];
    }

    /** One request per address, valid enough for its owner to reach the business rules. @return list<array{0: string, 1: string, 2: array<string, mixed>}> */
    private function actions(array $record): array
    {
        $base = '/after-sales';
        $quality = $base.'/quality';
        $owner = User::factory()->create(['role' => 'admin'])->id;
        $note = 'Nota suficientemente larga';
        $id = fn (string $key) => $record[$key]->id;
        $plan = ['installation_id' => $id('installation'), 'name' => 'Nuevo plan', 'service_level' => 'standard', 'coverage_type' => 'preventive', 'interval_months' => 12, 'starts_on' => today()->toDateString(), 'renewal_notice_days' => 30, 'next_due_on' => today()->addMonth()->toDateString()];

        return [
            ['POST', "$base/tickets", ['installation_id' => $id('installation'), 'kind' => 'incident', 'priority' => 'normal', 'title' => 'Nueva']],
            ['PATCH', "$base/tickets/{$id('ticket')}", ['status' => 'in_progress']],
            ['POST', "$base/tickets/{$id('ticket')}/work-order", []],
            ['POST', "$base/plans", $plan],
            ['PATCH', "$base/plans/{$id('plan')}", ['name' => 'Cambiado', 'change_note' => $note]],
            ['POST', "$base/plans/{$id('plan')}/materials", ['product_id' => $id('product'), 'quantity_per_visit' => 2, 'expected_usage_percent' => 50, 'minimum_stock' => 1, 'change_note' => $note]],
            ['DELETE', "$base/plans/{$id('plan')}/materials/{$id('material')}", ['change_note' => $note]],
            ['POST', "$base/plans/{$id('plan')}/commitments", []],
            ['POST', "$base/plans/{$id('plan')}/renewal", []],
            ['POST', "$base/commitments/{$id('commitment')}/materialize", []],
            ['POST', "$base/commitments/{$id('commitment')}/schedule/confirm", []],
            ['POST', "$base/commitments/{$id('commitment')}/billing", []],
            ['POST', "$base/commitments/{$id('commitment')}/communications", []],
            ['POST', "$base/commitments/{$id('commitment')}/communications/{$id('communication')}/confirm", []],
            ['POST', "$base/commitments/{$id('commitment')}/communications/{$id('communication')}/sent", []],
            ['PATCH', "$base/warranties/{$id('serial')}", ['warranty_starts_on' => today()->toDateString(), 'warranty_ends_on' => today()->addYear()->toDateString()]],
            ['PATCH', "$quality/deviations/{$id('deviation')}", ['action' => 'resolve', 'note' => $note]],
            ['POST', "$quality/deviations/{$id('deviation')}/corrective-plans", ['deviation_ids' => [$id('deviation')], 'title' => 'Otro', 'root_cause_category' => 'process', 'root_cause_analysis' => $note, 'owner_id' => $owner, 'target_date' => today()->toDateString(), 'verification_cycles' => 1, 'action_type' => 'corrective', 'action_title' => 'Acción', 'action_owner_id' => $owner, 'action_due_on' => today()->toDateString()]],
            ['POST', "$quality/corrective-plans/{$id('corrective')}/actions", ['type' => 'corrective', 'title' => 'Otra', 'owner_id' => $owner, 'due_on' => today()->toDateString()]],
            ['POST', "$quality/corrective-plans/{$id('corrective')}/proposals", ['type' => 'maintenance_scope', 'title' => 'Otra', 'rationale' => $note, 'proposed_change' => $note]],
            ['PATCH', "$quality/corrective-actions/{$id('action')}", ['status' => 'completed', 'completion_note' => $note]],
            ['PATCH', "$quality/corrective-proposals/{$id('proposal')}", ['action' => 'reject', 'note' => $note]],
            ['POST', "/improvement-decisions/{$id('proposal')}/apply", []],
            ['PATCH', "/improvement-decisions/{$id('proposal')}/supersede", []],
            ['PATCH', "$quality/corrective-plans/{$id('corrective')}", ['action' => 'start_verification', 'note' => $note]],
        ];
    }

    private function snapshot(): string
    {
        return json_encode(array_map(fn (string $table) => DB::table($table)->orderBy('id')->get(), self::TABLES));
    }
}
