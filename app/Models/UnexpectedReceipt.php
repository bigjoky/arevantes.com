<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Material que llegó sin pedido. Solo es un aviso con foto: no crea existencias. */
class UnexpectedReceipt extends Model
{
    protected $fillable = ['user_id', 'warehouse_id', 'supplier_name', 'supplier_delivery_note', 'notes', 'photo_path', 'photo_name', 'photo_mime_type', 'status', 'purchase_document_id', 'reviewed_by', 'reviewed_at', 'decision_notes'];

    protected $hidden = ['photo_path'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function purchaseDocument(): BelongsTo
    {
        return $this->belongsTo(PurchaseDocument::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
