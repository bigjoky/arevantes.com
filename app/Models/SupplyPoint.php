<?php

namespace App\Models;

use App\Support\SupplyPointCode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Punto de suministro eléctrico de un cliente. El CUPS identifica el punto, no a la persona. */
class SupplyPoint extends Model
{
    public const TARIFFS = ['2.0TD', '3.0TD', '3.0TDVE', '6.1TD', '6.1TDVE', '6.2TD', '6.3TD', '6.4TD'];

    public const PHASES = ['single_phase', 'three_phase'];

    /** Un CUPS o una potencia no prueban las fases: hace falta un documento técnico o una visita. */
    public const PHASE_SOURCES = ['cie', 'distributor', 'technical_visit'];

    public const DATA_SOURCES = ['invoice', 'distributor', 'customer'];

    protected $fillable = [
        'person_id', 'installation_id', 'created_by', 'updated_by', 'name', 'cups', 'address', 'postal_code', 'city',
        'distributor', 'retailer', 'access_tariff', 'contracted_power_kw', 'data_source', 'data_verified_on',
        'electrical_phase', 'phase_source', 'phase_verified_on', 'has_self_consumption', 'holder_from', 'holder_until', 'notes',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $point): void {
            $point->cups = SupplyPointCode::normalize($point->cups);
            $point->cups_key = $point->cups === null ? null : substr($point->cups, 0, 20);
        });
    }

    /** Periodos de potencia de la tarifa de acceso: dos en 2.0TD y seis en el resto. */
    public static function powerPeriods(?string $tariff): array
    {
        return $tariff === null || $tariff === '2.0TD' ? ['P1', 'P2'] : ['P1', 'P2', 'P3', 'P4', 'P5', 'P6'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'person_id')->withTrashed();
    }

    public function installation(): BelongsTo
    {
        return $this->belongsTo(Installation::class);
    }

    public function opportunities(): BelongsToMany
    {
        return $this->belongsToMany(Opportunity::class)->withTimestamps();
    }

    public function consumptions(): HasMany
    {
        return $this->hasMany(SupplyPointConsumption::class)->orderByDesc('ends_on');
    }

    public function imports(): HasMany
    {
        return $this->hasMany(SupplyPointImport::class)->latest('id');
    }

    public function studies(): HasMany
    {
        return $this->hasMany(EnergyStudy::class)->latest('id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(SupplyPointDocument::class)->latest('id');
    }

    protected function casts(): array
    {
        return [
            'contracted_power_kw' => 'array',
            'has_self_consumption' => 'boolean',
            'data_verified_on' => 'date',
            'phase_verified_on' => 'date',
            'holder_from' => 'date',
            'holder_until' => 'date',
        ];
    }
}
