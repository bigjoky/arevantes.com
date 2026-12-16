<?php

namespace App\Services\Store;

use App\Models\Store\StoreProductLink;
use App\Models\Warehouse;
use App\Services\Inventory\StockAvailability;
use Closure;
use Illuminate\Support\Collection;

/**
 * Publica en Lunar el stock disponible que calcula Arevantes (existencias de los
 * almacenes de la tienda menos reservas activas). Lunar nunca escribe stock:
 * cualquier otro cambio de stock en sus variantes se descarta (StoreVariantGuard).
 */
class StoreStockSync
{
    private static bool $writing = false;

    public function __construct(private StockAvailability $availability) {}

    public static function isWriting(): bool
    {
        return self::$writing;
    }

    /** Ejecuta una escritura autorizada sobre variantes de Lunar. */
    public static function write(Closure $callback): mixed
    {
        $previous = self::$writing;
        self::$writing = true;
        try {
            return $callback();
        } finally {
            self::$writing = $previous;
        }
    }

    /** @return Collection<int, Warehouse> */
    public function warehouses(): Collection
    {
        $codes = array_filter(array_map('trim', explode(',', (string) config('store.warehouses'))));
        $query = Warehouse::query()->where('is_active', true)->where('is_usable', true);

        return $codes !== []
            ? $query->whereIn('code', $codes)->orderBy('id')->get()
            : $query->where('is_default', true)->orderBy('id')->limit(1)->get();
    }

    /** Unidades enteras disponibles para la web; nunca negativo. */
    public function availableFor(int $productId): int
    {
        $available = $this->warehouses()->sum(fn (Warehouse $warehouse): float => $this->availability->available($warehouse->id, $productId));

        return max(0, (int) floor(round($available, 3)));
    }

    public function sync(StoreProductLink $link): int
    {
        $stock = $this->availableFor($link->product_id);
        $variant = $link->variant()->withTrashed()->first();

        if ($variant && ($variant->stock !== $stock || $variant->backorder !== 0 || $variant->purchasable !== 'in_stock')) {
            self::write(fn () => $variant->forceFill(['stock' => $stock, 'backorder' => 0, 'purchasable' => 'in_stock'])->save());
        }
        app(StoreFormats::class)->syncStock($link, $stock);
        $link->forceFill(['synced_stock' => $stock, 'stock_synced_at' => now()])->save();

        return $stock;
    }

    public function syncProduct(int $productId): void
    {
        $link = StoreProductLink::where('product_id', $productId)->first();
        if ($link) {
            $this->sync($link);
        }
    }

    public function syncAll(): int
    {
        $count = 0;
        StoreProductLink::query()->orderBy('id')->each(function (StoreProductLink $link) use (&$count): void {
            $this->sync($link);
            $count++;
        });

        return $count;
    }
}
