<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MunicipalProcedure extends Model
{
    public const STATUSES = ['draft', 'ready', 'submitted', 'requirement', 'granted', 'denied', 'archived'];

    protected $fillable = [
        'installation_id', 'municipality', 'type', 'status', 'data', 'registry_number',
        'submitted_on', 'requirement_due_on', 'requirement_notified_on', 'requirement_business_days', 'resolved_on', 'resolution_note', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'submitted_on' => 'date',
            'requirement_due_on' => 'date',
            'requirement_notified_on' => 'date',
            'requirement_business_days' => 'integer',
            'resolved_on' => 'date',
        ];
    }

    public function installation(): BelongsTo
    {
        return $this->belongsTo(Installation::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(MunicipalProcedureEvent::class)->latest('occurred_at')->latest('id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(MunicipalProcedureAttachment::class)->oldest('id');
    }

    public function signatureRequests(): HasMany
    {
        return $this->hasMany(MunicipalSignatureRequest::class)->latest('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function value(string $key, mixed $default = null): mixed
    {
        return data_get($this->data ?? [], $key, $default);
    }
}
