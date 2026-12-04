<?php

namespace Tests\Feature;

use App\Models\Installation;
use App\Models\Person;
use App\Models\SalesDocument;
use App\Models\User;
use App\Services\Accounting\AccountingSynchronizer;
use App\Services\Commercial\AgreementWorkflow;
use App\Services\Commercial\AssignmentWorkflow;
use App\Services\Commercial\ExceptionWorkflow;
use App\Services\Commercial\SavedAgreementSimulation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class SavedAgreementSimulationTest extends TestCase
{
    use RefreshDatabase;

    public function test_issued_invoice_and_confirmed_allocation_produce_a_read_only_decimal_preview(): void
    {
        $this->travelTo('2026-11-11');
        $admin = User::factory()->create(['role' => 'admin']);
        $commercial = User::factory()->create(['role' => 'commercial']);
        $other = User::factory()->create(['role' => 'commercial']);
        $person = Person::create(['category' => 'customer', 'first_name' => 'Synthetic']);
        $installation = Installation::create(['person_id' => $person->id, 'service_type' => 'solar', 'status' => 'completed', 'project_reference' => 'SYN-COM-SIM', 'site_address_line_1' => 'Synthetic']);
        $invoice = SalesDocument::create(['person_id' => $person->id, 'installation_id' => $installation->id, 'number' => 'SYN-COM-INV', 'type' => 'invoice', 'status' => 'issued', 'issue_date' => '2026-11-11', 'issued_at' => now(), 'locked_at' => now(), 'subtotal' => '1500.00', 'discount_amount' => '0.00', 'tax_amount' => '315.00', 'amount' => '1815.00', 'customer_snapshot' => []]);
        $agreements = app(AgreementWorkflow::class);
        $version = $agreements->draft($admin, $commercial, 'all', ['type' => 'percentage', 'base' => 'issued_invoice_net', 'rate' => '2.5'], '2026-11-11', null, 'Acuerdo de simulación');
        $agreements->submit($admin, $version, 'Enviado para revisión');
        $agreements->approve($admin, $version, 'Aprobación de prueba');
        $assignments = app(AssignmentWorkflow::class);
        $allocation = $assignments->draft($admin, 'installation', $installation->id, '2026-11-11', 'Reparto de prueba', [['commercial_user_id' => $commercial->id, 'share' => '60'], ['commercial_user_id' => $other->id, 'share' => '40']], 'pool', $commercial->id);
        $assignments->confirm($admin, $allocation);
        $unposted = app(SavedAgreementSimulation::class)->calculate($admin, $commercial, $allocation, $invoice->id, '2026-11-11');
        $this->assertNull($unposted['amount']);
        $this->assertNotEmpty($unposted['missing']);
        app(AccountingSynchronizer::class)->syncSalesDocument($invoice, $admin->id);
        $before = DB::table('journal_entries')->count();
        $result = app(SavedAgreementSimulation::class)->calculate($admin, $commercial, $allocation, $invoice->id, '2026-11-11');
        $this->assertSame('22.50', $result['amount']);
        $this->assertSame('37.50', $result['total']);
        $this->assertSame('15.00', $result['participants'][1]['amount']);
        $this->assertSame([], $result['missing']);
        $this->assertSame('SYN-COM-INV', $result['invoice']);
        $exceptions = app(ExceptionWorkflow::class);
        $special = $exceptions->draft($admin, $version, 'installation', $installation->id, 10, '2026-11-11', null, ['type' => 'percentage', 'base' => 'issued_invoice_net', 'rate' => '3'], 'Excepción sintética de prueba');
        $exceptions->approve($admin, $special, 'Aprobación sintética de excepción', 0);
        $exceptionResult = app(SavedAgreementSimulation::class)->calculate($admin, $commercial, $allocation, $invoice->id, '2026-11-11');
        $this->assertSame('27.00', $exceptionResult['amount']);
        $this->assertSame($special->id, $exceptionResult['exception']['id']);
        $this->travelTo('2026-11-12');
        $secondVersion = $agreements->draft($admin, $other, 'all', ['type' => 'percentage', 'base' => 'issued_invoice_net', 'rate' => '5'], '2026-11-12', null, 'Segundo acuerdo sintético');
        $agreements->submit($admin, $secondVersion, 'Envío para revisión sintética');
        $agreements->approve($admin, $secondVersion, 'Aprobación de segundo acuerdo');
        $individual = $assignments->draft($admin, 'installation', $installation->id, '2026-11-12', 'Derechos individuales de prueba', [['commercial_user_id' => $commercial->id, 'share' => '60'], ['commercial_user_id' => $other->id, 'share' => '40']], 'individual');
        $assignments->confirm($admin, $individual);
        $individualResult = app(SavedAgreementSimulation::class)->calculate($admin, $commercial, $individual, $invoice->id, '2026-11-12');
        $this->assertSame('45.00', $individualResult['amount']);
        $this->assertSame('120.00', $individualResult['total']);
        $this->assertSame('75.00', $individualResult['participants'][1]['amount']);
        $this->assertSame('individual', $individualResult['commission_mode']);
        $this->travelTo('2026-11-11');
        $draftInvoice = SalesDocument::create(['person_id' => $person->id, 'installation_id' => $installation->id, 'number' => 'SYN-COM-DRAFT', 'type' => 'invoice', 'status' => 'draft', 'issue_date' => '2026-11-11', 'subtotal' => '1500.00', 'discount_amount' => '0.00', 'tax_amount' => '315.00', 'amount' => '1815.00', 'customer_snapshot' => []]);
        $blocked = app(SavedAgreementSimulation::class)->calculate($admin, $commercial, $allocation, $draftInvoice->id, '2026-11-11');
        $this->assertNull($blocked['amount']);
        $this->assertNotEmpty($blocked['missing']);
        $this->assertSame($before, DB::table('journal_entries')->count());
        $this->actingAs($admin)->get('/commercial/people/'.$commercial->id.'/agreements?'.http_build_query(['simulation_assignment' => $allocation, 'simulation_invoice' => $invoice->id, 'simulation_date' => '2026-11-11']))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('simulation.amount', '27.00')->where('simulation.exception.id', $special->id));
        $this->actingAs($other)->get('/commercial/people/'.$commercial->id.'/agreements?'.http_build_query(['simulation_assignment' => $allocation, 'simulation_invoice' => $invoice->id, 'simulation_date' => '2026-11-11']))->assertForbidden();
    }
}
