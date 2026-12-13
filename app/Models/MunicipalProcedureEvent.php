<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MunicipalProcedureEvent extends Model
{
    public $timestamps = false;

    protected $fillable = ['municipal_procedure_id', 'actor_id', 'type', 'from_status', 'to_status', 'note', 'occurred_at'];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime'];
    }

    public function procedure(): BelongsTo
    {
        return $this->belongsTo(MunicipalProcedure::class, 'municipal_procedure_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
