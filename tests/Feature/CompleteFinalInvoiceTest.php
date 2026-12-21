<?php

namespace Tests\Feature;

use App\Models\JournalEntry;
use App\Models\Person;
use App\Models\Quote;
use App\Models\SalesDocument;
use App\Models\User;
use App\Services\Accounting\IssuedInvoiceCorrection;
use App\Services\Billing\SalesDocumentIssuer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompleteFinalInvoiceTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Quote $quote;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['role' => 'admin']);
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Sergio', 'last_name' => 'Final', 'tax_id' => '41000400W']);
        $this->quote = Quote::create([
            'person_id' => $customer->id, 'created_by' => $this->user->id, 'number' => 'PRE-FINAL-1', 'status' => 'accepted', 'issue_date' => '2026-07-01',
            'subtotal' => 10000, 'discount_amount' => 0, 'tax_amount' => 2100, 'amount' => 12100, 'customer_snapshot' => $customer->customerSnapshot(),
        ]);
        $this->quote->lines()->create(['position' => 1, 'description' => 'Instalación 8KW', 'quantity' => 1, 'unit_price' => 9740.50, 'discount_percent' => 0, 'tax_percent' => 21, 'subtotal' => 9740.50, 'discount_amount' => 0, 'tax_amount' => 2045.50, 'total' => 11786, 'is_selected' => true]);
        $this->quote->lines()->create(['position' => 2, 'description' => 'Pack Tramitación', 'quantity' => 1, 'unit_price' => 259.50, 'discount_percent' => 0, 'tax_percent' => 21, 'subtotal' => 259.50, 'discount_amount' => 0, 'tax_amount' => 54.50, 'total' => 314, 'is_selected' => true]);
        $this->actingAs($this->user);
    }

    public function test_the_complete_final_invoice_lists_the_whole_installation_and_deducts_issued_advances(): void
    {
        $first = $this->issuedAdvance(5000, '2026-07-10');
        $second = $this->issuedAdvance(5000, '2026-07-20');

        $this->post(route('quotes.convert', $this->quote), ['type' => 'invoice', 'billing_amount' => 2100, 'complete_installation' => '1', 'issue_date' => '2026-07-30'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $final = SalesDocument::where('quote_id', $this->quote->id)->latest('id')->firstOrFail();
        $this->assertSame('Factura final de la instalación', $final->billing_label);
        $this->assertSame(['2100.00', '1735.54', '364.46'], [$final->amount, $final->subtotal, $final->tax_amount]);
        $lines = $final->lines()->get();
        $this->assertCount(4, $lines);
        $this->assertSame(['11786.00', '314.00'], $lines->whereNull('deducted_document_id')->pluck('total')->values()->all());
        $deductions = $lines->whereNotNull('deducted_document_id')->values();
        $this->assertSame([$first->id, $second->id], $deductions->pluck('deducted_document_id')->all());
        $this->assertSame('-5000.00', $deductions[0]->total);
        $this->assertSame((string) round(-(float) $first->subtotal, 2), (string) (float) $deductions[0]->subtotal);
        $this->assertStringContainsString($first->number, $deductions[0]->description);
        $this->assertSame('2100.00', number_format((float) $lines->sum('total'), 2, '.', ''));

        $this->put(route('sales-documents.milestone', $final), ['billing_amount' => 1000, 'billing_label' => 'Otro'])->assertSessionHasErrors('billing_amount');

        $final->update(['collect_before_invoice' => false]);
        $this->post(route('sales-documents.issue', $final), ['issue_date' => '2026-07-30', 'due_date' => '2026-08-30'])->assertRedirect()->assertSessionHasNoErrors();
        $final->refresh();
        $this->assertSame('issued', $final->status);

        $entry = JournalEntry::whereMorphedTo('source', $final)->where('event', 'document')->with('lines.account')->sole();
        $byCode = $entry->lines->groupBy(fn ($line) => $line->account->code)->map(fn ($items) => [round((float) $items->sum('debit'), 2), round((float) $items->sum('credit'), 2)]);
        $this->assertSame(round((float) $entry->lines->sum('debit'), 2), round((float) $entry->lines->sum('credit'), 2));
        $this->assertSame([2100.0, 0.0], $byCode->first(fn ($amounts, $code) => str_starts_with((string) $code, '430')));
        $this->assertSame([0.0, 1735.54], $byCode->first(fn ($amounts, $code) => str_starts_with((string) $code, '700')));
        $this->assertSame([0.0, 364.46], $byCode->first(fn ($amounts, $code) => str_starts_with((string) $code, '477')));

        $this->assertFalse(IssuedInvoiceCorrection::eligible($final));
        $this->assertFalse(IssuedInvoiceCorrection::eligible($first));

        $html = view('pdf.sales-document', $this->pdfData($final))->render();
        $this->assertStringContainsString('Total de la instalación', $html);
        $this->assertMatchesRegularExpression('/<div class="totals-block">\s*<table class="totals">/', $html);
        $this->assertStringContainsString('12.100,00', $html);
        $this->assertStringContainsString('-10.000,00', $html);

        $advanceCredit = app(SalesDocumentIssuer::class)->creditNoteDraft($first, $this->user->id);
        $this->post(route('sales-documents.issue', $advanceCredit), ['issue_date' => '2026-07-31'])->assertSessionHasErrors('issue_date');
        $this->assertSame('draft', $advanceCredit->fresh()->status);

        $finalCredit = app(SalesDocumentIssuer::class)->creditNoteDraft($final, $this->user->id);
        $creditLines = $finalCredit->lines()->get();
        $this->assertSame('-2100.00', $finalCredit->amount);
        $this->assertSame('-2100.00', number_format((float) $creditLines->sum('total'), 2, '.', ''));
        $this->assertSame(['5000.00', '5000.00'], $creditLines->whereNotNull('deducted_document_id')->pluck('total')->values()->all());
    }

    public function test_the_complete_final_invoice_requires_issued_advances_and_the_whole_remaining_amount(): void
    {
        $this->post(route('quotes.convert', $this->quote), ['type' => 'invoice', 'billing_amount' => 12100, 'complete_installation' => '1', 'issue_date' => '2026-07-30'])
            ->assertSessionHasErrors('billing_amount');

        $this->issuedAdvance(5000, '2026-07-10');
        $this->post(route('quotes.convert', $this->quote), ['type' => 'invoice', 'billing_amount' => 1000, 'complete_installation' => '1', 'issue_date' => '2026-07-30'])
            ->assertSessionHasErrors('billing_amount');

        $this->post(route('quotes.convert', $this->quote), ['type' => 'invoice', 'billing_amount' => 3000, 'issue_date' => '2026-07-20'])->assertRedirect();
        $this->post(route('quotes.convert', $this->quote), ['type' => 'invoice', 'billing_amount' => 4100, 'complete_installation' => '1', 'issue_date' => '2026-07-30'])
            ->assertSessionHasErrors('billing_amount');
        $this->assertSame(2, SalesDocument::where('quote_id', $this->quote->id)->count());
    }

    public function test_a_milestone_cancelled_by_a_credit_note_is_billed_again_in_the_complete_final_invoice(): void
    {
        $first = $this->issuedAdvance(5000, '2026-07-10');
        $second = $this->issuedAdvance(5000, '2026-07-20');
        $last = $this->issuedAdvance(2100, '2026-07-25');
        $this->post(route('quotes.convert', $this->quote), ['type' => 'invoice', 'billing_amount' => 2100, 'complete_installation' => '1', 'issue_date' => '2026-07-30'])->assertRedirect();
        $this->assertSame(3, SalesDocument::where('quote_id', $this->quote->id)->where('type', 'invoice')->count());

        $credit = app(SalesDocumentIssuer::class)->creditNoteDraft($last, $this->user->id);
        $this->post(route('sales-documents.issue', $credit), ['issue_date' => '2026-07-30'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNotNull($credit->fresh()->locked_at);

        $this->post(route('quotes.convert', $this->quote), ['type' => 'invoice', 'billing_amount' => 2100, 'complete_installation' => '1', 'issue_date' => '2026-07-30'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $final = SalesDocument::where('quote_id', $this->quote->id)->where('type', 'invoice')->latest('id')->firstOrFail();
        $this->assertNotSame($last->id, $final->id);
        $this->assertSame('2100.00', $final->amount);
        $this->assertSame([$first->id, $second->id], $final->lines()->whereNotNull('deducted_document_id')->pluck('deducted_document_id')->all());
    }

    public function test_an_admin_can_correct_only_the_date_of_a_complete_final_invoice(): void
    {
        $this->issuedAdvance(5000, '2026-07-10');
        $this->issuedAdvance(5000, '2026-07-20');
        $this->post(route('quotes.convert', $this->quote), ['type' => 'invoice', 'billing_amount' => 2100, 'complete_installation' => '1', 'issue_date' => '2026-07-30'])->assertSessionHasNoErrors();
        $final = SalesDocument::where('quote_id', $this->quote->id)->latest('id')->firstOrFail();
        $final->update(['collect_before_invoice' => false]);
        $this->post(route('sales-documents.issue', $final), ['issue_date' => '2026-07-30', 'due_date' => '2026-07-30'])->assertSessionHasNoErrors();
        $final->refresh();
        $this->assertFalse(IssuedInvoiceCorrection::eligible($final));
        $this->assertTrue(IssuedInvoiceCorrection::dateEligible($final));
        $oldPdf = $final->archived_pdf_path;

        $this->put(route('sales-documents.update-issued-date', $final), ['issue_date' => '2026-07-15', 'revision' => IssuedInvoiceCorrection::revision($final), 'correction_reason' => 'Fecha de la operación'])
            ->assertSessionHasErrors('correction_reason');
        $this->put(route('sales-documents.update-issued-date', $final), ['issue_date' => '2026-07-25', 'revision' => IssuedInvoiceCorrection::revision($final), 'correction_reason' => 'Fecha de la operación'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $final->refresh();
        $this->assertSame('2026-07-25', $final->issue_date->toDateString());
        $this->assertSame('2026-07-25', $final->due_date->toDateString());
        $this->assertSame('2100.00', $final->amount);
        $this->assertSame(2, $final->lines()->whereNotNull('deducted_document_id')->count());
        $this->assertNotSame($oldPdf, $final->archived_pdf_path);
        $corrections = JournalEntry::whereMorphedTo('source', $final)->where('entry_kind', 'invoice_correction')->orderBy('id')->get();
        $this->assertSame(['2026-07-30', '2026-07-25'], $corrections->map(fn ($entry) => substr((string) $entry->entry_date, 0, 10))->all());
    }

    public function test_an_admin_can_correct_only_the_date_of_a_credit_note(): void
    {
        $advance = $this->issuedAdvance(5000, '2026-07-10');
        $credit = app(SalesDocumentIssuer::class)->creditNoteDraft($advance, $this->user->id);
        $this->post(route('sales-documents.issue', $credit), ['issue_date' => '2026-07-30'])->assertRedirect()->assertSessionHasNoErrors();
        $credit->refresh();
        $this->assertTrue(IssuedInvoiceCorrection::dateEligible($credit));
        $oldPdf = $credit->archived_pdf_path;
        $amount = $credit->amount;

        $this->put(route('sales-documents.update-issued-date', $credit), ['issue_date' => '2026-07-05', 'revision' => IssuedInvoiceCorrection::revision($credit), 'correction_reason' => 'Fecha de la operación'])
            ->assertSessionHasErrors('correction_reason');
        $this->put(route('sales-documents.update-issued-date', $credit), ['issue_date' => '2026-07-10', 'revision' => IssuedInvoiceCorrection::revision($credit), 'correction_reason' => 'Fecha de la operación'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $credit->refresh();
        $this->assertSame('2026-07-10', $credit->issue_date->toDateString());
        $this->assertSame($amount, $credit->amount);
        $this->assertSame('issued', $credit->status);
        $this->assertNotSame($oldPdf, $credit->archived_pdf_path);
        $corrections = JournalEntry::whereMorphedTo('source', $credit)->where('entry_kind', 'invoice_correction')->orderBy('id')->get();
        $this->assertSame(['2026-07-30', '2026-07-10'], $corrections->map(fn ($entry) => substr((string) $entry->entry_date, 0, 10))->all());
    }

    private function issuedAdvance(float $amount, string $date): SalesDocument
    {
        $this->post(route('quotes.convert', $this->quote), ['type' => 'invoice', 'billing_amount' => $amount, 'issue_date' => $date])->assertRedirect()->assertSessionHasNoErrors();
        $advance = SalesDocument::where('quote_id', $this->quote->id)->latest('id')->firstOrFail();
        $advance->update(['collect_before_invoice' => false]);
        $this->post(route('sales-documents.issue', $advance), ['issue_date' => $date, 'due_date' => $date])->assertRedirect()->assertSessionHasNoErrors();

        return $advance->refresh();
    }

    private function pdfData(SalesDocument $document): array
    {
        $document->load('lines');

        return ['document' => $document, 'kind' => 'invoice', 'company' => $document->issuerIdentity() + ['logo_data' => null, 'logo_is_fallback' => false], 'isReconstruction' => false, 'isDraft' => false];
    }
}
