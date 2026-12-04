<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockWriteOffAttachment extends Model
{
    protected $fillable = ['uploaded_by', 'kind', 'original_name', 'path', 'mime_type', 'size'];

    protected $hidden = ['path'];

    public function writeOff(): BelongsTo
    {
        return $this->belongsTo(StockWriteOff::class, 'stock_write_off_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
