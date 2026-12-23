<?php

namespace App\Models\Store;

use App\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Lunar\Models\Product as LunarProduct;
use Lunar\Models\ProductVariant;

/** Artículo de Arevantes publicado en la tienda como una variante de Lunar. */
class StoreProductLink extends Model
{
    protected $fillable = ['product_id', 'lunar_product_id', 'lunar_variant_id', 'published_by', 'published_at', 'withdrawn_by', 'withdrawn_at', 'synced_stock', 'stock_synced_at'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'withdrawn_at' => 'datetime', 'stock_synced_at' => 'datetime', 'synced_stock' => 'integer'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function lunarProduct(): BelongsTo
    {
        return $this->belongsTo(LunarProduct::class, 'lunar_product_id');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'lunar_variant_id');
    }

    /** Packs del artículo publicados como variantes, activos o no. */
    public function packLinks(): HasMany
    {
        return $this->hasMany(StorePackLink::class);
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null && $this->withdrawn_at === null;
    }
}
