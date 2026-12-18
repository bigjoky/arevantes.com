<?php

namespace App\Services\Store;

use App\Models\Store\StoreBuyer;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Lunar\DataTypes\Price;
use Lunar\Models\Cart;
use Lunar\Models\CartLine;

/**
 * Carrito del escaparate sobre el modelo de Lunar, guardado en la sesión del
 * comprador. No usa CartSession de Lunar para no asociar carritos a usuarios
 * de Arevantes: el carrito solo conoce al cliente (comprador) de la tienda.
 */
class StoreCart
{
    private const SESSION_KEY = 'store.cart_id';

    public function __construct(private StoreSetup $setup, private StoreCatalog $catalog) {}

    public function current(): ?Cart
    {
        $id = session(self::SESSION_KEY);
        $cart = $id ? Cart::query()->whereKey($id)->whereDoesntHave('completedOrders')->first() : null;
        if ($id && ! $cart) {
            session()->forget(self::SESSION_KEY);
        }
        if ($cart && ($buyer = $this->buyer()) && $buyer->lunar_customer_id && $cart->customer_id !== $buyer->lunar_customer_id) {
            $cart->update(['customer_id' => $buyer->lunar_customer_id]);
        }

        return $cart;
    }

    public function currentOrCreate(): Cart
    {
        if ($cart = $this->current()) {
            return $cart;
        }
        $this->setup->ensure();
        $cart = Cart::create([
            'currency_id' => $this->setup->currency()->id,
            'channel_id' => $this->setup->channel()->id,
            'customer_id' => $this->buyer()?->lunar_customer_id,
        ]);
        session([self::SESSION_KEY => $cart->id]);

        return $cart;
    }

    public function count(): int
    {
        return (int) ($this->current()?->lines()->sum('quantity') ?? 0);
    }

    /** Añade unidades sin superar el stock web del artículo. */
    public function add(int $variantId, int $quantity): void
    {
        $sellable = $this->catalog->findSellable($variantId);
        if (! $sellable) {
            throw ValidationException::withMessages(['quantity' => __('This product is no longer available.')]);
        }
        $cart = $this->currentOrCreate();
        $inCart = (int) $cart->lines()->where('purchasable_type', $sellable['variant']->getMorphClass())->where('purchasable_id', $variantId)->sum('quantity');
        $this->assertUnits($cart, $sellable, $inCart + $quantity);

        $cart->add($sellable['variant'], $quantity);
    }

    public function update(int $lineId, int $quantity): void
    {
        $cart = $this->current();
        $line = $cart?->lines()->whereKey($lineId)->first();
        if (! $line) {
            return;
        }
        if ($quantity <= 0) {
            $cart->remove($line->id);

            return;
        }
        $sellable = $this->catalog->findSellable((int) $line->purchasable_id);
        if (! $sellable) {
            throw ValidationException::withMessages(['quantity' => __('This product is no longer available.')]);
        }
        $this->assertUnits($cart, $sellable, $quantity);
        $cart->updateLine($line->id, $quantity);
    }

    public function remove(int $lineId): void
    {
        $cart = $this->current();
        if ($cart?->lines()->whereKey($lineId)->exists()) {
            $cart->remove($lineId);
        }
    }

    /** Resumen para la vista: importes en euros; `unit_price` es el que ve el cliente. */
    public function summary(?Cart $cart, string $customerType): array
    {
        if (! $cart || ! $cart->lines()->exists()) {
            return ['lines' => [], 'count' => 0, 'sub_total' => 0, 'discount_total' => 0, 'tax_total' => 0, 'shipping_total' => null, 'total' => 0, 'shipping_option' => null];
        }
        $cart = $cart->calculate(force: true);
        $business = $customerType === 'business';
        $lines = $cart->lines->map(function (CartLine $line) use ($business) {
            $sellable = $this->catalog->findSellable((int) $line->purchasable_id);
            $link = $sellable['link'] ?? null;
            $unitExcl = $this->euros($line->unitPrice);
            $unitIncl = $this->euros($line->unitPriceInclTax);

            return [
                'id' => $line->id,
                'product_id' => $link?->lunar_product_id,
                'name' => $link ? (string) ($link->lunarProduct->translateAttribute('name') ?: $link->product->name) : (string) $line->purchasable?->getDescription(),
                'format' => $sellable['label'] ?? null,
                'sku' => $line->purchasable?->sku,
                'image' => $link?->lunarProduct->getThumbnailImage() ?: null,
                'quantity' => (int) $line->quantity,
                'stock' => max(0, (int) ($line->purchasable?->stock ?? 0)),
                'available' => $link !== null,
                'unit_price' => $business ? $unitExcl : $unitIncl,
                'line_total' => $business ? $this->euros($line->subTotal) : $this->euros($line->total),
            ];
        })->values()->all();
        $option = $cart->getShippingOption();

        return [
            'lines' => $lines,
            'count' => array_sum(array_column($lines, 'quantity')),
            // Base imponible ya descontada; el descuento se muestra aparte.
            'sub_total' => $this->euros($cart->subTotalDiscounted ?? $cart->subTotal),
            'discount_total' => $cart->discountTotal ? $this->euros($cart->discountTotal) : 0,
            'tax_total' => $this->euros($cart->taxTotal),
            'shipping_total' => $option ? $this->euros($cart->shippingSubTotal) + $this->euros($cart->shippingTaxTotal) : null,
            'total' => $this->euros($cart->total),
            'shipping_option' => $option?->getIdentifier(),
        ];
    }

    public function buyer(): ?StoreBuyer
    {
        $buyer = Auth::guard('store')->user();

        return $buyer instanceof StoreBuyer ? $buyer : null;
    }

    /**
     * El stock se cuenta en unidades: las del artículo en el carrito (sueltas y en
     * packs) más las pedidas de este formato no pueden superar las
     * disponibles. El aviso dice cuántos de este formato quedan.
     */
    private function assertUnits(Cart $cart, array $sellable, int $wanted): void
    {
        $formats = app(StoreFormats::class);
        // Las líneas de este mismo formato ya van en $wanted.
        $used = $cart->lines()->where('purchasable_id', '!=', $sellable['variant']->id)->get()
            ->sum(function (CartLine $line) use ($formats, $sellable) {
                $resolved = $formats->resolve((int) $line->purchasable_id);

                return $resolved && $resolved['link']->id === $sellable['link']->id ? $line->quantity * $resolved['units'] : 0;
            });
        $available = max(0, (int) $sellable['link']->variant->stock - $used);
        $this->assertStock(intdiv($available, $sellable['units']), $wanted);
    }

    private function assertStock(int $stock, int $wanted): void
    {
        if ($wanted > $stock) {
            throw ValidationException::withMessages(['quantity' => $stock > 0
                ? trans_choice('{1} Only :count unit is available.|[2,*] Only :count units are available.', $stock, ['count' => $stock])
                : __('This product is out of stock.')]);
        }
    }

    private function euros(?Price $price): float
    {
        return $price ? round($price->value / 100, 2) : 0.0;
    }
}
