<?php

namespace App\Models;

use App\Casts\PreciseInstant;
use App\Models\Concerns\HasPreciseInstants;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Opportunity extends Model
{
    use HasPreciseInstants;
    use SoftDeletes;

    protected $fillable = [
        'person_id',
        'installation_id',
        'owner_user_id',
        'created_by',
        'updated_by',
        'parent_opportunity_id',
        'code',
        'title',
        'commercial_kind',
        'recurrence_interval',
        'renewal_due_on',
        'stage',
        'probability',
        'commercial_score',
        'first_response_due_at',
        'first_responded_at',
        'first_response_sla_alerted_at',
        'first_response_sla_escalated_at',
        'estimated_value',
        'expected_close_on',
        'source',
        'source_detail',
        'lost_reason',
        'lost_reason_detail',
        'notes',
    ];

    public ?string $stageChangeReason = null;

    public ?int $stageChangeActorId = null;

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'person_id')->withTrashed();
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class);
    }

    public function supplyPoints(): BelongsToMany
    {
        return $this->belongsToMany(SupplyPoint::class)->withTimestamps();
    }

    public function installation(): BelongsTo
    {
        return $this->belongsTo(Installation::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function parentOpportunity(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_opportunity_id')->withTrashed();
    }

    public function followUpOpportunities(): HasMany
    {
        return $this->hasMany(self::class, 'parent_opportunity_id');
    }

    public function quote(): HasOne
    {
        return $this->hasOne(Quote::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(CrmActivity::class);
    }

    public function nextActivity(): HasOne
    {
        return $this->hasOne(CrmActivity::class)
            ->ofMany(
                ['due_at' => 'min', 'id' => 'min'],
                fn ($query) => $query
                    ->whereNotNull('due_at')
                    ->whereIn('status', ['pending', 'in_progress']),
            );
    }

    public function stageHistory(): HasMany
    {
        return $this->hasMany(OpportunityStageHistory::class)->latest('changed_at');
    }

    public function events(): HasMany
    {
        return $this->hasMany(OpportunityEvent::class)->latest('occurred_at');
    }

    public function engineeringDossiers(): HasMany
    {
        return $this->hasMany(EngineeringDossier::class);
    }

    protected function casts(): array
    {
        return [
            'created_at' => PreciseInstant::class,
            'probability' => 'integer',
            'commercial_score' => 'integer',
            'first_response_due_at' => PreciseInstant::class.':latest',
            'first_responded_at' => PreciseInstant::class,
            'first_response_sla_alerted_at' => PreciseInstant::class,
            'first_response_sla_escalated_at' => PreciseInstant::class,
            'estimated_value' => 'decimal:2',
            'expected_close_on' => 'date',
            'renewal_due_on' => 'date',
        ];
    }
}
