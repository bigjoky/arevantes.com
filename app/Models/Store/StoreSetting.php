<?php

namespace App\Models\Store;

use Illuminate\Database\Eloquent\Model;

/** Ajustes de la tienda editables desde Arevantes: tarifas de entrega y textos legales. */
class StoreSetting extends Model
{
    public const SHIPPING_FIELDS = ['peninsula' => 'shipping_peninsula', 'baleares' => 'shipping_baleares', 'pickup' => 'pickup_price'];

    protected $fillable = [
        'shipping_peninsula', 'shipping_baleares', 'pickup_price',
        'terms_of_sale', 'terms_updated_at', 'withdrawal_policy', 'withdrawal_updated_at',
        'simplified_limit_confirmed_at', 'simplified_limit_confirmed_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'shipping_peninsula' => 'decimal:2', 'shipping_baleares' => 'decimal:2', 'pickup_price' => 'decimal:2',
            'terms_updated_at' => 'datetime', 'withdrawal_updated_at' => 'datetime', 'simplified_limit_confirmed_at' => 'datetime',
        ];
    }

    public static function current(): self
    {
        // «id» no es asignable: sin unguarded, la fila nueva tomaría el siguiente número de la secuencia.
        return static::unguarded(fn () => static::query()->firstOrCreate(['id' => 1]));
    }

    /** Fila guardada o vacía, sin crearla (lectura desde el escaparate). */
    public static function read(): self
    {
        return static::query()->find(1) ?? new static;
    }

    public function hasTerms(): bool
    {
        return trim((string) $this->terms_of_sale) !== '';
    }

    public function hasWithdrawal(): bool
    {
        return trim((string) $this->withdrawal_policy) !== '';
    }

    public function legalReady(): bool
    {
        return $this->hasTerms() && $this->hasWithdrawal();
    }
}
