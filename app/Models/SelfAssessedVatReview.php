<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Append-only review of self-assessed VAT on an expense; a new review supersedes, never overwrites. */
class SelfAssessedVatReview extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['expense_id', 'operation_kind', 'investment', 'legal_basis', 'supplier_vat_number',
        'invoice_mention_confirmed', 'tax_rate', 'taxable_base', 'output_vat', 'deductible_vat', 'accrual_year',
        'accrual_quarter', 'deduction_year', 'deduction_quarter', 'evidence_fingerprint', 'evidence_snapshot',
        'design_version', 'created_by', 'author_name', 'source_reference', 'reason'];

    protected function casts(): array
    {
        return ['investment' => 'boolean', 'invoice_mention_confirmed' => 'boolean', 'tax_rate' => 'decimal:2',
            'taxable_base' => 'decimal:2', 'output_vat' => 'decimal:2', 'deductible_vat' => 'decimal:2',
            'accrual_year' => 'integer', 'accrual_quarter' => 'integer', 'deduction_year' => 'integer',
            'deduction_quarter' => 'integer', 'evidence_snapshot' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Self-assessed VAT reviews are append-only.'));
        static::deleting(fn () => throw new \LogicException('Self-assessed VAT reviews are append-only.'));
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }
}
