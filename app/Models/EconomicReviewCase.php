<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EconomicReviewCase extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['has_commission' => 'boolean', 'opened_at' => 'datetime', 'resolved_at' => 'datetime', 'closed_at' => 'datetime', 'approval_snapshot' => 'array', 'closure_snapshot' => 'array', 'version' => 'integer'];
    }

    public function movements()
    {
        return $this->belongsToMany(EconomicReview::class, 'economic_review_case_movements', 'case_id', 'economic_review_id')->withPivot('opening_snapshot');
    }

    public function responsible()
    {
        return $this->belongsTo(User::class, 'responsible_id');
    }

    public function proposals()
    {
        return $this->hasMany(EconomicReviewCaseProposal::class, 'case_id');
    }

    public function evidence()
    {
        return $this->hasMany(EconomicReviewCaseEvidence::class, 'case_id');
    }
}
