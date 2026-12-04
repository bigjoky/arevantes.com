<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class IssuedFiscalEventCase extends Model
{
    public const TYPES = ['advance', 'rectification'];

    protected $guarded = [];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Fiscal event case identity is immutable.'));
        static::deleting(fn () => throw new LogicException('Fiscal event cases are retained permanently.'));
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(IssuedFiscalEventVersion::class, 'case_id')->orderByDesc('version');
    }
}
