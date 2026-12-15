<?php

namespace App\Models\Store;

use App\Models\TaxRate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Lunar\Models\TaxClass;

/** Clase de impuesto de Lunar derivada de un tipo de IVA de Arevantes. */
class StoreTaxClassLink extends Model
{
    protected $fillable = ['tax_rate_id', 'lunar_tax_class_id'];

    public function taxRate(): BelongsTo
    {
        return $this->belongsTo(TaxRate::class);
    }

    public function taxClass(): BelongsTo
    {
        return $this->belongsTo(TaxClass::class, 'lunar_tax_class_id');
    }
}
