<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;

/** A filing file generated from a confirmed draft. Append-only; generating a file never files it. */
class TaxDeclarationExport extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['tax_declaration_draft_id', 'file_name', 'path', 'sha256', 'bytes', 'created_by', 'author_name'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Declaration exports are append-only.'));
        static::deleting(fn () => throw new \LogicException('Declaration exports are append-only.'));
    }

    public function draft(): BelongsTo
    {
        return $this->belongsTo(TaxDeclarationDraft::class, 'tax_declaration_draft_id');
    }

    /** The filing recorded from this file, if any. */
    public function filing(): HasOne
    {
        return $this->hasOne(FiledTaxDeclaration::class, 'tax_declaration_export_id');
    }

    /** The stored file, byte for byte. */
    public function contents(): string
    {
        return (string) Storage::disk(config('filesystems.private'))->get($this->path);
    }
}
