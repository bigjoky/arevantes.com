<?php

namespace App\Models;

use App\Models\Store\StorePackLink;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Formato de venta en pack de un artículo (caja de 10, palé de 200…), para la tienda online. */
class ProductPack extends Model
{
    public const TYPES = [
        'box' => 'Caja',
        'pack' => 'Paquete',
        'blister' => 'Blíster',
        'bag' => 'Bolsa',
        'roll' => 'Rollo',
        'pallet' => 'Palé',
    ];

    protected $fillable = ['product_id', 'type', 'units', 'length_cm', 'width_cm', 'height_cm', 'weight_kg', 'web_price', 'business_price', 'margin_retail', 'margin_business', 'is_active', 'position'];

    protected function casts(): array
    {
        return ['units' => 'integer', 'is_active' => 'boolean', 'web_price' => 'decimal:2', 'business_price' => 'decimal:2', 'position' => 'integer'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function storeLink(): HasOne
    {
        return $this->hasOne(StorePackLink::class);
    }

    /** «Caja de 10 unidades». */
    public function label(): string
    {
        return sprintf('%s de %d %s', self::TYPES[$this->type] ?? ucfirst($this->type), $this->units, $this->units === 1 ? 'unidad' : 'unidades');
    }

    /** Volumen del embalaje en m³, si tiene las tres medidas. */
    public function volume(): ?float
    {
        return Product::volumeOf($this->length_cm, $this->width_cm, $this->height_cm);
    }
}
