<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MaterialRequestLine extends Model
{
    protected $fillable = ['product_id', 'free_text', 'quantity', 'decision', 'approved_quantity', 'fulfilled_quantity', 'purchase_document_id', 'stock_movement_id'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'approved_quantity' => 'decimal:3', 'fulfilled_quantity' => 'decimal:3'];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(MaterialRequest::class, 'material_request_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function purchaseDocument(): BelongsTo
    {
        return $this->belongsTo(PurchaseDocument::class);
    }

    public function stockMovement(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class);
    }
}
