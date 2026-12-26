<?php

namespace Tests\Feature;

use App\Models\AccountingPeriod;
use App\Models\FiscalYear;
use App\Models\IssuedFiscalReview;
use App\Models\JournalEntry;
use App\Models\SalesDocument;
use App\Models\TaxReturn;
use App\Models\User;
use App\Services\Tax\IssuedFiscalReviewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class IssuedFiscalReviewTest extends TestCase
{
    use RefreshDatabase;

    private function document(array $attributes = []): SalesDocument
    {
        FiscalYear::updateOrCreate(['year' => 2026], ['starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'status' => 'open']);
        $document = SalesDocument::create([...['type' => 'invoice', 'number' => 'REVIEW-1', 'status' => 'issued', 'issue_date' => '2026-08-01', 'locked_at' => now(), 'subtotal' => 100, 'tax_amount' => 21, 'amount' => 121, 'customer_snapshot' => ['country' => 'ES', 'tax_id' => 'B12345678']], ...$attributes]);
        $document->lines()->create(['position' => 1, 'description' => 'Service', 'quantity' => 1, 'unit_price' => 100, 'subtotal' => 100, 'discount_amount' => 0, 'tax_percent' => 21, 'tax_amount' => 21, 'total' => 121]);

        return $document->fresh();
    }

    private function data(SalesDocument $document): array
    {
        return ['revision' => app(IssuedFiscalReviewService::class)->fingerprint($document->fresh()), 'accrued_on' => '2026-08-01', 'source_reference' => 'Contrato y entrega', 'reason' => 'Operación y devengo comprobados', 'confirmed' => true];
    }

    public function test_review_is_audited_without_changing_source_and_becomes_stale(): void
    {
        $document = $this->document();
        $before = $document->getAttributes();
        $this->actingAs(User::factory()->create(['role' => 'admin']))->post(route('tax.issued.classification.store', $document), $this->data($document))->assertSessionHasNoErrors();
        $this->assertSame($before, $document->fresh()->getAttributes());
        $review = IssuedFiscalReview::sole();
        $this->assertSame('issued-fiscal-review-v2', $review->evidence_snapshot['version']);
        $this->get('/tax/models/303?year=2026&quarter=3')->assertInertia(fn (Assert $page) => $page->where('preview.issuedDiagnostics.0.review_current', true)->where('preview.ready', false));
        $document->lines()->first()->update(['description' => 'Changed']);
        $this->get('/tax/models/303?year=2026&quarter=3')->assertInertia(fn (Assert $page) => $page->where('preview.issuedDiagnostics.0.review_current', false)->where('preview.issuedDiagnostics.0.fiscal_issues.2', 'review_stale'));
        $this->assertSame(0, TaxReturn::count());
        $this->assertSame(0, JournalEntry::count());
    }

    public function test_the_screen_receives_the_invoice_day_without_time_zone_shift(): void
    {
        $document = $this->document(['issue_date' => '2026-10-01']);
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('tax.issued.classification.show', $document))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('document.issue_date', '2026-10-01'));
    }

    public function test_payment_before_accrual_and_stale_form_are_rejected(): void
    {
        $document = $this->document();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $data = $this->data($document);
        $document->payments()->create(['paid_at' => '2026-07-01', 'amount' => 10, 'method' => 'cash']);
        $this->post(route('tax.issued.classification.store', $document), $data)->assertSessionHasErrors('review');
        $this->post(route('tax.issued.classification.store', $document), $this->data($document))->assertSessionHasErrors('review');
        $this->assertSame(0, IssuedFiscalReview::count());
        $this->assertSame(1, $document->payments()->count());
    }

    public function test_authorized_history_exposes_each_immutable_version_and_confirmation(): void
    {
        $document = $this->document();
        $reviewer = User::factory()->create(['role' => 'admin', 'name' => 'Fiscal Reviewer']);
        $this->actingAs($reviewer);
        $this->post(route('tax.issued.classification.store', $document), $this->data($document))->assertSessionHasNoErrors();
        $document->lines()->firstOrFail()->update(['description' => 'Changed after the first confirmation']);
        $this->post(route('tax.issued.classification.store', $document), $this->data($document))->assertSessionHasNoErrors();

        $this->get(route('tax.issued.classification.show', $document))->assertInertia(fn (Assert $page) => $page
            ->has('history', 2)
            ->where('review.reviewed_by', 'Fiscal Reviewer')
            ->where('review.operation_class', 'domestic_standard')
            ->where('history.0.reviewed_by', 'Fiscal Reviewer')
            ->where('history.0.reviewed_by_id', $reviewer->id)
            ->where('history.0.operation_class', 'domestic_standard')
            ->where('history.0.confirmation.domestic_standard', true)
            ->where('history.0.current', true)
            ->where('history.1.current', false)
            ->where('history.0.evidence_snapshot.version', 'issued-fiscal-review-v2')
            ->where('history.1.fingerprint', IssuedFiscalReview::orderBy('id')->firstOrFail()->evidence_fingerprint));

        $this->actingAs(User::factory()->create(['role' => 'technician']))
            ->get(route('tax.issued.classification.show', $document))->assertForbidden();
        $this->assertSame(2, IssuedFiscalReview::count());
    }

    public function test_prepared_return_and_other_exercise_are_protected(): void
    {
        $this->travelTo(now()->setDate(2027, 3, 1));
        $document = $this->document(['issue_date' => '2027-01-10']);
        FiscalYear::updateOrCreate(['year' => 2027], ['starts_on' => '2027-01-01', 'ends_on' => '2027-12-31', 'status' => 'open']);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $data = [...$this->data($document), 'accrued_on' => '2027-01-10'];
        $this->post(route('tax.issued.classification.store', $document), $data)->assertSessionHasNoErrors();
        $this->get('/tax/models/303?year=2027&quarter=1')->assertInertia(fn (Assert $page) => $page
            ->where('preview.supported', false)->where('preview.ready', false)->where('preview.groups.2.vat', null));
        TaxReturn::create(['tax_type' => 'vat', 'year' => 2027, 'quarter' => 1, 'period_from' => '2027-01-01', 'period_to' => '2027-03-31', 'status' => 'filed', 'result' => 0, 'output_vat' => 0, 'input_vat' => 0, 'snapshot' => ['marker' => 'unchanged'], 'prepared_at' => now()]);
        $this->post(route('tax.issued.classification.store', $document), $data)->assertSessionHasErrors('review');
        $this->assertSame(['marker' => 'unchanged'], TaxReturn::firstOrFail()->snapshot);
        $this->assertSame(1, IssuedFiscalReview::count());
    }

    public function test_special_cases_missing_evidence_permissions_and_protected_period_are_rejected(): void
    {
        $document = $this->document();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $data = $this->data($document);
        $this->post(route('tax.issued.classification.store', $document), [...$data, 'source_reference' => ''])->assertSessionHasErrors('source_reference');
        $this->post(route('tax.issued.classification.store', $document), [...$data, 'confirmed' => false])->assertSessionHasErrors('confirmed');
        $document->update(['collect_before_invoice' => true]);
        $this->post(route('tax.issued.classification.store', $document), $this->data($document))->assertSessionHasErrors('review');
        $document->update(['collect_before_invoice' => false, 'type' => 'credit_note']);
        $this->post(route('tax.issued.classification.store', $document), $this->data($document))->assertSessionHasErrors('review');
        $document->update(['type' => 'invoice']);
        AccountingPeriod::create(['fiscal_year_id' => FiscalYear::where('year', 2026)->firstOrFail()->id, 'year' => 2026, 'month' => 9, 'status' => 'closed']);
        $this->post(route('tax.issued.classification.store', $document), $this->data($document))->assertSessionHasErrors('review');
        $this->actingAs(User::factory()->create(['role' => 'technician']))->post(route('tax.issued.classification.store', $document), $this->data($document))->assertForbidden();
        $this->assertSame(0, IssuedFiscalReview::count());
    }
}
