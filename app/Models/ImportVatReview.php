<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Append-only review of import VAT taken from a customs declaration; a new review supersedes, never overwrites. */
class ImportVatReview extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['expense_id', 'customs_reference', 'customs_date', 'investment', 'taxable_base', 'import_vat',
        'deductible_vat', 'deduction_year', 'deduction_quarter', 'customs_document_confirmed', 'evidence_fingerprint',
        'evidence_snapshot', 'design_version', 'created_by', 'author_name', 'source_reference', 'reason'];

    protected function casts(): array
    {
        return ['customs_date' => 'date', 'investment' => 'boolean', 'customs_document_confirmed' => 'boolean',
            'taxable_base' => 'decimal:2', 'import_vat' => 'decimal:2', 'deductible_vat' => 'decimal:2',
            'deduction_year' => 'integer', 'deduction_quarter' => 'integer', 'evidence_snapshot' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Import VAT reviews are append-only.'));
        static::deleting(fn () => throw new \LogicException('Import VAT reviews are append-only.'));
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }
}
