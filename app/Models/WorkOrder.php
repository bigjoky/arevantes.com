<?php

namespace App\Models;

use App\Casts\PreciseInstant;
use App\Models\Concerns\HasPreciseInstants;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class WorkOrder extends Model
{
    use HasPreciseInstants;

    protected $fillable = ['vehicle_id', 'vehicle_required', 'installation_id', 'work_order_template_id', 'assigned_user_id', 'created_by', 'number', 'title', 'kind', 'status', 'estimated_duration_minutes', 'required_skills', 'required_evidence', 'handover_documents', 'service_zone', 'allowed_transitions_snapshot', 'scheduled_start', 'scheduled_end', 'instructions', 'completion_notes', 'signed_by_name', 'signature_path', 'signed_at', 'completed_at'];

    protected function casts(): array
    {
        return ['vehicle_required' => 'boolean', 'required_skills' => 'array', 'required_evidence' => 'array', 'handover_documents' => 'array', 'allowed_transitions_snapshot' => 'array', 'scheduled_start' => PreciseInstant::class, 'scheduled_end' => PreciseInstant::class.':latest', 'signed_at' => PreciseInstant::class, 'completed_at' => PreciseInstant::class];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(OperationalVehicle::class, 'vehicle_id');
    }

    public function vehicleHistory(): HasMany
    {
        return $this->hasMany(OperationalVehicleAssignmentHistory::class, 'work_order_id')->latest('id');
    }

    /** A finished or cancelled order is a record: its evidence cannot be rewritten afterwards. */
    public function assertOpen(): void
    {
        abort_if(in_array($this->status, ['completed', 'cancelled'], true), 422, __('This work order is closed and can no longer be changed.'));
    }

    public function installation(): BelongsTo
    {
        return $this->belongsTo(Installation::class);
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    /** Everyone with a function here: the person in charge, if any is recorded for them, and the rest of the team. */
    public function crew(): HasMany
    {
        return $this->hasMany(WorkOrderCrewMember::class)->orderBy('id');
    }

    /** @return array<int, int> Those who go with the person in charge. */
    public function companions(): array
    {
        return $this->crew->pluck('user_id')->reject(fn ($id) => $id === $this->assigned_user_id)->values()->all();
    }

    /** @return array<int, int> Everyone who goes, the person in charge first. */
    public function people(): array
    {
        return [...($this->assigned_user_id ? [$this->assigned_user_id] : []), ...$this->companions()];
    }

    /** Orders someone goes to, whether in charge or as part of the team. */
    public function scopeInvolving(Builder $query, int|array $userIds): Builder
    {
        $ids = (array) $userIds;

        return $query->where(fn (Builder $q) => $q->whereIn($this->getTable().'.assigned_user_id', $ids)
            ->orWhereExists(fn ($s) => $s->selectRaw('1')->from('work_order_crew')->whereColumn('work_order_crew.work_order_id', $this->getTable().'.id')->whereIn('work_order_crew.user_id', $ids)));
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(WorkOrderTemplate::class, 'work_order_template_id');
    }

    public function timeEntries(): HasMany
    {
        return $this->hasMany(TimeEntry::class)->orderByDesc('started_at');
    }

    public function checklistItems(): HasMany
    {
        return $this->hasMany(WorkOrderChecklistItem::class)->orderBy('position');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(WorkOrderAttachment::class)->latest();
    }

    public function activities(): HasMany
    {
        return $this->hasMany(CrmActivity::class);
    }

    public function stockReservations(): HasMany
    {
        return $this->hasMany(StockReservation::class);
    }

    public function purchaseDocuments(): HasMany
    {
        return $this->hasMany(PurchaseDocument::class);
    }

    public function visits(): HasMany
    {
        return $this->hasMany(WorkOrderVisit::class)->latest('arrived_at');
    }

    public function reschedules(): HasMany
    {
        return $this->hasMany(WorkOrderReschedule::class)->latest();
    }

    public function assetEvents(): HasMany
    {
        return $this->hasMany(AssetEvent::class);
    }

    public function serviceTicket(): HasOne
    {
        return $this->hasOne(ServiceTicket::class);
    }
}
