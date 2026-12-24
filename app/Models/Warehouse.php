<?php

namespace App\Models;

use App\Services\Holidays\TownLookup;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Almacén o furgoneta (kind). Solo las furgonetas tienen responsable y vehículo. */
class Warehouse extends Model
{
    public const KINDS = ['warehouse', 'van'];

    protected $fillable = ['code', 'name', 'address', 'postal_code', 'city', 'is_usable', 'is_default', 'is_active', 'kind', 'responsible_user_id', 'operational_vehicle_id'];

    protected $attributes = ['kind' => 'warehouse'];

    /** The town of the address decides the local holidays of whoever works here. */
    protected static function booted(): void
    {
        static::saving(function (Warehouse $warehouse): void {
            if ($warehouse->isDirty(['city', 'postal_code'])) {
                $warehouse->municipality_code = app(TownLookup::class)->code($warehouse->city, $warehouse->postal_code);
            }
        });
    }

    protected function casts(): array
    {
        return ['is_usable' => 'boolean', 'is_default' => 'boolean', 'is_active' => 'boolean'];
    }

    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_user_id');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(OperationalVehicle::class, 'operational_vehicle_id');
    }

    public function isVanOf(User $user): bool
    {
        return $this->kind === 'van' && $this->responsible_user_id === $user->id;
    }
}
