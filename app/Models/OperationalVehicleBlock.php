<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OperationalVehicleBlock extends Model
{
    protected $fillable = ['vehicle_id', 'starts_at_utc', 'ends_at_utc', 'reason', 'created_by', 'cancelled_at_utc', 'cancelled_by', 'cancellation_reason', 'reserved_by'];

    protected function casts(): array
    {
        return ['starts_at_utc' => 'immutable_datetime', 'ends_at_utc' => 'immutable_datetime', 'cancelled_at_utc' => 'immutable_datetime'];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(OperationalVehicle::class, 'vehicle_id');
    }

    /** Titular de una reserva hecha desde la app; null en los bloqueos de la oficina. */
    public function holder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reserved_by');
    }
}
