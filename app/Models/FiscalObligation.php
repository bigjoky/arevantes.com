<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FiscalObligation extends Model
{
    protected $fillable = ['company_profile_id', 'model', 'fiscal_year', 'period', 'periodicity', 'filing_deadline_id',
        'applicability', 'census_version_id', 'status', 'created_by', 'author_name', 'reason'];

    protected function casts(): array
    {
        return ['fiscal_year' => 'integer'];
    }

    public function filingDeadline(): BelongsTo
    {
        return $this->belongsTo(FiscalCalendarDeadline::class, 'filing_deadline_id');
    }

    public function links(): HasMany
    {
        return $this->hasMany(FiscalObligationLink::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(FiscalObligationEvent::class);
    }
}
