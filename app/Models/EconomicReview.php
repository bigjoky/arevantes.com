<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EconomicReview extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['commission_details' => 'array', 'commercial_user_id' => 'integer', 'review_evidence' => 'array', 'effective_date' => 'date:Y-m-d', 'amount' => 'decimal:2', 'needs_correction' => 'boolean'];
    }

    public function installation()
    {
        return $this->belongsTo(Installation::class);
    }
}
