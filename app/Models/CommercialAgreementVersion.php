<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class CommercialAgreementVersion extends Model
{
    protected $fillable = ['agreement_id', 'version', 'revision', 'status', 'effective_from', 'effective_until', 'conditions', 'reason', 'notes', 'created_by', 'approved_by', 'approved_at'];

    protected static function booted(): void
    {
        static::updating(function (self $version): void {
            if ($version->getOriginal('status') === 'approved' && $version->isDirty()) {
                throw ValidationException::withMessages(['version' => __('Una versión aprobada es inmutable.')]);
            }
        });
        static::deleting(function (self $version): void {
            if ($version->status === 'approved') {
                throw ValidationException::withMessages(['version' => __('Una versión aprobada no se puede eliminar.')]);
            }
        });
    }

    protected function casts(): array
    {
        return ['conditions' => 'array', 'revision' => 'integer', 'effective_from' => 'date', 'effective_until' => 'date', 'approved_at' => 'immutable_datetime'];
    }

    public function agreement(): BelongsTo
    {
        return $this->belongsTo(CommercialAgreement::class, 'agreement_id');
    }
}
