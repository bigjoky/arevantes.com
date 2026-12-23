<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockCount extends Model
{
    /** Estados en los que un recuento corto sigue vivo. Los completos de la web usan «draft». */
    public const OPEN = ['pending', 'recount', 'review'];

    public const STATUSES = ['pending', 'recount', 'review', 'posted', 'cancelled'];

    protected $fillable = ['origin', 'assigned_user_id', 'due_on', 'submissions', 'submitted_by', 'submitted_at', 'reviewed_by', 'reviewed_at', 'review_notes', 'warehouse_id', 'created_by', 'posted_by', 'stock_movement_id', 'number', 'mode', 'status', 'notes', 'started_at', 'posted_at'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'posted_at' => 'datetime', 'submitted_at' => 'datetime', 'reviewed_at' => 'datetime', 'due_on' => 'date', 'submissions' => 'integer'];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function movement(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class, 'stock_movement_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(StockCountLine::class);
    }
}
