<?php

namespace App\Services\Accounting;

use App\Models\AccountingEntryCorrection;
use App\Models\AuditLog;
use App\Models\FiscalYear;
use App\Models\Installation;
use App\Models\JournalEntry;
use App\Models\Person;
use App\Models\Quote;
use App\Models\SalesDocument;
use App\Models\SalesDocumentLine;
use App\Models\TaxReturn;
use App\Services\Documents\DocumentPdf;
use App\Services\Documents\SalesDocumentConversion;
use App\Services\Finance\AcceptancePaymentManager;
use App\Services\Quotes\QuoteCalculator;
use App\Support\Documents\LineHierarchy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class IssuedInvoiceCorrection
{
    public function __construct(private AccountingSynchronizer $accounting, private AccountingPeriodManager $periods, private JournalPoster $poster) {}

    public static function eligible(SalesDocument $document): bool
    {
        return $document->type === 'invoice' && $document->locked_at && in_array($document->status, ['issued', 'partial', 'paid', 'overdue'], true)
            // Complete final invoices and the advances they deduct are corrected with credit notes, never edited in place.
            && ! $document->deductsAdvances()
            && ! SalesDocumentLine::query()->where('deducted_document_id', $document->id)->exists();
    }

    public static function snapshot(SalesDocument $document): array
    {
        return [...$document->attributesToArray(), 'archived_pdf_path' => $document->archived_pdf_path, 'archived_pdf_hash' => $document->archived_pdf_hash, 'lines' => $document->lines()->get()->toArray(), 'payments' => $document->payments()->get()->toArray()];
    }

    public static function revision(SalesDocument $document): string
    {
        return hash('sha256', json_encode(self::snapshot($document), JSON_THROW_ON_ERROR));
    }

    public function correct(SalesDocument $invoice, array $data, Request $request): void
    {
        abort_unless($request->user()->hasRole('admin') && $request->user()->can('manage-admin'), 403);
        $createdArchive = null;
        $disk = Storage::disk(config('filesystems.private'));
        try {
            DB::transaction(function () use ($invoice, $data, $request, $disk, &$createdArchive) {
                $quote = $invoice->quote_id ? Quote::lockForUpdate()->findOrFail($invoice->quote_id) : null;
                app(SalesDocumentConversion::class)->lockCapacityRoot($invoice);
                $invoice = SalesDocument::lockForUpdate()->findOrFail($invoice->id);
                abort_unless(self::eligible($invoice), 422);
                if (! hash_equals(self::revision($invoice), $request->string('revision')->toString())) {
                    $this->fail('The invoice has changed. Reload it before editing.');
                }
                if ($invoice->childDocuments()->where('type', 'credit_note')->exists()) {
                    $this->fail('This invoice already has a credit note. Review the correction before editing.');
                }
                // A correction must retain a verified original, never manufacture the missing historical original.
                app(DocumentPdf::class)->render($invoice, 'invoice');
                if (AccountingEntryCorrection::whereIn('journal_entry_id', JournalEntry::whereMorphedTo('source', $invoice)->select('id'))->exists()) {
                    $this->fail('Review the manual journal correction before changing this fiscal document.');
                }
                $before = self::snapshot($invoice);
                $oldDate = $invoice->issue_date->toDateString();
                $newDate = Carbon::parse($data['issue_date'])->toDateString();
                $data['issue_date'] = $newDate;
                $dates = array_unique([$oldDate, $newDate]);
                sort($dates);
                foreach ($dates as $date) {
                    $this->assertDateOpen($date);
                }
                $totals = $this->calculate($invoice, LineHierarchy::normalize($data['lines']));
                $payments = $invoice->payments()->lockForUpdate()->get();
                $paid = round((float) $payments->sum('amount'), 2);
                if ($totals['amount'] < $paid) {
                    $this->fail('The invoice total cannot be less than its registered payments.');
                }
                if ($quote) {
                    $others = (float) SalesDocument::where('quote_id', $quote->id)->where('type', 'invoice')->whereKeyNot($invoice->id)->sum('amount');
                    if (round($others + $totals['amount'], 2) > (float) $quote->amount && $totals['amount'] > (float) $invoice->amount) {
                        $this->fail('The invoices cannot exceed the accepted proposal total.');
                    }
                }
                $installation = isset($data['installation_id']) ? Installation::find($data['installation_id']) : null;
                if ($installation?->person_id && (int) $installation->person_id !== (int) $data['person_id']) {
                    $this->fail('The installation does not belong to the selected customer.');
                }
                $customer = Person::findOrFail($data['person_id']);
                $oldCustomerAccount = app(PostedAccountSnapshot::class)->control($invoice, ['430']) ?: ($invoice->customer?->receivable_account_code ?: '430');
                if (ThirdPartyAccounts::missing($customer->receivable_account_code)) {
                    app(ThirdPartyAccounts::class)->provision($customer);
                }
                $newCustomerAccount = $customer->receivable_account_code ?: app(GroupingAccounts::class)->detail('430');
                $oldLines = app(PostedAccountSnapshot::class)->lines($invoice) ?: $this->accounting->salesDocumentLines($invoice);
                $posted = $invoice->accountingEntry()->exists();
                if ($posted) {
                    $this->assertAccountingMatches($invoice, $oldLines);
                }
                if ($oldCustomerAccount !== $newCustomerAccount) {
                    foreach ($payments as $payment) {
                        $this->assertDateOpen($payment->paid_at->toDateString());
                        $cashAccount = app(GroupingAccounts::class)->detail($payment->method === 'cash' ? '570' : '572');
                        if ($payment->accountingEntry()->exists()) {
                            $this->assertAccountingMatches($payment, [[$cashAccount, (float) $payment->amount, 0], [$oldCustomerAccount, 0, (float) $payment->amount]]);
                        }
                    }
                }
                if ($quote && (float) $quote->amount > 0) {
                    $data['billing_percentage'] = round($totals['amount'] / (float) $quote->amount * 100, 2);
                }
                unset($data['lines']);
                $invoice->fill([...$data, ...array_diff_key($totals, ['lines' => true]), 'customer_snapshot' => $customer->customerSnapshot(), 'paid_amount' => $paid]);
                $invoice->refreshSiteSnapshot();
                $invoice->save();
                $kept = [];
                foreach ($totals['lines'] as $lineData) {
                    $id = $lineData['id'] ?? null;
                    unset($lineData['id']);
                    $line = $id ? $invoice->lines()->findOrFail($id) : $invoice->lines()->make();
                    $line->fill($lineData)->save();
                    $kept[] = $line->id;
                }
                $invoice->lines()->whereNotIn('id', $kept)->delete();
                LineHierarchy::link($invoice->lines()->get());
                $invoice->refresh();
                $newLines = $this->accounting->salesDocumentLines($invoice);
                $entries = [];
                if ($posted && (! PostedAccountSnapshot::equivalent($oldLines, $newLines) || $oldDate !== $newDate)) {
                    $entries = $this->postCorrection($invoice, $oldDate, $oldLines, $newDate, $newLines, $request->user()->id);
                } elseif (! $posted) {
                    $this->accounting->syncSalesDocument($invoice, $request->user()->id);
                }
                if ($oldCustomerAccount !== $newCustomerAccount) {
                    foreach ($payments as $payment) {
                        $cashAccount = app(GroupingAccounts::class)->detail($payment->method === 'cash' ? '570' : '572');
                        if ($payment->accountingEntry()->exists()) {
                            $entries = [...$entries, ...$this->postCorrection($payment, $payment->paid_at->toDateString(), [[$cashAccount, (float) $payment->amount, 0], [$oldCustomerAccount, 0, (float) $payment->amount]], $payment->paid_at->toDateString(), [[$cashAccount, (float) $payment->amount, 0], [$newCustomerAccount, 0, (float) $payment->amount]], $request->user()->id)];
                        } else {
                            $payment->unsetRelation('document');
                            $this->accounting->syncCustomerPayment($payment, $request->user()->id);
                        }
                    }
                }
                $status = $paid >= (float) $invoice->amount ? 'paid' : ($paid > 0 ? 'partial' : ($invoice->due_date?->isPast() ? 'overdue' : 'issued'));
                $invoice->update(['status' => $status]);
                $net = round((float) $invoice->subtotal - (float) $invoice->discount_amount, 2);
                $invoice->recurringServiceBilling?->update(['status' => $status, 'net_amount' => $net, 'tax_amount' => $invoice->tax_amount,
                    'gross_amount' => $invoice->amount, 'tax_percent' => $net > 0 ? round((float) $invoice->tax_amount / $net * 100, 2) : 0,
                    'due_on' => $invoice->due_date ?? $invoice->issue_date]);
                if ($invoice->is_acceptance_invoice && $quote) {
                    app(AcceptancePaymentManager::class)->refresh($quote);
                }
                if ($invoice->sourceDocument) {
                    app(SalesDocumentConversion::class)->refresh($invoice->sourceDocument);
                }
                $currentPdf = $invoice->fresh(['lines']);
                $currentPdf->forceFill(['archived_pdf_path' => null, 'archived_pdf_hash' => null]);
                $bytes = app(DocumentPdf::class)->renderForArchiving($currentPdf);
                $hash = hash('sha256', $bytes);
                $path = 'issued-invoices/'.$invoice->id.'/'.$hash.'.pdf';
                if (! $disk->exists($path)) {
                    $createdArchive = $path;
                    if (! $disk->put($path, $bytes)) {
                        throw new \RuntimeException('The corrected invoice PDF could not be archived.');
                    }
                }
                $invoice->forceFill(['archived_pdf_path' => $path, 'archived_pdf_hash' => $hash])->save();
                $invoice->deliveries()->whereNull('revoked_at')->update(['revoked_at' => now()]);
                AuditLog::create(['user_id' => $request->user()->id, 'event' => 'issued_invoice_corrected', 'auditable_type' => $invoice->getMorphClass(), 'auditable_id' => $invoice->id,
                    'old_values' => $before, 'new_values' => [...self::snapshot($invoice), 'correction_reason' => $request->input('correction_reason'), 'journal_entry_ids' => $entries],
                    'ip_address' => $request->ip(), 'user_agent' => $request->userAgent(), 'route' => $request->route()?->getName(), 'method' => $request->method()]);
            });
        } catch (\Throwable $exception) {
            if ($createdArchive !== null) {
                $disk->delete($createdArchive);
            }
            throw $exception;
        }
    }

    /** Complete final invoices and credit notes keep their lines and amounts; only their dates may be corrected in place. */
    public static function dateEligible(SalesDocument $document): bool
    {
        if (! $document->locked_at || ! in_array($document->status, ['issued', 'partial', 'paid', 'overdue'], true)) {
            return false;
        }

        return ($document->type === 'invoice' && $document->deductsAdvances())
            || ($document->type === 'credit_note' && $document->source_document_id !== null);
    }

    public function correctDate(SalesDocument $invoice, string $issueDate, Request $request): void
    {
        abort_unless($request->user()->hasRole('admin') && $request->user()->can('manage-admin'), 403);
        $createdArchive = null;
        $disk = Storage::disk(config('filesystems.private'));
        try {
            DB::transaction(function () use ($invoice, $issueDate, $request, $disk, &$createdArchive) {
                if ($invoice->quote_id) {
                    Quote::lockForUpdate()->findOrFail($invoice->quote_id);
                }
                $invoice = SalesDocument::lockForUpdate()->findOrFail($invoice->id);
                abort_unless(self::dateEligible($invoice), 422);
                if (! hash_equals(self::revision($invoice), $request->string('revision')->toString())) {
                    $this->fail('The invoice has changed. Reload it before editing.');
                }
                if ($invoice->childDocuments()->where('type', 'credit_note')->exists()) {
                    $this->fail('This invoice already has a credit note. Review the correction before editing.');
                }
                app(DocumentPdf::class)->render($invoice, 'invoice');
                if (AccountingEntryCorrection::whereIn('journal_entry_id', JournalEntry::whereMorphedTo('source', $invoice)->select('id'))->exists()) {
                    $this->fail('Review the manual journal correction before changing this fiscal document.');
                }
                $oldDate = $invoice->issue_date->toDateString();
                $newDate = Carbon::parse($issueDate)->toDateString();
                if ($oldDate === $newDate) {
                    $this->fail('The new date matches the current invoice date.');
                }
                $dates = [$oldDate, $newDate];
                sort($dates);
                foreach ($dates as $date) {
                    $this->assertDateOpen($date);
                }
                if ($invoice->type === 'credit_note') {
                    $original = SalesDocument::findOrFail($invoice->source_document_id);
                    if ($original->issue_date->toDateString() > $newDate) {
                        $this->fail('The credit note cannot be dated before the invoice it rectifies.');
                    }
                } else {
                    $advances = SalesDocument::whereIn('id', $invoice->lines()->whereNotNull('deducted_document_id')->pluck('deducted_document_id'))->get();
                    if ($advances->contains(fn (SalesDocument $advance) => $advance->issue_date->toDateString() > $newDate)) {
                        $this->fail('The complete final invoice cannot be dated before the advances it deducts.');
                    }
                }
                $prefix = Str::beforeLast((string) $invoice->number, '-').'-';
                $series = SalesDocument::where('type', $invoice->type)->whereNotNull('locked_at')->whereKeyNot($invoice->id)->where('number', 'like', $prefix.'%');
                $previous = (clone $series)->where('number', '<', $invoice->number)->max('issue_date');
                $next = (clone $series)->where('number', '>', $invoice->number)->min('issue_date');
                if (($previous && substr((string) $previous, 0, 10) > $newDate) || ($next && substr((string) $next, 0, 10) < $newDate)) {
                    $this->fail('The new date would break the chronological order of the invoice numbering.');
                }
                $before = self::snapshot($invoice);
                $lines = app(PostedAccountSnapshot::class)->lines($invoice) ?: $this->accounting->salesDocumentLines($invoice);
                $posted = $invoice->accountingEntry()->exists();
                if ($posted) {
                    $this->assertAccountingMatches($invoice, $lines);
                }
                $dueDate = $invoice->due_date ? Carbon::parse($newDate)->addDays($invoice->issue_date->diffInDays($invoice->due_date, false))->toDateString() : null;
                $invoice->forceFill(['issue_date' => $newDate, 'due_date' => $dueDate])->save();
                $entries = $posted ? $this->postCorrection($invoice, $oldDate, $lines, $newDate, $lines, $request->user()->id) : [];
                if ($invoice->type === 'invoice') {
                    $paid = round((float) $invoice->payments()->sum('amount'), 2);
                    $invoice->update(['status' => $paid >= (float) $invoice->amount ? 'paid' : ($paid > 0 ? 'partial' : ($invoice->due_date?->isPast() ? 'overdue' : 'issued'))]);
                }
                $currentPdf = $invoice->fresh(['lines']);
                $currentPdf->forceFill(['archived_pdf_path' => null, 'archived_pdf_hash' => null]);
                $bytes = app(DocumentPdf::class)->renderForArchiving($currentPdf);
                $hash = hash('sha256', $bytes);
                $path = 'issued-invoices/'.$invoice->id.'/'.$hash.'.pdf';
                if (! $disk->exists($path)) {
                    $createdArchive = $path;
                    if (! $disk->put($path, $bytes)) {
                        throw new \RuntimeException('The corrected invoice PDF could not be archived.');
                    }
                }
                $invoice->forceFill(['archived_pdf_path' => $path, 'archived_pdf_hash' => $hash])->save();
                $invoice->deliveries()->whereNull('revoked_at')->update(['revoked_at' => now()]);
                AuditLog::create(['user_id' => $request->user()->id, 'event' => 'issued_invoice_corrected', 'auditable_type' => $invoice->getMorphClass(), 'auditable_id' => $invoice->id,
                    'old_values' => $before, 'new_values' => [...self::snapshot($invoice), 'correction_reason' => $request->input('correction_reason'), 'journal_entry_ids' => $entries],
                    'ip_address' => $request->ip(), 'user_agent' => $request->userAgent(), 'route' => $request->route()?->getName(), 'method' => $request->method()]);
            });
        } catch (\Throwable $exception) {
            if ($createdArchive !== null) {
                $disk->delete($createdArchive);
            }
            throw $exception;
        }
    }

    private function calculate(SalesDocument $invoice, array $inputs): array
    {
        $existing = $invoice->lines()->with('sourceLine')->get()->keyBy('id');
        $totals = app(QuoteCalculator::class)->calculate($inputs);
        foreach ($totals['lines'] as &$line) {
            $original = isset($line['id']) ? $existing->get($line['id']) : null;
            if (! $original) {
                continue;
            }
            if ($original->sourceLine) {
                $otherQuantity = (float) SalesDocumentLine::where('source_line_id', $original->source_line_id)->where('sales_document_id', '!=', $invoice->id)->whereHas('document', fn ($query) => $query->where('type', 'invoice'))->sum('quantity');
                if (round((float) $line['quantity'] + $otherQuantity, 3) > (float) $original->sourceLine->quantity) {
                    $this->fail('The invoice quantity exceeds the quantity available on its source document.');
                }
            }
            $unchanged = collect(['quantity', 'unit_price', 'discount_percent', 'tax_percent'])->every(fn ($field) => (float) $line[$field] === (float) $original->{$field});
            if ($unchanged) {
                foreach (['subtotal', 'discount_amount', 'tax_amount', 'total'] as $field) {
                    $line[$field] = (float) $original->{$field};
                }
            }
        }
        unset($line);
        foreach (['subtotal', 'discount_amount', 'tax_amount', 'amount'] as $field) {
            $totals[$field] = round((float) collect($totals['lines'])->sum($field === 'amount' ? 'total' : $field), 2);
        }

        return $totals;
    }

    private function assertDateOpen(string $date): void
    {
        $year = FiscalYear::whereDate('starts_on', '<=', $date)->whereDate('ends_on', '>=', $date)->lockForUpdate()->first();
        if (! $year || $year->status !== 'open') {
            $this->fail('The invoice date must belong to an open fiscal year.');
        }
        $this->periods->assertOpen($date);
        if (TaxReturn::whereIn('status', ['prepared', 'filed'])->whereDate('period_from', '<=', $date)->whereDate('period_to', '>=', $date)->lockForUpdate()->exists()) {
            $this->fail('A prepared or filed tax return protects this invoice.');
        }
    }

    private function assertAccountingMatches(Model $source, array $expectedLines): void
    {
        $actual = [];
        foreach (JournalEntry::whereMorphedTo('source', $source)->with('lines.account')->get() as $entry) {
            foreach ($entry->lines as $line) {
                $code = $line->account->code;
                $actual[$code] = ($actual[$code] ?? 0) + (int) round(((float) $line->debit - (float) $line->credit) * 100);
            }
        }
        $expected = [];
        foreach ($expectedLines as [$code, $debit, $credit]) {
            $expected[$code] = ($expected[$code] ?? 0) + (int) round(($debit - $credit) * 100);
        }
        $actual = array_filter(app(GroupingAccounts::class)->comparable($actual));
        $expected = array_filter(app(GroupingAccounts::class)->comparable($expected));
        ksort($actual);
        ksort($expected);
        if ($actual !== $expected) {
            $this->fail('The invoice accounting differs from its document. Review it before editing.');
        }
    }

    private function postCorrection(Model $source, string $oldDate, array $oldLines, string $newDate, array $newLines, int $userId): array
    {
        $event = Str::random(20);
        $entries = [];
        foreach ([[$oldDate, $oldLines, true], [$newDate, $newLines, false]] as [$date, $lines, $reverse]) {
            $lines = collect($lines)->filter(fn ($line) => (float) $line[1] !== 0.0 || (float) $line[2] !== 0.0)
                ->map(fn ($line) => ['account_code' => $line[0], 'debit' => $line[$reverse ? 2 : 1], 'credit' => $line[$reverse ? 1 : 2]])->values()->all();
            if ($lines) {
                $entries[] = $this->poster->post($date, $source instanceof SalesDocument ? $source->number.' — correction' : 'Receipt correction', $lines, $userId, 'invoice_correction', $source, ($reverse ? 'undo_' : 'apply_').$event)->id;
            }
        }

        return $entries;
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['correction_reason' => __($message)]);
    }
}
