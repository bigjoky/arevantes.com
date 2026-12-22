<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Marca de los artículos del catálogo. Una sola lista para Arevantes y la tienda. */
class ProductBrand extends Model
{
    protected $fillable = ['name'];

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'brand_id');
    }

    /** URL pública del logotipo, o null si no tiene. */
    public function logoUrl(): ?string
    {
        return $this->logo_path ? route('product-brands.logo', ['brand' => $this->id, 'file' => basename($this->logo_path)]) : null;
    }

    /** Busca la marca sin distinguir mayúsculas ni espacios sobrantes, o la crea. */
    public static function named(string $name): self
    {
        $name = preg_replace('/\s+/u', ' ', trim($name));

        return static::whereRaw('lower(name) = ?', [mb_strtolower($name)])->first() ?? static::create(['name' => $name]);
    }
}
