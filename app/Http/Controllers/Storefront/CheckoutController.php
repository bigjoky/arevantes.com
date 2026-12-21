<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Services\Store\StoreCart;
use App\Services\Store\StoreCheckoutPayment;
use App\Services\Store\Storefront;
use App\Services\Store\StoreSetup;
use App\Services\Store\StoreShipping;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Lunar\Facades\ShippingManifest;

/**
 * Datos del comprador y entrega. El pago lo lleva PaymentController (Redsys);
 * sin TPV configurado el pago no se ofrece y la pantalla lo dice.
 */
class CheckoutController extends Controller
{
    public function __construct(private StoreCart $cart, private Storefront $storefront, private StoreShipping $shipping, private StoreSetup $setup, private StoreCheckoutPayment $payments) {}

    public function show(): Response|RedirectResponse
    {
        $cart = $this->cart->current();
        if (! $cart || ! $cart->lines()->exists()) {
            return redirect($this->storefront->base().'/carrito');
        }
        $buyer = $this->cart->buyer();
        $saved = (array) ($cart->meta['checkout'] ?? []);

        return Inertia::render('store/checkout', [
            'store' => $this->storefront->shared(),
            'cart' => $this->cart->summary($cart, $this->storefront->customerType()),
            'choices' => $this->shipping->choices(),
            'details' => $saved + [
                'customer_type' => $this->storefront->customerType(),
                'name' => $buyer?->name ?? '',
                'company_name' => $buyer?->company_name ?? '',
                'tax_identifier' => $buyer?->tax_identifier ?? '',
                'email' => $buyer?->email ?? '',
                'phone' => $buyer?->phone ?? '',
                'delivery' => null,
                'line_one' => '',
                'postcode' => '',
                'city' => '',
            ],
            'ready' => $cart->getShippingOption() !== null && $saved !== [],
            'payment' => ['available' => $this->payments->available(), 'reason' => $this->payments->unavailableReason(), 'methods' => $this->payments->methods()],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $cart = $this->cart->current();
        if (! $cart || ! $cart->lines()->exists()) {
            return redirect($this->storefront->base().'/carrito');
        }
        $identifiers = collect($this->shipping->choices())->pluck('identifier')->all();
        // El tipo de cliente sale de la cuenta: una empresa con acceso concedido
        // factura a nombre de la empresa (razón social y NIF obligatorios).
        $business = $this->storefront->customerType() === 'business';
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'company_name' => [$business ? 'required' : 'nullable', 'string', 'max:160'],
            'tax_identifier' => [$business ? 'required' : 'nullable', 'string', 'regex:/^[A-Za-z0-9]{8,12}$/'],
            'email' => ['required', 'email', 'max:160'],
            'phone' => ['required', 'string', 'max:30'],
            'delivery' => ['required', Rule::in($identifiers)],
            'line_one' => ['nullable', 'required_if:delivery,ship-peninsula,ship-baleares', 'string', 'max:160'],
            'postcode' => ['nullable', 'required_if:delivery,ship-peninsula,ship-baleares', 'regex:/^\d{5}$/'],
            'city' => ['nullable', 'required_if:delivery,ship-peninsula,ship-baleares', 'string', 'max:80'],
        ]);
        $choice = collect($this->shipping->choices())->firstWhere('identifier', $data['delivery']);
        if (! $choice['available']) {
            throw ValidationException::withMessages(['delivery' => __('This delivery option has no rate configured yet.')]);
        }
        if ($choice['kind'] === 'ship' && StoreShipping::zoneFor($data['postcode']) !== $choice['zone']) {
            throw ValidationException::withMessages(['postcode' => StoreShipping::zoneFor($data['postcode']) === null
                ? __('We only deliver to the peninsula and the Balearic Islands.')
                : __('This postcode belongs to another delivery zone.')]);
        }
        $data['tax_identifier'] = $data['tax_identifier'] ? strtoupper($data['tax_identifier']) : null;
        $data['customer_type'] = $business ? 'business' : 'retail';
        if (! $business) {
            $data['company_name'] = null;
        }

        $point = $choice['kind'] === 'pickup' ? $this->shipping->pickupPoints()->firstWhere('code', substr($choice['identifier'], 7)) : null;
        $address = [
            'country_id' => $this->setup->spain()->id,
            'first_name' => $data['name'],
            'last_name' => '',
            'company_name' => $data['company_name'],
            'tax_identifier' => $data['tax_identifier'],
            'line_one' => $data['line_one'],
            'line_two' => null,
            'city' => $data['city'],
            'postcode' => $data['postcode'],
            'contact_email' => $data['email'],
            'contact_phone' => $data['phone'],
        ];
        // Con recogida, el envío va al almacén; la facturación, a la dirección del cliente si la dio.
        $pickup = $point ? [...$address, 'line_one' => $point['name'], 'line_two' => $point['street'], 'city' => $point['city'], 'postcode' => $point['postcode']] : null;
        $cart->setShippingAddress($pickup ?? $address);
        $cart->setBillingAddress($pickup && blank($data['city']) ? $pickup : $address);
        $option = ShippingManifest::getOptions($cart->refresh())->first(fn ($option) => $option->getIdentifier() === $data['delivery']);
        if (! $option) {
            throw ValidationException::withMessages(['delivery' => __('This delivery option has no rate configured yet.')]);
        }
        $cart->setShippingOption($option);
        $cart->update(['meta' => array_merge((array) ($cart->meta ?? []), ['checkout' => Arr::except($data, [])])]);

        return redirect($this->storefront->base().'/pedido');
    }
}
