<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductBarcode extends Model
{
    public const SOURCES = ['manufacturer', 'supplier', 'internal'];

    protected $fillable = ['product_id', 'code', 'source', 'created_by'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** Los lectores y las etiquetas no coinciden en los espacios. */
    public static function normalize(string $code): string
    {
        return (string) preg_replace('/\s+/u', '', $code);
    }
}
