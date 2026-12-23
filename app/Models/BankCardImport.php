<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BankCardImport extends Model
{
    protected $fillable = ['bank_financial_product_id', 'imported_by', 'filename', 'file_hash', 'created_movements', 'duplicate_movements', 'rolled_back_by', 'rolled_back_at', 'rollback_reason'];

    protected function casts(): array
    {
        return ['rolled_back_at' => 'datetime'];
    }

    public function card(): BelongsTo
    {
        return $this->belongsTo(BankFinancialProduct::class, 'bank_financial_product_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(BankCardMovement::class);
    }
}
