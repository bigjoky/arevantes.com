<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class IssuedFiscalEventVersion extends Model
{
    protected $guarded = [];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Fiscal event evidence versions are append-only.'));
        static::deleting(fn () => throw new LogicException('Fiscal event evidence versions are retained permanently.'));
    }

    protected function casts(): array
    {
        return [
            'evidence_date' => 'date:Y-m-d',
            'evidence_confirmed' => 'boolean',
            'source_references' => 'array',
            'details' => 'array',
            'evidence_snapshot' => 'array',
        ];
    }

    public function eventCase(): BelongsTo
    {
        return $this->belongsTo(IssuedFiscalEventCase::class, 'case_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'authored_by');
    }

    public function links(): HasMany
    {
        return $this->hasMany(IssuedFiscalEventLink::class, 'version_id')->orderBy('id');
    }
}
