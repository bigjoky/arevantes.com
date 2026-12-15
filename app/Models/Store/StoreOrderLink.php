<?php

namespace App\Models\Store;

use App\Models\Person;
use App\Models\SalesDocument;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Lunar\Models\Order;

/** Pedido web pagado (Lunar) ↔ pedido de venta de Arevantes con su reserva. */
class StoreOrderLink extends Model
{
    protected $fillable = ['lunar_order_id', 'sales_document_id', 'invoice_id', 'person_id', 'stock_status', 'warehouse_id', 'last_error'];

    public function lunarOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'lunar_order_id');
    }

    public function salesDocument(): BelongsTo
    {
        return $this->belongsTo(SalesDocument::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SalesDocument::class, 'invoice_id');
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }
}
