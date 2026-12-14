<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MunicipalProcedureAttachment extends Model
{
    protected $fillable = ['uploaded_by', 'kind', 'original_name', 'path', 'mime_type', 'size', 'file_hash'];

    public function procedure(): BelongsTo
    {
        return $this->belongsTo(MunicipalProcedure::class, 'municipal_procedure_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
