<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IssuedFiscalReview extends Model
{
    protected $guarded = [];

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    protected function casts(): array
    {
        return ['accrued_on' => 'date:Y-m-d', 'evidence_snapshot' => 'array'];
    }
}
