<?php

namespace App\Models;

use App\Services\Accounting\GroupingAccounts;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LedgerAccount extends Model
{
    protected $fillable = ['code', 'name', 'type', 'parent_code', 'level', 'is_postable', 'is_active', 'source', 'source_version', 'financial_category_id'];

    protected static function booted(): void
    {
        static::creating(function (self $account) {
            $account->parent_code ??= GroupingAccounts::parentOf((string) $account->code);
        });
        // The parent of a new account becomes a grouping account; it takes postings again without children.
        static::created(function (self $account) {
            if ($parent = $account->parent_code ? self::where('code', $account->parent_code)->first() : null) {
                app(GroupingAccounts::class)->close($parent);
            }
        });
        static::deleted(function (self $account) {
            if (strlen((string) $account->parent_code) >= 3 && ! GroupingAccounts::groups($account->parent_code)) {
                self::where('code', $account->parent_code)->update(['is_postable' => true]);
            }
        });
    }

    protected function casts(): array
    {
        return ['is_postable' => 'boolean', 'is_active' => 'boolean'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    public function financialCategory(): BelongsTo
    {
        return $this->belongsTo(FinancialCategory::class);
    }
}
