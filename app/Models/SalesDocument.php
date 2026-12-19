<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphOne;

class SalesDocument extends Model
{
    protected static function booted(): void
    {
        static::saving(function (self $document) {
            // The site (and its cadastral reference) is frozen once the document is locked.
            if ($document->getOriginal('locked_at') === null) {
                $document->refreshSiteSnapshot();
            }
        });

        static::creating(function (self $document) {
            if ($document->source_document_id) {
                $parent = self::find($document->source_document_id);
                if ($parent) {
                    $document->accounting_overrides ??= $parent->accounting_overrides;
                    $document->accounting_category_id ??= $parent->accounting_category_id;
                }
            }
        });
    }

    protected $hidden = ['creation_key', 'creation_fingerprint', 'issuer_snapshot', 'archived_pdf_path', 'archived_pdf_hash'];

    public function issuerIdentity(): array
    {
        return $this->issuer_snapshot ?? CompanyProfile::first()?->documentSnapshot() ?? config('company');
    }

    protected $fillable = ['accounting_overrides', 'accounting_category_id', 'type', 'invoice_kind', 'numbering_series', 'quote_id', 'source_document_id', 'person_id', 'installation_id', 'document_series_id', 'created_by', 'number', 'status', 'fulfillment_status', 'billing_status', 'issue_date', 'due_date', 'billing_percentage', 'billing_sequence', 'billing_label', 'collect_before_invoice', 'is_acceptance_invoice', 'issued_at', 'locked_at', 'subtotal', 'discount_amount', 'tax_amount', 'amount', 'paid_amount', 'customer_snapshot', 'site_snapshot', 'notes'];

    protected function casts(): array
    {
        return ['accounting_overrides' => 'array', 'issuer_snapshot' => 'array', 'issue_date' => 'date:Y-m-d', 'due_date' => 'date:Y-m-d', 'billing_percentage' => 'decimal:2', 'collect_before_invoice' => 'boolean', 'is_acceptance_invoice' => 'boolean', 'issued_at' => 'datetime', 'locked_at' => 'datetime', 'subtotal' => 'decimal:2', 'discount_amount' => 'decimal:2', 'tax_amount' => 'decimal:2', 'amount' => 'decimal:2', 'paid_amount' => 'decimal:2', 'customer_snapshot' => 'array', 'site_snapshot' => 'array'];
    }

    /**
     * Credit notes mirror the site of the invoice they correct; other documents
     * take it from their installation while they remain editable.
     */
    public function refreshSiteSnapshot(): void
    {
        if ($this->type === 'credit_note' && $this->source_document_id) {
            $source = self::query()->whereKey($this->source_document_id)->first(['id', 'site_snapshot', 'installation_id']);
            if ($source?->site_snapshot) {
                $this->site_snapshot = $source->site_snapshot;

                return;
            }
        }
        if ($this->installation_id) {
            $installation = Installation::query()->find($this->installation_id);
            $this->site_snapshot = $installation?->siteSnapshot();
        } elseif ($this->isDirty('installation_id')) {
            $this->site_snapshot = null;
        }
    }

    /** Site data to print: frozen when locked, live while the document is a draft. */
    public function siteDetails(): array
    {
        if (! $this->locked_at && $this->installation_id && $this->type !== 'credit_note') {
            return Installation::query()->find($this->installation_id)?->siteSnapshot() ?? [];
        }

        return $this->site_snapshot ?? [];
    }

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'person_id')->withTrashed();
    }

    public function installation(): BelongsTo
    {
        return $this->belongsTo(Installation::class);
    }

    public function sourceDocument(): BelongsTo
    {
        return $this->belongsTo(self::class, 'source_document_id');
    }

    public function childDocuments(): HasMany
    {
        return $this->hasMany(self::class, 'source_document_id');
    }

    public function stockReservations(): HasMany
    {
        return $this->hasMany(StockReservation::class);
    }

    public function purchaseDocuments(): HasMany
    {
        return $this->hasMany(PurchaseDocument::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(SalesDocumentLine::class)->orderBy('position');
    }

    /** True for a complete final invoice that deducts previously invoiced advances. */
    public function deductsAdvances(): bool
    {
        return $this->relationLoaded('lines')
            ? $this->lines->contains(fn ($line) => $line->deducted_document_id !== null)
            : $this->lines()->whereNotNull('deducted_document_id')->exists();
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SalesDocumentPayment::class)->orderByDesc('paid_at')->orderByDesc('id');
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(DocumentDelivery::class)->latest();
    }

    public function accountingEntry(): MorphOne
    {
        return $this->morphOne(JournalEntry::class, 'source')->where('event', 'document');
    }

    public function collectionAction(): HasOne
    {
        return $this->hasOne(CollectionAction::class);
    }

    public function recurringServiceBilling(): HasOne
    {
        return $this->hasOne(RecurringServiceBilling::class);
    }

    public function accountingCategory(): BelongsTo
    {
        return $this->belongsTo(FinancialCategory::class, 'accounting_category_id');
    }
}
