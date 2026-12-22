<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanyItemEvent extends Model
{
    protected $fillable = ['company_item_id', 'type', 'quantity', 'holder_id', 'occurred_on', 'notes', 'created_by'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'occurred_on' => 'date:Y-m-d'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(CompanyItem::class, 'company_item_id');
    }

    public function holder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'holder_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
