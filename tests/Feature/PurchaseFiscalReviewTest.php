<?php

namespace Tests\Feature;

use App\Models\AccountingPeriod;
use App\Models\AuditLog;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Models\PurchaseDocument;
use App\Models\Supplier;
use App\Models\TaxReturn;
use App\Models\User;
use App\Services\Tax\PurchaseFiscalReview;
use App\Services\Tax\VatReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PurchaseFiscalReviewTest extends TestCase
{
    use RefreshDatabase;

    private function invoice(): PurchaseDocument
    {
        $supplier = Supplier::create(['legal_name' => 'Supplier SA', 'tax_id' => 'A12345678', 'country' => 'ES']);
        $invoice = PurchaseDocument::create(['type' => 'supplier_invoice', 'supplier_id' => $supplier->id,
            'number' => 'PI-FISCAL', 'supplier_number' => 'S-123', 'status' => 'registered', 'issue_date' => '2026-09-01',
            'locked_at' => now(), 'subtotal' => '3.46', 'tax_amount' => '0.34', 'amount' => '3.80', 'shipping_cost' => 0]);
        $invoice->lines()->create(['position' => 1, 'description' => 'Custom service', 'quantity' => 1,
            'unit_price' => '3.46', 'tax_percent' => 10, 'subtotal' => '3.46', 'tax_amount' => '0.34', 'total' => '3.80']);
        FiscalYear::updateOrCreate(['year' => 2026], ['starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'status' => 'open']);
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        return $invoice->fresh();
    }

    private function data(PurchaseDocument $invoice, array $overrides = []): array
    {
        return ['revision' => app(PurchaseFiscalReview::class)->revision($invoice->fresh()),
            'operation_class' => 'domestic_current', 'reason' => 'Invoice checked', 'source_reference' => 'Invoice S-123 original',
            'confirmed' => true, 'registered_on' => '2026-09-01', 'deduction_year' => 2026, 'deduction_quarter' => 3, ...$overrides];
    }

    private function save(PurchaseDocument $invoice, array $data): TestResponse
    {
        return $this->post(route('tax.purchases.classification.update', $invoice), $data);
    }

    public function test_2026_first_quarter_purchase_is_classified_without_posting(): void
    {
        $invoice = $this->invoice();
        $invoice->update(['issue_date' => '2026-02-01']);
        $data = $this->data($invoice, ['registered_on' => '2026-02-01', 'deduction_year' => 2026, 'deduction_quarter' => 1]);
        $this->save($invoice, $data)->assertSessionHasNoErrors();
        $this->get('/tax/models/303?year=2026&quarter=1')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('preview.deductions.0.vat', 0.34)->where('preview.ready', false));
        $this->assertSame(0, TaxReturn::count());
        $this->assertSame(0, JournalEntry::count());
        $invoice->lines()->first()->update(['description' => 'Revised evidence']);
        $this->get('/tax/models/303?year=2026&quarter=1')->assertInertia(fn (Assert $page) => $page
            ->where('preview.deductions.0.vat', null)->has('preview.pendingReceived', 1));
    }

    public function test_2027_first_quarter_review_and_period_guards(): void
    {
        $this->travelTo(now()->setDate(2027, 3, 15));
        $invoice = $this->invoice();
        $invoice->update(['issue_date' => '2027-01-15']);
        FiscalYear::updateOrCreate(['year' => 2027], ['starts_on' => '2027-01-01', 'ends_on' => '2027-12-31', 'status' => 'open']);
        $data = $this->data($invoice, ['registered_on' => '2027-01-15', 'deduction_year' => 2027, 'deduction_quarter' => 1]);
        $this->save($invoice, $data)->assertSessionHasNoErrors();
        $this->assertTrue(app(PurchaseFiscalReview::class)->isCurrent($invoice->fresh()));
        $this->get('/tax/models/303?year=2027&quarter=1')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('preview.supported', false)->where('preview.ready', false)->has('preview.pendingReceived', 1)
            ->where('preview.deductions.0.vat', null)->where('reconciliation.rows.1.candidate_vat', null));
        $this->assertSame(0, TaxReturn::count());
        $this->assertSame(0, JournalEntry::count());
        $this->save($invoice, $this->data($invoice, ['registered_on' => '2027-01-15', 'deduction_year' => 2028, 'deduction_quarter' => 1]))->assertSessionHasErrors('operation_class');
        AccountingPeriod::updateOrCreate(['year' => 2027, 'month' => 2], ['fiscal_year_id' => FiscalYear::where('year', 2027)->firstOrFail()->id, 'status' => 'closed']);
        $this->save($invoice, $this->data($invoice, ['registered_on' => '2027-01-15', 'deduction_year' => 2027, 'deduction_quarter' => 2]))->assertSessionHasErrors('operation_class');
        $this->assertSame(1, $invoice->fresh()->fiscalClassification->deduction_quarter);
        $invoice->lines()->first()->update(['description' => 'Changed']);
        $this->assertFalse(app(PurchaseFiscalReview::class)->isCurrent($invoice->fresh()));
        $this->save($invoice, $data)->assertSessionHasErrors('operation_class');
        $this->actingAs(User::factory()->create(['role' => 'technician']))->post(route('tax.purchases.classification.update', $invoice), $data)->assertForbidden();
    }

    public function test_audited_review_preserves_invoice_and_projects_documentary_cents(): void
    {
        $invoice = $this->invoice();
        $before = $invoice->getAttributes();
        $lines = $invoice->lines()->get()->toArray();
        $this->get(route('tax.purchases.classification.show', $invoice))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('tax/purchase-classification')->where('current', false));
        $this->save($invoice, $this->data($invoice))->assertRedirect()->assertSessionHasNoErrors();
        $review = $invoice->fresh()->fiscalClassification;
        $this->assertSame(auth()->id(), $review->reviewed_by);
        $this->assertSame('Invoice S-123 original', $review->source_reference);
        $this->assertTrue($review->evidence_snapshot['confirmation']['eur_general_regime_full_deduction']);
        $this->assertSame(1, AuditLog::where('event', 'purchase_fiscal_classified')->count());
        $this->assertSame($before, $invoice->fresh()->getAttributes());
        $this->assertSame($lines, $invoice->lines()->get()->toArray());
        $this->get('/tax/models/303?year=2026&quarter=3')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('preview.deductions.0.base', 3.46)->where('preview.deductions.0.vat', 0.34)
            ->has('preview.deductions.0.documents', 1)->has('preview.pendingReceived', 0)->where('preview.ready', false));
        $this->assertSame(0, JournalEntry::count());
        $this->assertSame(0, TaxReturn::count());
    }

    public function test_stale_forms_and_changed_evidence_are_rejected(): void
    {
        $invoice = $this->invoice();
        $stale = $this->data($invoice);
        $this->save($invoice, $stale)->assertSessionHasNoErrors();
        $this->save($invoice, $stale)->assertSessionHasErrors('operation_class');
        $next = $this->data($invoice);
        $invoice->lines()->first()->update(['description' => 'Changed fiscal line']);
        $this->assertFalse(app(PurchaseFiscalReview::class)->isCurrent($invoice->fresh()));
        $this->save($invoice, $next)->assertSessionHasErrors('operation_class');
    }

    public function test_payments_and_stock_updates_preserve_review_but_withdrawal_retains_history(): void
    {
        $invoice = $this->invoice();
        $this->save($invoice, $this->data($invoice))->assertSessionHasNoErrors();
        $invoice->update(['paid_amount' => '3.80', 'status' => 'paid']);
        $invoice->lines()->first()->update(['received_quantity' => 1]);
        $this->assertTrue(app(PurchaseFiscalReview::class)->isCurrent($invoice->fresh()));
        $this->save($invoice, $this->data($invoice, ['operation_class' => 'pending', 'confirmed' => false]))->assertSessionHasNoErrors();
        $this->assertFalse(app(PurchaseFiscalReview::class)->isCurrent($invoice->fresh()));
        $this->assertSame(2, AuditLog::where('event', 'purchase_fiscal_classified')->count());
    }

    public function test_requires_confirmation_reference_and_exact_supported_breakdown(): void
    {
        $invoice = $this->invoice();
        $this->save($invoice, $this->data($invoice, ['confirmed' => false]))->assertSessionHasErrors('operation_class');
        $this->save($invoice, $this->data($invoice, ['source_reference' => '']))->assertSessionHasErrors('source_reference');
        $invoice->update(['shipping_cost' => 1]);
        $this->save($invoice, $this->data($invoice))->assertSessionHasErrors('operation_class');
        $invoice->update(['shipping_cost' => 0, 'tax_amount' => '0.35']);
        $this->save($invoice, $this->data($invoice))->assertSessionHasErrors('operation_class');
        $this->assertNull($invoice->fresh()->fiscalClassification);
    }

    public function test_closed_year_month_and_prepared_return_block_changes(): void
    {
        $invoice = $this->invoice();
        FiscalYear::where('year', 2026)->update(['status' => 'closed']);
        $this->save($invoice, $this->data($invoice))->assertSessionHasErrors('operation_class');
        FiscalYear::where('year', 2026)->update(['status' => 'open']);
        AccountingPeriod::updateOrCreate(['year' => 2026, 'month' => 9], ['fiscal_year_id' => FiscalYear::where('year', 2026)->firstOrFail()->id, 'status' => 'closed']);
        $this->save($invoice, $this->data($invoice))->assertSessionHasErrors('accounting_period');
        AccountingPeriod::where(['year' => 2026, 'month' => 9])->update(['status' => 'open']);
        TaxReturn::create(['tax_type' => 'vat', 'year' => 2026, 'quarter' => 3,
            'period_from' => '2026-07-01', 'period_to' => '2026-09-30', 'status' => 'prepared',
            'result' => 0, 'output_vat' => 0, 'input_vat' => 0, 'snapshot' => [], 'prepared_at' => now()]);
        $this->save($invoice, $this->data($invoice))->assertSessionHasErrors('operation_class');
    }

    public function test_non_administrators_cannot_review_and_investment_has_separate_boxes(): void
    {
        $invoice = $this->invoice();
        $this->save($invoice, $this->data($invoice, ['operation_class' => 'domestic_investment']))->assertSessionHasNoErrors();
        $this->get('/tax/models/303?year=2026&quarter=3')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('preview.deductions.0.vat', null)->where('preview.deductions.1.vat', 0.34));
        $this->actingAs(User::factory()->create(['role' => 'sales']));
        $this->get(route('tax.purchases.classification.show', $invoice))->assertForbidden();
        $this->save($invoice, $this->data($invoice))->assertForbidden();
    }

    public function test_later_deduction_appears_once_in_selected_period_without_moving_accounting_books(): void
    {
        $invoice = $this->invoice();
        $invoice->update(['issue_date' => '2026-06-30']);
        $this->save($invoice, $this->data($invoice, ['registered_on' => '2026-07-01']))->assertSessionHasNoErrors();
        $this->get('/tax/models/303?year=2026&quarter=2')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('preview.deductions.0.vat', null)->has('preview.deferredReceived', 1)->has('preview.pendingReceived', 0)
            ->where('preview.deferredReceived.0.deduction_quarter', 3));
        $this->get('/tax/models/303?year=2026&quarter=3')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('preview.deductions.0.base', 3.46)->where('preview.deductions.0.vat', 0.34)
            ->has('preview.deductions.0.documents', 1)->where('preview.deductions.0.documents.0.date', '2026-06-30')
            ->where('preview.deductions.0.documents.0.registered_on', '2026-07-01'));
        $this->assertCount(0, app(VatReport::class)->make(2026, 3)['received']);
        $this->assertCount(1, app(VatReport::class)->make(2026, 2)['received']);
        $this->assertSame('2026-06-30', $invoice->fresh()->issue_date->toDateString());
    }

    public function test_registration_chronology_and_unsupported_periods_are_rejected(): void
    {
        $invoice = $this->invoice();
        foreach ([['registered_on' => '2026-08-31'], ['deduction_quarter' => 2], ['deduction_year' => 2027],
            ['registered_on' => null], ['registered_on' => now()->addDay()->toDateString()]] as $invalid) {
            $this->save($invoice, $this->data($invoice, $invalid))->assertSessionHasErrors('operation_class');
        }
        $this->assertNull($invoice->fresh()->fiscalClassification);
    }

    public function test_previous_deduction_period_remains_protected_when_reassigning_or_withdrawing(): void
    {
        $invoice = $this->invoice();
        $invoice->update(['issue_date' => '2026-06-30']);
        $this->save($invoice, $this->data($invoice, ['registered_on' => '2026-07-01']))->assertSessionHasNoErrors();
        TaxReturn::create(['tax_type' => 'vat', 'year' => 2026, 'quarter' => 3, 'period_from' => '2026-07-01', 'period_to' => '2026-09-30',
            'status' => 'prepared', 'result' => 0, 'output_vat' => 0, 'input_vat' => 0, 'snapshot' => [], 'prepared_at' => now()]);
        $this->save($invoice, $this->data($invoice, ['registered_on' => '2026-07-01', 'deduction_quarter' => 4]))->assertSessionHasErrors('operation_class');
        $this->save($invoice, $this->data($invoice, ['operation_class' => 'pending']))->assertSessionHasErrors('operation_class');
        $this->assertSame(3, $invoice->fresh()->fiscalClassification->deduction_quarter);
        $this->get(route('tax.purchases.classification.show', $invoice))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('canReview', false));
    }

    public function test_legacy_review_without_explicit_registration_requires_a_new_confirmation(): void
    {
        $invoice = $this->invoice();
        $this->save($invoice, $this->data($invoice))->assertSessionHasNoErrors();
        $invoice->fresh()->fiscalClassification->update(['registered_on' => null, 'deduction_year' => null, 'deduction_quarter' => null]);
        $this->assertFalse(app(PurchaseFiscalReview::class)->isCurrent($invoice->fresh()));
        $this->get('/tax/models/303?year=2026&quarter=3')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('preview.deductions.0.vat', null)->has('preview.pendingReceived', 1));
    }

    public function test_changed_deferred_invoice_remains_visible_as_pending_in_the_assigned_period(): void
    {
        $invoice = $this->invoice();
        $invoice->update(['issue_date' => '2026-06-30']);
        $this->save($invoice, $this->data($invoice, ['registered_on' => '2026-07-01']))->assertSessionHasNoErrors();
        $invoice->lines()->first()->update(['description' => 'Changed invoice evidence']);
        $this->get('/tax/models/303?year=2026&quarter=3')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('preview.deductions.0.vat', null)->has('preview.pendingReceived', 1)
            ->where('preview.pendingReceived.0.source_id', $invoice->id)->where('preview.pendingReceived.0.deductible_vat', null));
    }

    public function test_december_invoice_received_in_january_is_deducted_in_the_next_open_fiscal_year(): void
    {
        $this->travelTo(now()->setDate(2027, 1, 20));
        $invoice = $this->invoice();
        $invoice->update(['issue_date' => '2026-12-28']);
        $crossYear = ['registered_on' => '2027-01-10', 'deduction_year' => 2027, 'deduction_quarter' => 1];
        // The 2027 fiscal year does not exist yet: the deduction period cannot be assigned.
        $this->save($invoice, $this->data($invoice, $crossYear))->assertSessionHasErrors('operation_class');
        $this->assertNull($invoice->fresh()->fiscalClassification);
        $next = FiscalYear::create(['year' => 2027, 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31', 'status' => 'open']);
        // A period earlier than the registration is still rejected across years.
        $this->save($invoice, $this->data($invoice, [...$crossYear, 'deduction_year' => 2026, 'deduction_quarter' => 4]))->assertSessionHasErrors('operation_class');
        $this->save($invoice, $this->data($invoice, $crossYear))->assertSessionHasNoErrors();
        $review = $invoice->fresh()->fiscalClassification;
        $this->assertSame([2027, 1, '2027-01-10'], [$review->deduction_year, $review->deduction_quarter, $review->registered_on->toDateString()]);
        $this->assertTrue(app(PurchaseFiscalReview::class)->isCurrent($invoice->fresh()));
        $this->assertSame('2026-12-28', $invoice->fresh()->issue_date->toDateString());
        $this->get('/tax/models/303?year=2026&quarter=4')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('preview.deductions.0.vat', null)->has('preview.deferredReceived', 1)
            ->where('preview.deferredReceived.0.deduction_year', 2027)->where('preview.deferredReceived.0.deduction_quarter', 1));
        $this->get('/tax/models/303?year=2027&quarter=1')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('preview.supported', false)->where('preview.ready', false)->has('preview.pendingReceived', 1)
            ->where('preview.deductions.0.vat', null));
        $this->assertSame(0, TaxReturn::count());
        $this->assertSame(0, JournalEntry::count());
        // Closing the target year protects the assignment and the withdrawal.
        $next->update(['status' => 'closed']);
        $this->save($invoice, $this->data($invoice, [...$crossYear, 'deduction_quarter' => 2]))->assertSessionHasErrors('operation_class');
        $this->save($invoice, $this->data($invoice, ['operation_class' => 'pending']))->assertSessionHasErrors('operation_class');
        $this->assertSame(1, $invoice->fresh()->fiscalClassification->deduction_quarter);
        $this->get(route('tax.purchases.classification.show', $invoice))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('canReview', false));
        $this->assertSame(1, AuditLog::where('event', 'purchase_fiscal_classified')->count());
    }
}
