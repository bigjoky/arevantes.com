<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Material que alguien necesita. Al aprobarla, cada línea se sirve de existencias o se compra. */
class MaterialRequest extends Model
{
    public const STATUSES = ['pending', 'approved', 'partially_fulfilled', 'fulfilled', 'rejected', 'cancelled'];

    protected $fillable = ['user_id', 'warehouse_id', 'work_order_id', 'installation_id', 'needed_by', 'urgency', 'notes', 'status', 'reviewed_by', 'reviewed_at', 'decision_notes'];

    protected function casts(): array
    {
        return ['needed_by' => 'date:Y-m-d', 'reviewed_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function installation(): BelongsTo
    {
        return $this->belongsTo(Installation::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(MaterialRequestLine::class)->orderBy('id');
    }
}
