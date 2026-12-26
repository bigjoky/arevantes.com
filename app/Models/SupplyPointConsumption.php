<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Energía tomada de la red entre dos fechas, ambas incluidas. */
class SupplyPointConsumption extends Model
{
    public const SOURCES = ['invoice', 'distributor', 'customer'];

    protected $fillable = ['created_by', 'starts_on', 'ends_on', 'kwh', 'source'];

    public function supplyPoint(): BelongsTo
    {
        return $this->belongsTo(SupplyPoint::class);
    }

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'kwh' => 'decimal:3'];
    }
}
