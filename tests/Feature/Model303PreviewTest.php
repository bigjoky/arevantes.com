<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\JournalEntry;
use App\Models\PurchaseDocument;
use App\Models\SalesDocument;
use App\Models\Supplier;
use App\Models\TaxReturn;
use App\Models\User;
use App\Services\Tax\VatReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery\MockInterface;
use Tests\TestCase;

class Model303PreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_read_only_model_without_creating_returns_or_entries(): void
    {
        $this->books()->shouldReceive('make')->once()->with(2026, 3)->andReturn([
            'period' => ['year' => 2026, 'quarter' => 3], 'issued' => [], 'received' => [],
        ]);
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get('/tax/models/303?year=2026&quarter=3')
            ->assertOk()->assertInertia(fn (Assert $page) => $page->component('tax/model303')
            ->where('preview.ready', false)->where('preview.supported', true)
            ->has('preview.groups', 4)->where('preview.groups.0.base', null)
            ->where('reconciliation.ready', false)->where('reconciliation.matches', false));
        $this->assertSame(0, TaxReturn::count());
        $this->assertSame(0, JournalEntry::count());
    }

    public function test_2027_shows_published_law_context_but_keeps_return_design_unavailable(): void
    {
        $this->books()->shouldReceive('make')->once()->with(2027, 1)->andReturn([
            'period' => ['year' => 2027, 'quarter' => 1], 'issued' => [], 'received' => [],
        ]);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get('/tax/models/303?year=2027&quarter=1')
            ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('preview.supported', false)->where('preview.ready', false)
            ->where('preview.version', null)->where('preview.source', null)
            ->where('preview.regulatory_context.changes.0.id', 'rdl-43-2026-annual-small-business-regime')
            ->where('preview.regulatory_context.casillas', 'unavailable')
            ->where('preview.special_payment_deduction', null));
        $this->assertSame(0, TaxReturn::count());
        $this->assertSame(0, JournalEntry::count());
    }

    public function test_issued_diagnostic_uses_stored_advance_indicator_without_changing_financial_records(): void
    {
        $document = SalesDocument::create(['type' => 'invoice', 'number' => 'DIAG-ISSUED', 'status' => 'issued', 'issue_date' => '2026-08-01', 'locked_at' => now(),
            'collect_before_invoice' => true, 'subtotal' => 100, 'tax_amount' => 21, 'amount' => 121, 'customer_snapshot' => ['country' => 'ES']]);
        $document->lines()->create(['position' => 1, 'description' => 'Service', 'quantity' => 1, 'unit_price' => 100, 'subtotal' => 100, 'discount_amount' => 0, 'tax_percent' => 21, 'tax_amount' => 21, 'total' => 121]);
        $before = $document->fresh()->getAttributes();
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get('/tax/models/303?year=2026&quarter=3')
            ->assertOk()->assertInertia(fn (Assert $page) => $page->where('preview.issuedDiagnostics.0.source_id', $document->id)
            ->where('preview.issuedDiagnostics.0.candidate', true)->where('preview.issuedDiagnostics.0.fiscal_issues', ['classification_unverified', 'accrual_unverified', 'advance_indicator'])
            ->where('preview.ready', false));
        $this->assertSame($before, $document->fresh()->getAttributes());
        $this->assertSame(0, TaxReturn::count());
        $this->assertSame(0, JournalEntry::count());
    }

    public function test_2026_period_versions_expose_box_112_as_unavailable_without_changing_returns_or_snapshots(): void
    {
        foreach ([1, 2, 3, 4] as $quarter) {
            $this->books()->shouldReceive('make')->once()->with(2026, $quarter)->andReturn([
                'period' => ['year' => 2026, 'quarter' => $quarter], 'issued' => [], 'received' => [],
            ]);

            $response = $this->actingAs(User::factory()->create(['role' => 'admin']))
                ->get('/tax/models/303?year=2026&quarter='.$quarter)->assertOk();

            if ($quarter === 1) {
                $response->assertInertia(fn (Assert $page) => $page
                    ->where('preview.version', '303-2026-1T-v2')->where('preview.special_payment_deduction', null));
            } else {
                $response->assertInertia(fn (Assert $page) => $page
                    ->where('preview.version', '303-2026-2T-4T-v6')
                    ->where('preview.special_payment_deduction.box', '112')
                    ->where('preview.special_payment_deduction.status', 'unavailable')
                    ->where('preview.special_payment_deduction.amount', null));
            }
        }

        $this->assertSame(0, TaxReturn::count());
        $this->assertSame(0, JournalEntry::count());
    }

    public function test_2024_and_2025_periods_use_their_own_official_versions_without_changing_returns(): void
    {
        foreach ([[2024, 1, '303-2024-1T-2T-v1'], [2024, 3, '303-2024-3T-v1'], [2024, 4, '303-2024-4T-v1'], [2025, 2, '303-2025-v1']] as [$year, $quarter, $version]) {
            $this->books()->shouldReceive('make')->once()->with($year, $quarter)->andReturn([
                'period' => ['year' => $year, 'quarter' => $quarter], 'issued' => [], 'received' => [],
            ]);
            $this->actingAs(User::factory()->create(['role' => 'admin']))->get("/tax/models/303?year={$year}&quarter={$quarter}")
                ->assertOk()->assertInertia(fn (Assert $page) => $page->where('preview.supported', true)
                ->where('preview.version', $version)->where('preview.ready', false)
                ->where('preview.zero_rate.status', 'unavailable')->where('preview.special_payment_deduction', null));
        }
        $this->assertSame(0, TaxReturn::count());
        $this->assertSame(0, JournalEntry::count());
    }

    public function test_rejects_invalid_periods_and_unauthorised_users(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get('/tax/models/303?quarter=5')->assertSessionHasErrors('quarter');
        $this->actingAs(User::factory()->create(['role' => 'client']))
            ->get('/tax/models/303')->assertForbidden();
    }

    public function test_saved_settlement_is_compared_only_in_its_period_without_mutation(): void
    {
        $saved = TaxReturn::create(['tax_type' => 'vat', 'year' => 2026, 'quarter' => 3,
            'period_from' => '2026-07-01', 'period_to' => '2026-09-30', 'status' => 'filed',
            'output_vat' => 0, 'input_vat' => 0.34, 'result' => -0.34,
            'snapshot' => ['version' => 'vat-settlement-v1', 'sources' => ['historical_fixture' => 'preserve']], 'prepared_at' => now()]);
        $before = $saved->fresh()->getAttributes();
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get('/tax/models/303?year=2026&quarter=3')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('savedComparison.id', $saved->id)->where('savedComparison.protected', true)
            ->where('preview.version', '303-2026-2T-4T-v6')
            ->where('savedComparison.evidence_available', false)->where('savedComparison.ready', false)
            ->where('savedComparison.totals.1.difference', -0.34));
        $this->get('/tax/models/303?year=2026&quarter=2')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('savedComparison', null));
        $this->assertSame($before, $saved->fresh()->getAttributes());
        $this->assertSame(0, JournalEntry::count());
    }

    public function test_purchase_evidence_is_loaded_and_explained_without_changing_document(): void
    {
        $supplier = Supplier::create(['legal_name' => 'Supplier SA', 'tax_id' => 'A12345678', 'country' => 'ES']);
        $purchase = PurchaseDocument::create([
            'type' => 'supplier_invoice', 'supplier_id' => $supplier->id, 'number' => 'PI-TEST',
            'supplier_number' => 'S-123', 'status' => 'registered', 'issue_date' => '2026-09-01',
            'locked_at' => now(), 'subtotal' => '3.46', 'tax_amount' => '0.34', 'amount' => '3.80', 'shipping_cost' => 0,
        ]);
        $purchase->lines()->create(['position' => 1, 'description' => 'Custom service', 'quantity' => 1,
            'unit_price' => '3.46', 'tax_percent' => 10, 'subtotal' => '3.46', 'tax_amount' => '0.34', 'total' => '3.80']);
        $before = $purchase->fresh()->getAttributes();
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get('/tax/models/303?year=2026&quarter=3')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('preview.pendingReceived.0.source_id', $purchase->id)
                ->where('preview.pendingReceived.0.fiscal_issues', ['purchase_review_pending'])
                ->where('preview.pendingReceived.0.vat', 0.34)
                ->where('preview.deductions.0.vat', null));
        $this->assertSame($before, $purchase->fresh()->getAttributes());
        $this->assertSame(0, TaxReturn::count());
        $this->assertSame(0, JournalEntry::count());
    }

    /** Books without expenses waiting for their exchange rate. */
    private function books(): MockInterface
    {
        $report = $this->mock(VatReport::class);
        $report->shouldReceive('foreignExpenses')->andReturnUsing(fn () => Expense::whereRaw('1 = 0'));

        return $report;
    }
}
