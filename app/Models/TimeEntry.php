<?php

namespace App\Models;

use App\Casts\PreciseInstant;
use App\Models\Concerns\BelongsToWorker;
use App\Models\Concerns\HasPreciseInstants;
use App\Support\Time\BusinessTime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class TimeEntry extends Model
{
    use BelongsToWorker, HasPreciseInstants;

    protected $touches = ['workOrder'];

    protected $appends = ['cost'];

    protected $fillable = ['client_uuid', 'work_order_id', 'user_id', 'person_id', 'external_worker_id', 'created_by', 'started_at', 'ended_at', 'duration_minutes', 'hourly_cost', 'travel_km', 'mileage_rate', 'cost_by_invoice', 'notes'];

    protected function casts(): array
    {
        return ['started_at' => PreciseInstant::class, 'ended_at' => PreciseInstant::class, 'hourly_cost' => 'decimal:2', 'travel_km' => 'decimal:2', 'mileage_rate' => 'decimal:3', 'cost_by_invoice' => 'boolean'];
    }

    public function assertUnambiguousStart(): void
    {
        if (! $this->getRawOriginal('started_at_utc') && count(BusinessTime::candidates((string) $this->getRawOriginal('started_at'))) !== 1) {
            throw ValidationException::withMessages(['started_at' => 'El inicio histórico no identifica un instante único. Revisa la hora con su desplazamiento antes de calcular la duración.']);
        }
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    /** The last hours of someone without an account: what they cost then is proposed again. */
    public static function lastOf(string $key): ?self
    {
        [$kind, $id] = explode(':', $key);

        return static::query()->where(self::COLUMNS[$kind], (int) $id)->latest('id')->first();
    }

    public function getCostAttribute(): float
    {
        return round((($this->duration_minutes ?? 0) / 60) * (float) $this->hourly_cost + (float) $this->travel_km * (float) $this->mileage_rate, 2);
    }
}
