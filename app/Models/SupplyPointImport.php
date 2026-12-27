<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Curva horaria leída de un fichero. Sus días y consumos se borran juntos, nunca por separado. */
class SupplyPointImport extends Model
{
    protected $fillable = [
        'created_by', 'original_name', 'file_hash', 'source_unit', 'starts_on', 'ends_on', 'days', 'kwh',
        'export_kwh', 'self_consumption_kwh', 'generation_kwh', 'estimated_hours', 'quality',
    ];

    public function supplyPoint(): BelongsTo
    {
        return $this->belongsTo(SupplyPoint::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function consumptions(): HasMany
    {
        return $this->hasMany(SupplyPointConsumption::class, 'import_id');
    }

    protected function casts(): array
    {
        return [
            'starts_on' => 'date', 'ends_on' => 'date', 'days' => 'integer', 'estimated_hours' => 'integer', 'quality' => 'array',
            'kwh' => 'decimal:3', 'export_kwh' => 'decimal:3', 'self_consumption_kwh' => 'decimal:3', 'generation_kwh' => 'decimal:3',
        ];
    }
}
