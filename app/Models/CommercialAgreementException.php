<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CommercialAgreementException extends Model
{
    protected $fillable = ['agreement_version_id', 'scope_type', 'scope_id', 'priority', 'effective_from', 'effective_until', 'conditions', 'status', 'revision', 'reason', 'created_by', 'approved_by', 'approved_at'];

    protected static function booted(): void
    {
        static::updating(function (self $exception): void {
            if ($exception->getOriginal('status') === 'approved' && $exception->isDirty()) {
                throw ValidationException::withMessages(['exception' => __('Una excepción aprobada es inmutable.')]);
            }
        });
        static::deleting(function (self $exception): void {
            if ($exception->status === 'approved') {
                throw ValidationException::withMessages(['exception' => __('Una excepción aprobada es inmutable.')]);
            }
        });
    }

    protected function casts(): array
    {
        return ['conditions' => 'array', 'revision' => 'integer', 'effective_from' => 'date', 'effective_until' => 'date', 'approved_at' => 'immutable_datetime'];
    }
}
