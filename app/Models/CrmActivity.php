<?php

namespace App\Models;

use App\Casts\PreciseInstant;
use App\Models\Concerns\HasPreciseInstants;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class CrmActivity extends Model
{
    use HasPreciseInstants;
    use SoftDeletes;

    protected $touches = ['workOrder'];

    protected $fillable = ['vehicle_id', 'vehicle_required', 'required_for_closure', 'planning_scenario_request_id', 'installation_id', 'work_order_id', 'person_id', 'opportunity_id', 'assigned_user_id', 'created_by', 'type', 'title', 'notes', 'priority', 'status', 'blocked_reason', 'starts_at', 'due_at', 'completed_at', 'completed_by', 'completion_notes'];

    protected function casts(): array
    {
        return ['vehicle_required' => 'boolean', 'required_for_closure' => 'boolean', 'starts_at' => PreciseInstant::class, 'due_at' => PreciseInstant::class.':latest', 'completed_at' => PreciseInstant::class];
    }

    /** Occupies someone's time: visits and meetings with a date, and anything with a start and an end. */
    public function scopeOnCalendar(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query
            ->where(fn (Builder $query) => $query->whereNotNull('starts_at')->whereNotNull('due_at'))
            ->orWhere(fn (Builder $query) => $query->whereIn('type', ['visit', 'meeting'])
                ->where(fn (Builder $query) => $query->whereNotNull('starts_at')->orWhereNotNull('due_at'))));
    }

    /** The exact opposite, so an activity is either on the calendar or in the task list, never in both. */
    public function scopeOffCalendar(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query
            ->where(fn (Builder $query) => $query->whereNull('starts_at')->whereNull('due_at'))
            ->orWhere(fn (Builder $query) => $query->whereNotIn('type', ['visit', 'meeting'])
                ->where(fn (Builder $query) => $query->whereNull('starts_at')->orWhereNull('due_at'))));
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(OperationalVehicle::class, 'vehicle_id');
    }

    public function vehicleHistory(): HasMany
    {
        return $this->hasMany(OperationalVehicleAssignmentHistory::class, 'crm_activity_id')->latest('id');
    }

    public function installation(): BelongsTo
    {
        return $this->belongsTo(Installation::class);
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class)->withTrashed();
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class)->withTrashed();
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }
}
