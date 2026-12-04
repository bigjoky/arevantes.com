<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CommercialAgreement extends Model
{
    protected $fillable = ['commercial_user_id', 'scope', 'created_by'];

    public function versions(): HasMany
    {
        return $this->hasMany(CommercialAgreementVersion::class, 'agreement_id');
    }
}
