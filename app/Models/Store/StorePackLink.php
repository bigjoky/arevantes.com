<?php

namespace App\Models\Store;

use App\Models\ProductPack;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Lunar\Models\ProductVariant;

/** Formato en pack publicado en la tienda como otra variante del mismo artículo de Lunar. */
class StorePackLink extends Model
{
    protected $fillable = ['product_pack_id', 'store_product_link_id', 'lunar_variant_id'];

    public function pack(): BelongsTo
    {
        return $this->belongsTo(ProductPack::class, 'product_pack_id');
    }

    public function productLink(): BelongsTo
    {
        return $this->belongsTo(StoreProductLink::class, 'store_product_link_id');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'lunar_variant_id');
    }
}
