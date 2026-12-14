<?php

namespace Tests\Feature;

use App\Models\Installation;
use App\Models\MaintenancePlan;
use App\Models\Person;
use App\Models\ServiceCycleCommitment;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderTemplate;
use App\Services\Work\WorkOrderFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WorkOrderChecklistTranslationTest extends TestCase
{
    use RefreshDatabase;

    private const ENGLISH = 'Record equipment and serial numbers';

    private const SPANISH = 'Registrar los equipos y sus números de serie';

    private Installation $installation;

    protected function setUp(): void
    {
        parent::setUp();
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Ana', 'country' => 'Spain']);
        $this->installation = Installation::create(['person_id' => $customer->id, 'service_type' => 'solar', 'site_name' => 'Casa', 'site_address_line_1' => 'Calle Sol']);
    }

    private function translate(): void
    {
        (require database_path('migrations/2026_12_15_090000_translate_work_order_checklists.php'))->up();
    }

    private function order(string $number, array $data = []): WorkOrder
    {
        $order = WorkOrder::create(['installation_id' => $this->installation->id, 'created_by' => User::factory()->create()->id, 'number' => $number, 'title' => 'Montaje', 'status' => 'in_progress', 'kind' => 'installation', ...$data]);
        $order->checklistItems()->create(['position' => 1, 'label' => self::ENGLISH, 'is_required' => false, 'completed_at' => '2026-12-01 10:00:00', 'notes' => 'Hecho']);
        $order->checklistItems()->create(['position' => 2, 'label' => 'Check the office note', 'is_required' => true]);

        return $order;
    }

    public function test_system_templates_and_new_orders_are_in_spanish(): void
    {
        $labels = WorkOrderTemplate::where('is_system', true)->get()->flatMap(fn ($template) => array_column($template->checklist, 'label'));
        $this->assertGreaterThan(60, $labels->count());
        $order = fn (string $kind) => app(WorkOrderFactory::class)->create(['installation_id' => $this->installation->id, 'kind' => $kind], User::factory()->create()->id)->checklistItems()->pluck('label');
        $this->assertContains('Confirmar las necesidades del cliente y el alcance', $order('survey'));
        // Sin plantilla: la lista general.
        $labels = $labels->concat($repair = $order('repair'));
        $this->assertContains('Confirmar la avería comunicada', $repair);
        $this->assertSame([], $labels->filter(fn ($label) => preg_match('/\b(the|and|confirm|record|complete|verify|test|check|customer)\b/i', $label))->values()->all());
    }

    public function test_only_original_texts_of_open_orders_change(): void
    {
        $open = $this->order('OT-1');
        $signed = $this->order('OT-2', ['signed_at' => '2026-12-02 10:00:00']);
        $closed = $this->order('OT-3', ['status' => 'completed']);
        $cancelled = $this->order('OT-4', ['status' => 'cancelled']);
        $template = WorkOrderTemplate::create(['name' => 'De la oficina', 'kind' => 'installation', 'title' => 'Montaje', 'estimated_duration_minutes' => 60, 'checklist' => [['label' => self::ENGLISH, 'is_required' => false], ['label' => 'Our own step', 'is_required' => true], 'Configure monitoring']]);
        $before = DB::table('work_orders')->orderBy('id')->pluck('updated_at', 'id')->all();
        $items = DB::table('work_order_checklist_items')->orderBy('id')->get()->map(fn ($item) => collect((array) $item)->except('label')->all())->all();

        $this->travel(1)->hours();
        $this->translate();
        $this->translate();

        $this->assertSame([self::SPANISH, 'Check the office note'], $open->checklistItems()->orderBy('position')->pluck('label')->all());
        foreach ([$signed, $closed, $cancelled] as $order) {
            $this->assertSame(self::ENGLISH, $order->checklistItems()->where('position', 1)->value('label'));
        }
        $this->assertSame($before, DB::table('work_orders')->orderBy('id')->pluck('updated_at', 'id')->all());
        $this->assertSame($items, DB::table('work_order_checklist_items')->orderBy('id')->get()->map(fn ($item) => collect((array) $item)->except('label')->all())->all());
        $this->assertEquals([['label' => self::SPANISH, 'is_required' => false], ['label' => 'Our own step', 'is_required' => true], 'Configurar la monitorización'], $template->fresh()->checklist);
    }

    public function test_maintenance_visits_without_an_order_are_translated(): void
    {
        $plan = MaintenancePlan::create(['installation_id' => $this->installation->id, 'name' => 'Anual', 'interval_months' => 12, 'starts_on' => today(), 'next_due_on' => today()->addMonth(), 'is_active' => true]);
        $cycle = fn (int $month, array $data = []) => ServiceCycleCommitment::create(['maintenance_plan_id' => $plan->id, 'maintenance_plan_version' => 1, 'period_starts_on' => today()->addMonths($month), 'period_ends_on' => today()->addMonths($month + 1)->subDay(), 'status' => 'approved', 'planned_visits' => 1, 'planned_minutes' => 60, 'planned_travel_km' => 5, 'planned_revenue' => 200, 'planned_labor_cost' => 50, 'planned_travel_cost' => 5, 'capacity_snapshot' => [], 'approval_note' => 'Aprobado', 'approved_by' => User::factory()->create()->id, 'approved_at' => now(), 'technical_snapshot' => ['plan' => ['name' => 'Anual'], 'template' => ['title' => 'Visita', 'checklist' => [['label' => 'Inspect and clean equipment', 'is_required' => true]]]], ...$data]);
        $pending = $cycle(1);
        $materialized = $cycle(3, ['work_order_id' => $this->order('OT-1')->id]);
        $this->translate();
        $this->assertEquals(['plan' => ['name' => 'Anual'], 'template' => ['title' => 'Visita', 'checklist' => [['label' => 'Revisar y limpiar los equipos', 'is_required' => true]]]], $pending->fresh()->technical_snapshot);
        $this->assertSame('Inspect and clean equipment', $materialized->fresh()->technical_snapshot['template']['checklist'][0]['label']);
    }
}
