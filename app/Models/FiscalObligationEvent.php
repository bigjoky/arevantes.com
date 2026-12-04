<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Append-only audit trail of a fiscal obligation. */
class FiscalObligationEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['fiscal_obligation_id', 'event', 'payload', 'user_id', 'author_name'];

    protected function casts(): array
    {
        return ['payload' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Fiscal obligation events are append-only.'));
        static::deleting(fn () => throw new \LogicException('Fiscal obligation events are append-only.'));
    }
}
