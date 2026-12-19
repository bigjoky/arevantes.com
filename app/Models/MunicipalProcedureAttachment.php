<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MunicipalProcedureAttachment extends Model
{
    protected $fillable = ['uploaded_by', 'signature_request_id', 'kind', 'original_name', 'path', 'mime_type', 'size', 'file_hash'];

    public function procedure(): BelongsTo
    {
        return $this->belongsTo(MunicipalProcedure::class, 'municipal_procedure_id');
    }

    public function signatureRequest(): BelongsTo
    {
        return $this->belongsTo(MunicipalSignatureRequest::class, 'signature_request_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
