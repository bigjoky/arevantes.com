<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MunicipalSignatureRequest extends Model
{
    /** Estados en los que el enlace todavía admite documentos firmados. */
    public const OPEN = ['pending', 'sent', 'viewed'];

    protected $fillable = [
        'sent_by', 'channel', 'recipient_email', 'token_hash', 'documents', 'status', 'expires_at',
        'sent_at', 'first_viewed_at', 'completed_at', 'revoked_at', 'revoked_by', 'failure_reason',
    ];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'documents' => 'array',
            'expires_at' => 'datetime',
            'sent_at' => 'datetime',
            'first_viewed_at' => 'datetime',
            'completed_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function procedure(): BelongsTo
    {
        return $this->belongsTo(MunicipalProcedure::class, 'municipal_procedure_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(MunicipalProcedureAttachment::class, 'signature_request_id');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true) && $this->expires_at->isFuture();
    }
}
