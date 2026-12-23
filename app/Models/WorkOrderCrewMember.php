<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Someone who goes to a work order. The person in charge only has a row to hold their functions. */
class WorkOrderCrewMember extends Model
{
    protected $table = 'work_order_crew';

    protected $fillable = ['work_order_id', 'user_id', 'roles', 'created_by'];

    protected function casts(): array
    {
        return ['roles' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }
}
