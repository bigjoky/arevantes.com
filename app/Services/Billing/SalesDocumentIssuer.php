<?php

namespace App\Services\Billing;

use App\Models\CompanyProfile;
use App\Models\Person;
use App\Models\Quote;
use App\Models\SalesDocument;
use App\Models\SalesDocumentLine;
use App\Services\Accounting\AccountingSynchronizer;
use App\Services\Documents\DocumentNumber;
use App\Services\Documents\DocumentPdf;
use App\Services\Finance\OutstandingBalanceCalculator;
use App\Support\Documents\LineHierarchy;
use Brick\Math\BigDecimal;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Emisión de facturas y rectificativas: numeración (en la serie del documento o
 * la elegida en `numbering_series`), identidad fiscal congelada, asiento y PDF
 * archivado con su huella SHA-256. La usan la pantalla de ventas y la tienda.
 */
class SalesDocumentIssuer
{
    public function __construct(
        private AccountingSynchronizer $accounting,
        private OutstandingBalanceCalculator $balances,
    ) {}

    /**
     * @param  array{issue_date: string, due_date?: ?string}  $data
     * @param  (Closure(SalesDocument): void)|null  $guard  comprobación adicional con el documento bloqueado
     */
    public function issue(SalesDocument $salesDocument, array $data, ?int $userId, ?Closure $guard = null): SalesDocument
    {
        $createdArchive = null;
        $disk = Storage::disk(config('filesystems.private'));
        try {
            DB::transaction(function () use ($salesDocument, $data, $userId, $guard, $disk, &$createdArchive) {
                if ($salesDocument->quote_id) {
                    Quote::lockForUpdate()->findOrFail($salesDocument->quote_id);
                }
                $salesDocument = SalesDocument::query()->lockForUpdate()->findOrFail($salesDocument->id);
                abort_unless(in_array($salesDocument->type, ['invoice', 'credit_note'], true) && $salesDocument->status === 'draft' && $salesDocument->locked_at === null, 422, __('Only draft invoices can be issued.'));
                if ($guard) {
                    $guard($salesDocument);
                }
                if ($salesDocument->type === 'invoice' && $salesDocument->deductsAdvances()) {
                    $advances = SalesDocument::query()->whereIn('id', $salesDocument->lines()->whereNotNull('deducted_document_id')->pluck('deducted_document_id'))->lockForUpdate()->get();
                    if ($advances->contains(fn (SalesDocument $advance) => ! $advance->locked_at || $advance->childDocuments()->where('type', 'credit_note')->exists())) {
                        throw ValidationException::withMessages(['issue_date' => __('An advance deducted by this invoice has changed. Delete the draft and create the complete final invoice again.')]);
                    }
                }
                if ($salesDocument->type === 'invoice' && blank($data['due_date'] ?? null)) {
                    $data['due_date'] = Carbon::parse($data['issue_date'])
                        ->addDays($salesDocument->collect_before_invoice ? 0 : (int) (data_get($salesDocument->customer_snapshot, 'payment_terms_days') ?? 30))
                        ->toDateString();
                }
                if ($salesDocument->type === 'credit_note') {
                    $original = SalesDocument::lockForUpdate()->findOrFail($salesDocument->source_document_id);
                    abort_unless($original->type === 'invoice' && $original->locked_at, 422);
                    if (SalesDocumentLine::query()->where('deducted_document_id', $original->id)->whereHas('document', fn ($query) => $query->whereNotNull('locked_at'))->exists()) {
                        throw ValidationException::withMessages(['issue_date' => __('This advance is already deducted in an issued complete final invoice. Correct that final invoice instead.')]);
                    }
                    $credited = BigDecimal::of((string) $original->childDocuments()->where('type', 'credit_note')->where('status', '<>', 'draft')->sum('amount'))->abs();
                    if ($credited->plus(BigDecimal::of($salesDocument->amount)->abs())->isGreaterThan($original->amount)) {
                        throw ValidationException::withMessages(['issue_date' => __('Credit notes cannot exceed the original invoice amount.')]);
                    }
                }
                if ($salesDocument->collect_before_invoice && round((float) $salesDocument->payments()->sum('amount'), 2) < (float) $salesDocument->amount) {
                    throw ValidationException::withMessages(['issue_date' => __('Collect the full milestone amount before issuing its invoice.')]);
                }
                // The fiscal identity is frozen when the invoice is issued, not when its quote or draft was prepared;
                // payment terms above keep the conditions agreed in the quote.
                if ($salesDocument->type === 'invoice' && $salesDocument->person_id) {
                    $salesDocument->customer_snapshot = Person::findOrFail($salesDocument->person_id)->customerSnapshot();
                }
                $issued = app(DocumentNumber::class)->next($salesDocument->numbering_series ?: $salesDocument->type, $data['issue_date']);
                $salesDocument->issuer_snapshot = CompanyProfile::firstOrFail()->documentSnapshot();
                $salesDocument->update([...$data, 'document_series_id' => $issued['series']->id, 'number' => $issued['number'], 'status' => 'issued', 'issued_at' => now(), 'locked_at' => now()]);
                $this->accounting->syncSalesDocument($salesDocument->refresh(), $userId);
                $this->accounting->allocateCollectedPayments($salesDocument, $userId);
                if ($salesDocument->collect_before_invoice) {
                    $this->balances->refreshSalesDocument($salesDocument);
                }
                $bytes = app(DocumentPdf::class)->renderForArchiving($salesDocument->refresh());
                $hash = hash('sha256', $bytes);
                $path = 'issued-invoices/'.$salesDocument->id.'/'.$hash.'.pdf';
                if (! $disk->exists($path)) {
                    $createdArchive = $path;
                    if (! $disk->put($path, $bytes)) {
                        throw new \RuntimeException('The issued invoice PDF could not be archived.');
                    }
                }
                if (! hash_equals($hash, hash('sha256', $disk->get($path)))) {
                    throw new \RuntimeException('The issued invoice archive failed its integrity check.');
                }
                $salesDocument->forceFill(['archived_pdf_path' => $path, 'archived_pdf_hash' => $hash])->save();

                if ($salesDocument->type === 'invoice') {
                    $salesDocument->recurringServiceBilling?->update(['status' => 'issued', 'issued_by' => $userId, 'issued_at' => now()]);
                } elseif ($salesDocument->type === 'credit_note') {
                    $this->balances->refreshSalesDocument($original);
                    $salesDocument->sourceDocument?->recurringServiceBilling?->update(['status' => 'credited']);
                }
            });

        } catch (\Throwable $exception) {
            if ($createdArchive !== null) {
                try {
                    if (! SalesDocument::whereKey($salesDocument->id)->where('archived_pdf_path', $createdArchive)->exists()) {
                        $disk->delete($createdArchive);
                    }
                } catch (\Throwable $cleanupFailure) {
                    report($cleanupFailure); // Preserve evidence when reference status cannot be established.
                }
            }
            throw $exception;
        }

        return $salesDocument->refresh();
    }

    /** Borrador de rectificativa por el total de la factura; si ya existe, lo devuelve. */
    public function creditNoteDraft(SalesDocument $salesDocument, ?int $userId): SalesDocument
    {
        return DB::transaction(function () use ($salesDocument, $userId): SalesDocument {
            $salesDocument = SalesDocument::with('lines')->lockForUpdate()->findOrFail($salesDocument->id);
            $existing = $salesDocument->childDocuments()->where('type', 'credit_note')->oldest('id')->first();
            if ($existing) {
                return $existing;
            }
            $negative = fn ($value) => (string) BigDecimal::of((string) $value)->abs()->negated();
            $credit = SalesDocument::create([
                'type' => 'credit_note', 'source_document_id' => $salesDocument->id, 'person_id' => $salesDocument->person_id, 'installation_id' => $salesDocument->installation_id,
                'created_by' => $userId, 'number' => 'DRAFT-CN-'.Str::upper(Str::random(8)), 'status' => 'draft', 'issue_date' => now()->toDateString(),
                'billing_percentage' => $salesDocument->billing_percentage, 'billing_sequence' => $salesDocument->billing_sequence, 'billing_label' => $salesDocument->billing_label,
                'subtotal' => $negative($salesDocument->subtotal), 'discount_amount' => $negative($salesDocument->discount_amount), 'tax_amount' => $negative($salesDocument->tax_amount),
                'amount' => $negative($salesDocument->amount), 'customer_snapshot' => $salesDocument->customer_snapshot, 'notes' => __('Correction of invoice :number', ['number' => $salesDocument->number]),
            ]);
            if ($salesDocument->deductsAdvances()) {
                // Mixed signs: reverse each line exactly so the advance deductions stay deductions.
                $flip = fn ($value) => (string) BigDecimal::of((string) $value)->negated();
                LineHierarchy::link($credit->lines()->createMany($salesDocument->lines->map(fn ($line) => [...$line->only(['deducted_document_id', 'product_id', 'unit_id', 'position', 'depth', 'description', 'unit_price', 'discount_percent', 'tax_percent']), 'quantity' => $flip($line->quantity), 'subtotal' => $flip($line->subtotal), 'discount_amount' => $flip($line->discount_amount), 'tax_amount' => $flip($line->tax_amount), 'total' => $flip($line->total)])->all()));

                return $credit;
            }
            LineHierarchy::link($credit->lines()->createMany($salesDocument->lines->map(fn ($line) => [...$line->only(['product_id', 'unit_id', 'position', 'depth', 'description', 'unit_price', 'discount_percent', 'tax_percent']), 'quantity' => $negative($line->quantity), 'subtotal' => $negative($line->subtotal), 'discount_amount' => $negative($line->discount_amount), 'tax_amount' => $negative($line->tax_amount), 'total' => $negative($line->total)])->all()));

            return $credit;
        });
    }
}
