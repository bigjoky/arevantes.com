<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FiscalObligationLink extends Model
{
    protected $fillable = ['fiscal_obligation_id', 'target_type', 'tax_return_id', 'financial_forecast_item_id', 'status',
        'created_by', 'author_name', 'reason', 'released_at', 'released_by', 'release_reason'];

    protected function casts(): array
    {
        return ['released_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new \LogicException('Fiscal obligation links are released, never deleted.'));
        // The only permitted change is releasing an active link.
        static::updating(function (self $link) {
            $allowed = ['status', 'released_at', 'released_by', 'release_reason', 'updated_at'];
            if ($link->getOriginal('status') !== 'active' || $link->status !== 'released' || array_diff(array_keys($link->getDirty()), $allowed) !== []) {
                throw new \LogicException('Fiscal obligation links can only be released.');
            }
        });
    }

    public function obligation(): BelongsTo
    {
        return $this->belongsTo(FiscalObligation::class, 'fiscal_obligation_id');
    }

    public function taxReturn(): BelongsTo
    {
        return $this->belongsTo(TaxReturn::class);
    }

    public function forecastItem(): BelongsTo
    {
        return $this->belongsTo(FinancialForecastItem::class, 'financial_forecast_item_id');
    }
}
