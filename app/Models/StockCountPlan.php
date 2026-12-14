<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Cada cuánto se cuenta un almacén o furgoneta, quién lo hace y cuántos productos por lista. */
class StockCountPlan extends Model
{
    protected $fillable = ['warehouse_id', 'every_days', 'assigned_user_id', 'max_products', 'days_to_complete', 'is_active'];

    protected function casts(): array
    {
        return ['every_days' => 'integer', 'max_products' => 'integer', 'days_to_complete' => 'integer', 'is_active' => 'boolean'];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    /** Sin persona elegida, cuenta el responsable de la furgoneta. */
    public function counter(): ?User
    {
        return $this->assignee ?? ($this->warehouse->kind === 'van' ? $this->warehouse->responsible : null);
    }
}
