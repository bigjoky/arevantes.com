<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EconomicReviewCaseEvidence extends Model
{
    protected $table = 'economic_review_case_evidence';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['document_snapshot' => 'array'];
    }
}
