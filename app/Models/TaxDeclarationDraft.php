<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One version of a declaration draft. Append-only: every change is a new version. */
class TaxDeclarationDraft extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['company_profile_id', 'model', 'fiscal_year', 'period', 'filing_kind', 'corrected_receipt_number',
        'version', 'status', 'layout_version', 'layout_sha256', 'content', 'proposal_fingerprint', 'checks', 'created_by',
        'author_name', 'reason'];

    protected function casts(): array
    {
        return ['content' => 'array', 'checks' => 'array', 'fiscal_year' => 'integer', 'version' => 'integer'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Declaration drafts are append-only.'));
        static::deleting(fn () => throw new \LogicException('Declaration drafts are append-only.'));
    }

    public function exports(): HasMany
    {
        return $this->hasMany(TaxDeclarationExport::class);
    }
}
