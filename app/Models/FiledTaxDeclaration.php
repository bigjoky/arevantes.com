<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** A declaration as filed with the AEAT. Append-only: corrections are new filings that point to the one they correct. */
class FiledTaxDeclaration extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['company_profile_id', 'model', 'fiscal_year', 'period', 'periodicity', 'filing_kind',
        'corrects_filing_id', 'receipt_number', 'csv', 'filed_on', 'design_version', 'design_source', 'boxes',
        'receipt_path', 'receipt_original_name', 'receipt_sha256', 'created_by', 'author_name', 'reason', 'tax_declaration_export_id'];

    protected function casts(): array
    {
        return ['boxes' => 'array', 'filed_on' => 'date', 'fiscal_year' => 'integer'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Filed tax declarations are append-only.'));
        static::deleting(fn () => throw new \LogicException('Filed tax declarations are append-only.'));
    }

    public function corrects(): BelongsTo
    {
        return $this->belongsTo(self::class, 'corrects_filing_id');
    }

    public function correctedBy(): HasOne
    {
        return $this->hasOne(self::class, 'corrects_filing_id');
    }

    /** The Arevantes file the filing was imported from, if any. */
    public function export(): BelongsTo
    {
        return $this->belongsTo(TaxDeclarationExport::class, 'tax_declaration_export_id');
    }

    /** Declared-party records of a filed 347; other models have none. */
    public function records(): HasMany
    {
        return $this->hasMany(Filed347Record::class);
    }
}
