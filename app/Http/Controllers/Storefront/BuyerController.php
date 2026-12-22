<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\SalesDocument;
use App\Models\Store\StoreBuyer;
use App\Models\Store\StoreOrderLink;
use App\Services\Store\StoreCart;
use App\Services\Store\Storefront;
use App\Services\Store\StoreSetup;
use App\Services\Store\StoreStaffAlerts;
use App\Services\Store\StoreWithdrawals;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Lunar\Models\Customer;
use Lunar\Models\CustomerGroup;
use Lunar\Models\Order;

/** Cuentas de comprador (guard `store`): separadas por completo de los usuarios de Arevantes. */
class BuyerController extends Controller
{
    public function __construct(private Storefront $storefront, private StoreCart $cart, private StoreSetup $setup) {}

    public function login(): Response|RedirectResponse
    {
        if ($this->cart->buyer()) {
            return redirect($this->storefront->base().'/cuenta');
        }

        return Inertia::render('store/login', ['store' => $this->storefront->shared()]);
    }

    public function authenticate(Request $request): RedirectResponse
    {
        $credentials = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        if (! Auth::guard('store')->attempt($credentials, $request->boolean('remember'))) {
            throw ValidationException::withMessages(['email' => __('These credentials do not match our records.')]);
        }
        $request->session()->regenerate();
        $this->attachCart();

        return redirect($this->storefront->base().'/cuenta');
    }

    public function register(): Response|RedirectResponse
    {
        if ($this->cart->buyer()) {
            return redirect($this->storefront->base().'/cuenta');
        }

        return Inertia::render('store/register', ['store' => $this->storefront->shared()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            // business = solicitud de cuenta de empresa; la concede el personal.
            'customer_type' => ['required', Rule::in(['retail', 'business'])],
            'name' => ['required', 'string', 'max:120'],
            'company_name' => ['nullable', 'required_if:customer_type,business', 'string', 'max:160'],
            'tax_identifier' => ['nullable', 'required_if:customer_type,business', 'string', 'regex:/^[A-Za-z0-9]{8,12}$/'],
            'email' => ['required', 'email', 'max:160', Rule::unique('store_buyers', 'email')],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);
        $data['tax_identifier'] = $data['tax_identifier'] ? strtoupper($data['tax_identifier']) : null;
        $this->setup->ensure();

        $buyer = DB::transaction(function () use ($data): StoreBuyer {
            $customer = Customer::create([
                'first_name' => $data['name'], 'last_name' => '',
                'company_name' => $data['customer_type'] === 'business' ? $data['company_name'] : null,
                'tax_identifier' => $data['tax_identifier'],
            ]);
            $group = CustomerGroup::where('handle', 'retail')->first();
            if ($group) {
                $customer->customerGroups()->sync([$group->id]);
            }
            $buyer = StoreBuyer::create($data);
            $buyer->forceFill(['lunar_customer_id' => $customer->id])->save();

            return $buyer;
        });

        Auth::guard('store')->login($buyer);
        $request->session()->regenerate();
        $this->attachCart();
        if ($buyer->customer_type === 'business') {
            app(StoreStaffAlerts::class)->send('business_request', ['name' => (string) ($buyer->company_name ?: $buyer->name)]);
        }
        $message = $buyer->customer_type === 'business'
            ? __('Your account has been created. We will review your business access request and let you know.')
            : __('Your account has been created.');

        return redirect($this->storefront->base().'/cuenta')->with('toast', ['type' => 'success', 'message' => $message]);
    }

    public function logout(Request $request): RedirectResponse
    {
        // Solo cierra la sesión de comprador; nunca la de Arevantes.
        Auth::guard('store')->logout();
        $request->session()->forget('store.cart_id');
        $request->session()->regenerateToken();

        return redirect($this->storefront->base() ?: '/');
    }

    public function account(): Response|RedirectResponse
    {
        $buyer = $this->cart->buyer();
        if (! $buyer) {
            return redirect($this->storefront->base().'/entrar');
        }
        $invoices = $buyer->lunar_customer_id
            ? StoreOrderLink::query()->whereIn('lunar_order_id', Order::where('customer_id', $buyer->lunar_customer_id)->select('id'))->whereNotNull('invoice_id')->with('invoice:id,number,locked_at')->get()
                ->mapWithKeys(fn (StoreOrderLink $link) => [$link->lunar_order_id => $link->invoice])
            : collect();
        $orders = $buyer->lunar_customer_id
            ? Order::where('customer_id', $buyer->lunar_customer_id)->whereNotNull('placed_at')->latest('placed_at')->limit(50)->get()
                ->map(function (Order $order) use ($invoices) {
                    $invoice = $invoices->get($order->id);

                    return [
                        'reference' => $order->reference, 'status' => $order->status, 'placed_at' => $order->placed_at?->toDateString(), 'total' => $order->total ? $order->total->value / 100 : null,
                        ...$this->documents($order, $invoice),
                    ];
                })->values()
            : collect();

        return Inertia::render('store/account', [
            'store' => $this->storefront->shared(),
            'buyer' => [...$buyer->only(['name', 'company_name', 'tax_identifier', 'email', 'phone']), 'customer_type' => $this->storefront->customerType(), 'business_pending' => $buyer->businessPending()],
            'orders' => $orders,
        ]);
    }

    /** Detalle de un pedido del comprador: líneas, entrega, totales y documentos. */
    public function order(string $reference): Response|RedirectResponse
    {
        $buyer = $this->cart->buyer();
        if (! $buyer) {
            return redirect($this->storefront->base().'/entrar');
        }
        $order = $buyer->lunar_customer_id
            ? Order::where('customer_id', $buyer->lunar_customer_id)->whereNotNull('placed_at')->where('reference', $reference)->with(['lines', 'shippingLines', 'shippingAddress'])->first()
            : null;
        abort_unless($order, 404);
        $invoice = StoreOrderLink::where('lunar_order_id', $order->id)->with('invoice:id,number,locked_at')->first()?->invoice;
        $shipping = $order->shippingLines->first();
        $pickup = str_starts_with((string) $shipping?->identifier, 'pickup-');
        $address = $order->shippingAddress;

        return Inertia::render('store/order', [
            'store' => $this->storefront->shared(),
            'order' => [
                'reference' => $order->reference, 'status' => $order->status, 'placed_at' => $order->placed_at?->toDateString(),
                'lines' => $order->lines->where('type', '!=', 'shipping')->map(fn ($line) => [
                    'description' => $line->description, 'option' => $line->option ?: null, 'quantity' => (int) $line->quantity, 'total' => $line->total->value / 100,
                ])->values()->all(),
                'delivery' => [
                    'description' => $shipping?->description, 'pickup' => $pickup,
                    'address' => ! $pickup && $address ? collect([$address->line_one, $address->line_two, trim($address->postcode.' '.$address->city)])->filter()->implode(', ') : null,
                ],
                'totals' => ['shipping' => $order->shipping_total->value / 100, 'tax' => $order->tax_total->value / 100, 'total' => $order->total->value / 100],
                'withdrawal' => app(StoreWithdrawals::class)->forBuyer($order),
                ...$this->documents($order, $invoice),
            ],
        ]);
    }

    /** @return array{invoice: ?array{number: string, url: string}, credit_note: ?array{number: string, url: string}} */
    private function documents(Order $order, ?SalesDocument $invoice): array
    {
        $creditNote = data_get($order->meta, 'arevantes_credit_note');

        return [
            'invoice' => $invoice?->locked_at ? ['number' => $invoice->number, 'url' => OrderInvoiceController::url($order->id, 1)] : null,
            'credit_note' => $creditNote ? ['number' => $creditNote, 'url' => OrderInvoiceController::url($order->id, 1, 'credit_note')] : null,
        ];
    }

    private function attachCart(): void
    {
        $buyer = $this->cart->buyer();
        $cart = $this->cart->current();
        if ($buyer && $cart && $buyer->lunar_customer_id) {
            $cart->update(['customer_id' => $buyer->lunar_customer_id]);
        }
    }
}
