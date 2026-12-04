<?php

namespace Tests\Feature;

use App\Models\FiscalYear;
use App\Models\TaxReturn;
use App\Models\User;
use App\Services\Finance\FiscalTreasuryPlanning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FiscalTreasuryPlanningTest extends TestCase
{
    use RefreshDatabase;

    public function test_cash_exposure_requires_evidence_and_excludes_compensations(): void
    {
        Storage::fake('local');
        config(['filesystems.private' => 'local']);
        Storage::disk('local')->put('receipt.pdf', 'receipt');
        $this->vat(1, '100.10', 'payable', 'filed', '20.05');
        $this->vat(2, '-80.00', 'refund', 'filed', '30.00');
        $this->vat(3, '-90.00', 'compensate', 'filed', '0.00');
        $missing = $this->vat(4, '20.00', 'payable', 'filed', '0.00');
        $missing->update(['receipt_sha256' => str_repeat('a', 64)]);

        $rows = collect(app(FiscalTreasuryPlanning::class)->forYear(2026)['rows'])->keyBy('period');
        $this->assertSame('80.05', $rows['1T 2026']['outstanding']);
        $this->assertSame('payment', $rows['1T 2026']['cashKind']);
        $this->assertSame('50.00', $rows['2T 2026']['outstanding']);
        $this->assertSame('refund', $rows['2T 2026']['cashKind']);
        $this->assertNull($rows['3T 2026']['outstanding']);
        $this->assertNull($rows['4T 2026']['outstanding']);
        $this->assertSame('evidence_pending', $rows['4T 2026']['status']);
        $overpaid = TaxReturn::where('year', 2026)->where('quarter', 1)->firstOrFail();
        $overpaid->update(['paid_amount' => '100.11']);
        $this->assertNull(collect(app(FiscalTreasuryPlanning::class)->forYear(2026)['rows'])->last()['outstanding']);
        $missing->update(['status' => 'prepared']);
        $this->assertNull(collect(app(FiscalTreasuryPlanning::class)->forYear(2026)['rows'])->first()['outstanding']);
    }

    public function test_finance_exposes_only_selected_year_and_requires_finance_permission(): void
    {
        $this->travelTo(now()->setDate(2026, 9, 28));
        FiscalYear::updateOrCreate(['year' => 2026], ['starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'status' => 'open']);
        $this->vat(1, '10.00', 'payable', 'draft', '0.00');
        $this->actingAs(User::factory()->create())->get('/finance?area=forecasts')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('fiscalPlanning.scope', 2026)->has('fiscalPlanning.rows', 1)
            ->where('fiscalPlanning.rows.0.outstanding', null));
        $this->actingAs(User::factory()->create(['role' => 'technician']))->get('/finance?area=forecasts')->assertForbidden();
    }

    private function vat(int $quarter, string $result, string $option, string $status, string $paid): TaxReturn
    {
        return TaxReturn::create(['tax_type' => 'vat', 'year' => 2026, 'quarter' => $quarter,
            'period_from' => '2026-01-01', 'period_to' => '2026-03-31', 'status' => $status,
            'output_vat' => '0.00', 'input_vat' => '0.00', 'result' => $result,
            'result_option' => $option, 'paid_amount' => $paid, 'snapshot' => [], 'prepared_at' => now(),
            'filed_on' => '2026-04-01', 'filing_reference' => 'ref', 'receipt_path' => 'receipt.pdf',
            'receipt_sha256' => hash('sha256', 'receipt')]);
    }
}
