<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Merma comunicada desde la app. No mueve existencias hasta que la oficina la confirma. */
class StockLoss extends Model
{
    public const REASONS = ['broken', 'lost', 'defective', 'expired', 'other'];

    protected $fillable = [
        'user_id', 'warehouse_id', 'product_id', 'work_order_id', 'stock_movement_id', 'stock_write_off_id', 'quantity', 'reason', 'notes', 'serials',
        'photo_path', 'photo_name', 'photo_mime_type', 'status', 'reviewed_by', 'reviewed_at', 'decision_notes',
    ];

    protected $hidden = ['photo_path'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'reviewed_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function stockMovement(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class);
    }

    public function stockWriteOff(): BelongsTo
    {
        return $this->belongsTo(StockWriteOff::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
