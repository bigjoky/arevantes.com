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

class WorkOrderTemplateTextTranslationTest extends TestCase
{
    use RefreshDatabase;

    private const EVIDENCE = [['key' => 'final_installation', 'label' => 'Finished installation', 'kind' => 'photo', 'min_count' => 1], ['key' => 'roof', 'label' => 'Roof from the street', 'kind' => 'photo', 'min_count' => 2]];

    private const DOCUMENTS = [['key' => 'work_report', 'label' => 'Signed work report']];

    private Installation $installation;

    protected function setUp(): void
    {
        parent::setUp();
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Ana', 'country' => 'Spain']);
        $this->installation = Installation::create(['person_id' => $customer->id, 'service_type' => 'solar', 'site_name' => 'Casa', 'site_address_line_1' => 'Calle Sol']);
    }

    private function translate(): void
    {
        (require database_path('migrations/2026_12_15_120000_translate_work_order_template_texts.php'))->up();
    }

    private function order(string $number, array $data = []): WorkOrder
    {
        return WorkOrder::create(['installation_id' => $this->installation->id, 'created_by' => User::factory()->create()->id, 'number' => $number, 'title' => 'Solar installation', 'status' => 'scheduled', 'kind' => 'installation', 'required_evidence' => self::EVIDENCE, 'handover_documents' => self::DOCUMENTS, ...$data]);
    }

    public function test_system_templates_and_new_orders_are_in_spanish(): void
    {
        $templates = WorkOrderTemplate::where('is_system', true)->get();
        $this->assertCount(15, $templates);
        $texts = $templates->flatMap(fn ($template) => [$template->name, $template->title, ...array_column($template->required_evidence ?? [], 'label'), ...array_column($template->handover_documents ?? [], 'label')]);
        $this->assertContains('Fotovoltaica · Instalación', $texts);
        $this->assertContains('Seguridad · Puesta en marcha', $texts);
        $this->assertSame([], $texts->filter(fn ($text) => preg_match('/\b(the|and|survey|installation|commissioning|report|guide|before|work|overview|test)\b/i', $text))->values()->all());
        // Las claves no cambian.
        $this->assertContains('final_installation', $templates->flatMap(fn ($template) => array_column($template->required_evidence ?? [], 'key')));

        $order = app(WorkOrderFactory::class)->create(['installation_id' => $this->installation->id, 'kind' => 'repair'], User::factory()->create()->id);
        $this->assertSame('Reparación', $order->title);
        $order = app(WorkOrderFactory::class)->create(['installation_id' => $this->installation->id, 'kind' => 'installation'], User::factory()->create()->id);
        $this->assertSame('Instalación fotovoltaica', $order->title);
        $this->assertContains('Instalación terminada', array_column($order->required_evidence, 'label'));
    }

    public function test_only_original_texts_of_open_orders_change(): void
    {
        $open = $this->order('OT-1');
        $own = $this->order('OT-2', ['title' => 'Cambiar inversor']);
        $closed = [$this->order('OT-3', ['status' => 'completed']), $this->order('OT-4', ['status' => 'cancelled']), $this->order('OT-5', ['signed_at' => '2026-12-02 10:00:00'])];
        $template = WorkOrderTemplate::create(['name' => 'Repair', 'kind' => 'repair', 'title' => 'Repair', 'estimated_duration_minutes' => 60, 'checklist' => [], 'required_evidence' => self::EVIDENCE]);
        // Plantilla de serie aún en inglés cuyo nombre en español ya usa la oficina.
        DB::table('work_order_templates')->where('name', 'Seguridad · Instalación')->update(['name' => 'Security · Installation']);
        WorkOrderTemplate::create(['name' => 'Seguridad · Instalación', 'kind' => 'installation', 'title' => 'Mía', 'estimated_duration_minutes' => 60, 'checklist' => []]);
        $before = DB::table('work_orders')->orderBy('id')->get(['id', 'status', 'updated_at'])->all();

        $this->travel(1)->hours();
        $this->translate();
        $this->translate();

        $open->refresh();
        $this->assertSame('Instalación fotovoltaica', $open->title);
        $this->assertSame([['key' => 'final_installation', 'label' => 'Instalación terminada', 'kind' => 'photo', 'min_count' => 1], self::EVIDENCE[1]], $open->required_evidence);
        $this->assertSame([['key' => 'work_report', 'label' => 'Parte de trabajo firmado']], $open->handover_documents);
        $this->assertSame('Cambiar inversor', $own->fresh()->title);
        foreach ($closed as $order) {
            $order->refresh();
            $this->assertSame(['Solar installation', self::EVIDENCE, self::DOCUMENTS], [$order->title, $order->required_evidence, $order->handover_documents]);
        }
        $this->assertEquals($before, DB::table('work_orders')->orderBy('id')->get(['id', 'status', 'updated_at'])->all());
        // Plantilla de la oficina: título traducido si coincide, nombre propio intacto.
        $this->assertSame(['Repair', 'Reparación', 'Instalación terminada'], [$template->fresh()->name, $template->fresh()->title, $template->fresh()->required_evidence[0]['label']]);
        // Nombre ya usado por la oficina: el de serie se queda como estaba.
        $this->assertTrue(WorkOrderTemplate::where('name', 'Security · Installation')->exists());
    }

    public function test_maintenance_visits_without_an_order_are_translated(): void
    {
        $plan = MaintenancePlan::create(['installation_id' => $this->installation->id, 'name' => 'Anual', 'interval_months' => 12, 'starts_on' => today(), 'next_due_on' => today()->addMonth(), 'is_active' => true]);
        $snapshot = ['plan' => ['name' => 'Anual'], 'template' => ['name' => 'Solar · Commissioning', 'title' => 'Maintenance', 'checklist' => [], 'required_evidence' => self::EVIDENCE, 'handover_documents' => self::DOCUMENTS]];
        $cycle = fn (int $month, array $data = []) => ServiceCycleCommitment::create(['maintenance_plan_id' => $plan->id, 'maintenance_plan_version' => 1, 'period_starts_on' => today()->addMonths($month), 'period_ends_on' => today()->addMonths($month + 1)->subDay(), 'status' => 'approved', 'planned_visits' => 1, 'planned_minutes' => 60, 'capacity_snapshot' => [], 'approval_note' => 'Aprobado', 'approved_at' => now(), 'technical_snapshot' => $snapshot, ...$data]);
        $pending = $cycle(1);
        $materialized = $cycle(3, ['work_order_id' => $this->order('OT-1')->id]);
        $this->translate();
        $template = $pending->fresh()->technical_snapshot['template'];
        $this->assertSame(['Fotovoltaica · Puesta en marcha', 'Mantenimiento', 'Instalación terminada', 'Roof from the street', 'final_installation', 'Parte de trabajo firmado'], [$template['name'], $template['title'], $template['required_evidence'][0]['label'], $template['required_evidence'][1]['label'], $template['required_evidence'][0]['key'], $template['handover_documents'][0]['label']]);
        $this->assertSame($snapshot, $materialized->fresh()->technical_snapshot);
    }
}
