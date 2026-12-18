<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    protected $fillable = ['type', 'sku', 'name', 'description', 'business_lines', 'unit_id', 'tax_rate_id', 'sale_account_code', 'purchase_account_code', 'sale_price', 'cost_price', 'track_stock', 'track_serials', 'supply_criticality', 'preferred_lead_time_days', 'count_every_days', 'is_active'];

    protected function casts(): array
    {
        return ['business_lines' => 'array', 'sale_price' => 'decimal:2', 'cost_price' => 'decimal:2', 'track_stock' => 'boolean', 'track_serials' => 'boolean', 'preferred_lead_time_days' => 'integer', 'count_every_days' => 'integer', 'is_active' => 'boolean', 'store_sold_individually' => 'boolean'];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function taxRate(): BelongsTo
    {
        return $this->belongsTo(TaxRate::class);
    }

    public function suppliers(): HasMany
    {
        return $this->hasMany(SupplierProduct::class);
    }

    public function barcodes(): HasMany
    {
        return $this->hasMany(ProductBarcode::class)->orderBy('code');
    }

    public function components(): HasMany
    {
        return $this->hasMany(ProductComponent::class, 'parent_product_id')->orderBy('position');
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(ProductBrand::class, 'brand_id');
    }

    /** Formatos de venta en pack para la tienda online. */
    public function packs(): HasMany
    {
        return $this->hasMany(ProductPack::class)->orderBy('position')->orderBy('units');
    }

    /** Volumen en m³ a partir de tres medidas en centímetros; null si falta alguna. */
    public static function volumeOf(mixed $length, mixed $width, mixed $height): ?float
    {
        if ($length === null || $width === null || $height === null) {
            return null;
        }

        return round((float) $length * (float) $width * (float) $height / 1_000_000, 6);
    }
}
