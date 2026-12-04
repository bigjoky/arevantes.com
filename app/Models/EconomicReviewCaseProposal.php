<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EconomicReviewCaseProposal extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['affected_documents' => 'array', 'amount' => 'decimal:2'];
    }
}
