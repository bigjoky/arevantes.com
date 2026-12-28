<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Estudio de ahorro con sus hipótesis y su resultado. No se edita: otra hipótesis es otro estudio. */
class EnergyStudy extends Model
{
    protected $fillable = [
        'supply_point_id', 'solar_profile_id', 'engineering_dossier_id', 'quote_id', 'created_by',
        'method_version', 'inputs', 'results', 'data_fingerprint', 'review_text',
    ];

    public function supplyPoint(): BelongsTo
    {
        return $this->belongsTo(SupplyPoint::class);
    }

    public function dossier(): BelongsTo
    {
        return $this->belongsTo(EngineeringDossier::class, 'engineering_dossier_id');
    }

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Si ingeniería cambió el cálculo en el expediente, lo aprobado ya no es este estudio. */
    public function isApproved(): bool
    {
        return $this->dossier !== null
            && in_array($this->dossier->status, ['approved', 'handed_over'], true)
            && $this->review_text !== null
            && str_contains((string) $this->dossier->calculations, $this->review_text);
    }

    protected function casts(): array
    {
        return ['inputs' => 'array', 'results' => 'array', 'method_version' => 'integer'];
    }
}
