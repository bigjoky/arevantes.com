<?php

namespace Tests\Feature;

use App\Models\AccountingPeriod;
use App\Models\FiscalYear;
use App\Models\IssuedFiscalEventCase;
use App\Models\JournalEntry;
use App\Models\SalesDocument;
use App\Models\SalesDocumentPayment;
use App\Models\TaxReturn;
use App\Models\User;
use App\Services\Tax\IssuedFiscalEventEvidence;
use App\Services\Tax\Model303Preview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use Tests\TestCase;

class IssuedFiscalEventEvidenceTest extends TestCase
{
    use RefreshDatabase;

    private function year(int $year = 2026): void
    {
        FiscalYear::updateOrCreate(['year' => $year], ['starts_on' => $year.'-01-01', 'ends_on' => $year.'-12-31', 'status' => 'open']);
    }

    private function invoice(array $attributes = []): SalesDocument
    {
        $year = (int) substr($attributes['issue_date'] ?? '2026-08-01', 0, 4);
        $this->year($year);
        $document = SalesDocument::create([...[
            'type' => 'invoice', 'number' => 'EVENT-'.str()->upper(str()->random(8)), 'status' => 'draft',
            'issue_date' => $year.'-08-01', 'subtotal' => 100, 'tax_amount' => 21, 'amount' => 121,
            'customer_snapshot' => ['country' => 'ES', 'tax_id' => 'B12345678'], 'collect_before_invoice' => true,
        ], ...$attributes]);
        $document->lines()->create(['position' => 1, 'description' => 'Synthetic operation', 'quantity' => 1,
            'unit_price' => 100, 'subtotal' => 100, 'discount_amount' => 0, 'tax_percent' => 21,
            'tax_amount' => 21, 'total' => 121]);

        return $document->fresh();
    }

    private function advanceData(SalesDocument $document, SalesDocumentPayment $payment, array $overrides = []): array
    {
        return [...[
            'event_type' => 'advance', 'evidence_date' => $payment->paid_at->toDateString(), 'source_reference' => 'Contrato / hito 1',
            'reason' => 'Evidencia de cobro parcial vinculada al hito', 'evidence_confirmed' => true,
            'source_references' => [['kind' => 'receipt', 'reference' => 'REC-TEST-1', 'description' => 'Justificante citado', 'dated_on' => $payment->paid_at->toDateString()]],
            'details' => ['operation_description' => 'Hito inicial del servicio', 'allocations' => [[
                'line_id' => $document->lines()->firstOrFail()->id, 'reference' => 'Hito 1', 'amount' => '50.00', 'currency' => 'EUR', 'tax_rate' => '21.00',
            ]]],
            'links' => [
                ['role' => 'operation_document', 'id' => $document->id],
                ['role' => 'payment', 'id' => $payment->id],
                ['role' => 'allocation_line', 'id' => $document->lines()->firstOrFail()->id],
            ],
        ], ...$overrides];
    }

    private function payment(SalesDocument $document, User $user, string $date = '2026-08-10', string $amount = '50.00'): SalesDocumentPayment
    {
        return $document->payments()->create(['created_by' => $user->id, 'paid_at' => $date, 'amount' => $amount, 'method' => 'bank_transfer', 'reference' => 'REC-TEST-1']);
    }

    public function test_advance_evidence_links_partial_receipt_to_operation_without_touching_financial_records(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $document = $this->invoice();
        $payment = $this->payment($document, $user);
        $documentBefore = $document->fresh()->getAttributes();
        $paymentBefore = $payment->fresh()->getAttributes();
        $entriesBefore = JournalEntry::count();
        $returnBefore = TaxReturn::count();

        $version = app(IssuedFiscalEventEvidence::class)->save(null, $this->advanceData($document, $payment), $user);

        $this->assertSame('evidence_complete_unvalidated', app(IssuedFiscalEventEvidence::class)->state($version)['status']);
        $this->assertSame('evidence_complete_unvalidated', app(IssuedFiscalEventEvidence::class)->statusesForDocuments([$document->id])[$document->id][0]['status']);
        $this->assertSame('issued-fiscal-event-evidence-v1', $version->evidence_snapshot['version']);
        $this->assertSame('50.00', $version->details['allocations'][0]['amount']);
        $this->assertSame($documentBefore, $document->fresh()->getAttributes());
        $this->assertSame($paymentBefore, $payment->fresh()->getAttributes());
        $this->assertSame($entriesBefore, JournalEntry::count());
        $this->assertSame($returnBefore, TaxReturn::count());
        $this->assertSame(1, IssuedFiscalEventCase::count());
        $this->actingAs($user)->get(route('tax.issued.evidence.show', $version->case_id))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->component('tax/issued-event-evidence')
            ->where('selectedCase.history.0.author_id', $user->id)
            ->where('selectedCase.history.0.fingerprint', $version->evidence_fingerprint)
            ->where('selectedCase.history.0.snapshot.version', 'issued-fiscal-event-evidence-v1'));
        try {
            $version->update(['reason' => 'Attempt to rewrite history']);
            $this->fail('Evidence versions must be append-only.');
        } catch (LogicException) {
            $this->assertSame('Evidencia de cobro parcial vinculada al hito', $version->fresh()->reason);
        }
    }

    public function test_cancelled_receipt_and_incomplete_case_remain_evidence_only_and_pending(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $document = $this->invoice();
        $payment = $this->payment($document, $user);
        $payment->forceFill(['voided_at' => now(), 'voided_by' => $user->id, 'void_reason' => 'Synthetic cancellation', 'void_operation_key' => (string) str()->uuid()])->save();
        $data = $this->advanceData($document, $payment, [
            'source_references' => [], 'evidence_confirmed' => false,
            'details' => ['operation_description' => null, 'allocations' => []],
        ]);
        $version = app(IssuedFiscalEventEvidence::class)->save(null, $data, $user);
        $savedPayment = collect($version->evidence_snapshot['sources']['links'])->firstWhere('type', 'sales_document_payment');

        $this->assertNotNull($savedPayment['record']['voided_at']);
        $this->assertSame('evidence_pending', app(IssuedFiscalEventEvidence::class)->state($version)['status']);
        $this->assertContains('documentary_confirmation_missing', app(IssuedFiscalEventEvidence::class)->state($version)['gaps']);
        $this->assertSame(0, TaxReturn::count());
        $this->assertSame(0, JournalEntry::count());
    }

    public function test_source_change_marks_saved_advance_evidence_stale_and_does_not_change_preview_amounts(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $document = $this->invoice();
        $payment = $this->payment($document, $user);
        $version = app(IssuedFiscalEventEvidence::class)->save(null, $this->advanceData($document, $payment), $user);
        $document->update(['notes' => 'Changed after evidence was captured']);

        $this->assertSame('evidence_stale', app(IssuedFiscalEventEvidence::class)->state($version)['status']);
        $this->assertSame('evidence_stale', app(IssuedFiscalEventEvidence::class)->statusesForDocuments([$document->id])[$document->id][0]['status']);
        $report = ['period' => ['year' => 2026, 'quarter' => 3], 'issued' => [[
            'source_type' => 'sales_document', 'source_id' => $document->id, 'number' => $document->number, 'date' => '2026-08-01',
            'party' => 'Synthetic', 'rate' => 21, 'base' => 100, 'vat' => 21,
        ]], 'received' => []];
        $preview = new Model303Preview;
        $before = $preview->make($report, [$document->id => ['type' => 'invoice', 'country' => 'ES']]);
        $after = $preview->make($report, [$document->id => ['type' => 'invoice', 'country' => 'ES', 'event_evidence_cases' => [[
            'case_id' => $version->case_id, 'event_type' => 'advance', 'version' => 1, 'status' => 'evidence_stale', 'gaps' => ['linked_source_changed'],
        ]]]]);
        $this->assertSame($before['groups'], $after['groups']);
        $this->assertSame($before['ready'], $after['ready']);
        $this->assertContains('event_evidence_stale', $after['issuedDiagnostics'][0]['fiscal_issues']);
        $this->assertSame(0, TaxReturn::count());
        $this->assertSame(0, JournalEntry::count());
    }

    public function test_rectification_records_signed_up_and_down_differences_without_assigning_a_period(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $original = $this->invoice(['status' => 'issued', 'locked_at' => now(), 'collect_before_invoice' => false]);
        $credit = SalesDocument::create(['type' => 'credit_note', 'source_document_id' => $original->id, 'number' => 'CN-EVIDENCE-1',
            'status' => 'issued', 'issue_date' => '2026-09-01', 'locked_at' => now(), 'subtotal' => -100, 'tax_amount' => -21, 'amount' => -121,
            'customer_snapshot' => $original->customer_snapshot, 'notes' => 'Correction of invoice '.$original->number]);
        $credit->lines()->create(['position' => 1, 'description' => 'Correction', 'quantity' => -1, 'unit_price' => 100, 'subtotal' => -100,
            'discount_amount' => 0, 'tax_percent' => 21, 'tax_amount' => -21, 'total' => -121]);
        $data = [
            'event_type' => 'rectification', 'evidence_date' => '2026-08-28', 'source_reference' => 'RECT-CAUSE-1',
            'reason' => 'Registrar documentos y diferencias declaradas por revisor', 'evidence_confirmed' => true,
            'source_references' => [['kind' => 'notice', 'reference' => 'AVISO-1', 'description' => 'Comunicación de rectificación']],
            'details' => ['cause' => 'Corrección documentada, tratamiento pendiente de gestoría', 'deltas' => [
                ['tax_rate' => '21.00', 'base_delta' => '-10.00', 'vat_delta' => '-2.10'],
                ['tax_rate' => '10.00', 'base_delta' => '5.00', 'vat_delta' => '0.50'],
            ]],
            'links' => [['role' => 'rectification_document', 'id' => $credit->id], ['role' => 'original_invoice', 'id' => $original->id]],
        ];
        $version = app(IssuedFiscalEventEvidence::class)->save(null, $data, $user);

        $this->assertSame('evidence_complete_unvalidated', app(IssuedFiscalEventEvidence::class)->state($version)['status']);
        $this->assertSame('-10.00', $version->details['deltas'][0]['base_delta']);
        $this->assertSame('5.00', $version->details['deltas'][1]['base_delta']);
        $this->assertArrayNotHasKey('tax_period', $version->evidence_snapshot['submitted']);
        $this->assertArrayNotHasKey('classification', $version->evidence_snapshot['submitted']);
        $this->assertSame(0, TaxReturn::count());
        $this->assertSame(0, JournalEntry::count());
    }

    public function test_rectification_with_missing_or_unmatched_original_remains_pending(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $original = $this->invoice(['status' => 'issued', 'locked_at' => now(), 'collect_before_invoice' => false]);
        $other = $this->invoice(['status' => 'issued', 'locked_at' => now(), 'collect_before_invoice' => false]);
        $credit = SalesDocument::create(['type' => 'credit_note', 'source_document_id' => $original->id, 'number' => 'CN-EVIDENCE-2',
            'status' => 'issued', 'issue_date' => '2026-09-02', 'locked_at' => now(), 'subtotal' => -1, 'tax_amount' => -0.21, 'amount' => -1.21,
            'customer_snapshot' => $original->customer_snapshot, 'notes' => 'Generic correction note']);
        $version = app(IssuedFiscalEventEvidence::class)->save(null, [
            'event_type' => 'rectification', 'evidence_date' => '2026-09-01', 'reason' => 'Source invoice link needs confirmation',
            'source_references' => [], 'evidence_confirmed' => false, 'details' => ['cause' => null, 'deltas' => []],
            'links' => [['role' => 'rectification_document', 'id' => $credit->id], ['role' => 'original_invoice', 'id' => $other->id]],
        ], $user);

        $state = app(IssuedFiscalEventEvidence::class)->state($version);
        $this->assertSame('evidence_pending', $state['status']);
        $this->assertContains('original_link_not_confirmed_by_erp', $state['gaps']);
        $this->assertFalse($version->evidence_snapshot['sources']['relationships']['original_link_matches_erp']);
    }

    public function test_permissions_protected_periods_and_protected_returns_block_evidence_versions(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $document = $this->invoice(['status' => 'issued', 'locked_at' => now(), 'collect_before_invoice' => false]);
        $payment = $this->payment($document, $user);
        $data = $this->advanceData($document, $payment);
        AccountingPeriod::create(['fiscal_year_id' => FiscalYear::where('year', 2026)->firstOrFail()->id, 'year' => 2026, 'month' => 8, 'status' => 'closed']);
        try {
            app(IssuedFiscalEventEvidence::class)->save(null, $data, $user);
            $this->fail('A closed accounting period must be protected.');
        } catch (ValidationException) {
            $this->assertSame(0, IssuedFiscalEventCase::count());
        }
        AccountingPeriod::query()->delete();
        TaxReturn::create(['tax_type' => 'vat', 'year' => 2026, 'quarter' => 3, 'period_from' => '2026-07-01', 'period_to' => '2026-09-30',
            'status' => 'filed', 'output_vat' => 0, 'input_vat' => 0, 'result' => 0, 'snapshot' => ['marker' => 'stable'], 'prepared_at' => now()]);
        try {
            app(IssuedFiscalEventEvidence::class)->save(null, $data, $user);
            $this->fail('A filed return must be protected.');
        } catch (ValidationException) {
            $this->assertSame(0, IssuedFiscalEventCase::count());
            $this->assertSame(['marker' => 'stable'], TaxReturn::firstOrFail()->snapshot);
        }

        $this->actingAs(User::factory()->create(['role' => 'technician']))
            ->get(route('tax.issued.evidence.index'))->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'technician']))
            ->post(route('tax.issued.evidence.store'), $data + ['event_type' => 'advance'])->assertForbidden();
    }

    public function test_2027_evidence_does_not_make_the_303_period_supported(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 27));
        $user = User::factory()->create(['role' => 'admin']);
        $document = $this->invoice(['issue_date' => '2027-02-01', 'collect_before_invoice' => true]);
        $this->year(2027);
        $payment = $this->payment($document, $user, '2027-02-15');
        $data = $this->advanceData($document, $payment, ['evidence_date' => null]);
        $version = app(IssuedFiscalEventEvidence::class)->save(null, $data, $user);
        $report = ['period' => ['year' => 2027, 'quarter' => 1], 'issued' => [], 'received' => []];
        $preview = (new Model303Preview)->make($report, []);

        $this->assertSame('evidence_complete_unvalidated', app(IssuedFiscalEventEvidence::class)->state($version)['status']);
        $this->assertFalse($preview['supported']);
        $this->assertFalse($preview['ready']);
        $this->assertNull($preview['groups'][0]['base']);
        $this->assertSame(0, TaxReturn::count());
    }
}
