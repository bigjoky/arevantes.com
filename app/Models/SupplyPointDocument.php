<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplyPointDocument extends Model
{
    public const KINDS = ['invoice', 'cie', 'distributor', 'other'];

    protected $fillable = ['uploaded_by', 'kind', 'original_name', 'path', 'mime_type', 'size', 'file_hash'];

    public function supplyPoint(): BelongsTo
    {
        return $this->belongsTo(SupplyPoint::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
