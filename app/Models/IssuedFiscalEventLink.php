<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class IssuedFiscalEventLink extends Model
{
    protected $guarded = [];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Fiscal event evidence links are append-only.'));
        static::deleting(fn () => throw new LogicException('Fiscal event evidence links are retained permanently.'));
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(IssuedFiscalEventVersion::class, 'version_id');
    }

    public function salesDocument(): BelongsTo
    {
        return $this->belongsTo(SalesDocument::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(SalesDocumentPayment::class, 'sales_document_payment_id')->withoutGlobalScope('active_customer_payment');
    }

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(SalesDocumentLine::class, 'sales_document_line_id');
    }

    public function delivery(): BelongsTo
    {
        return $this->belongsTo(DocumentDelivery::class, 'document_delivery_id');
    }
}
