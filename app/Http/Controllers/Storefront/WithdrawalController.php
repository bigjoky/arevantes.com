<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Store\StoreWithdrawal;
use App\Services\Store\StoreCart;
use App\Services\Store\Storefront;
use App\Services\Store\StoreWithdrawals;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** «Desistir del contrato aquí»: sin cuenta, en dos pasos y con justificante descargable. */
class WithdrawalController extends Controller
{
    private const SESSION = 'store.withdrawal_id';

    public function __construct(private Storefront $storefront, private StoreCart $cart, private StoreWithdrawals $withdrawals) {}

    public function create(Request $request): Response
    {
        $buyer = $this->cart->buyer();
        $reference = $request->query('pedido');

        return Inertia::render('store/withdrawal', [
            'store' => $this->storefront->shared(),
            'initial' => [
                'reference' => is_string($reference) && preg_match('/^[A-Za-z0-9-]{1,60}$/', $reference) ? $reference : '',
                'name' => $buyer?->name ?? '',
                'email' => $buyer?->email ?? '',
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        // Sin enlaces: el acuse reproduce el texto y se envía al correo que se indique.
        $noLinks = 'not_regex:~(https?://|www\.)~i';
        $data = $request->validate([
            'reference' => ['required', 'string', 'max:60', 'regex:/^[A-Za-z0-9 -]+$/'],
            'name' => ['required', 'string', 'max:160', $noLinks],
            'email' => ['required', 'email', 'max:160'],
            'scope' => ['required', Rule::in(['full', 'partial'])],
            'items' => ['nullable', 'required_if:scope,partial', 'string', 'max:1000', $noLinks],
        ], [
            'items.required_if' => __('Tell us which products you want to return.'),
            'not_regex' => __('Links are not allowed here.'),
        ], ['reference' => __('order number'), 'name' => __('name'), 'email' => __('email'), 'items' => __('products')]);
        $withdrawal = $this->withdrawals->submit($data, $this->cart->buyer());
        $request->session()->put(self::SESSION, $withdrawal->id);

        return redirect($this->storefront->base().'/desistir/recibido');
    }

    public function received(Request $request): Response|RedirectResponse
    {
        $withdrawal = $this->current($request);
        if (! $withdrawal) {
            return redirect($this->storefront->base().'/desistir');
        }

        return Inertia::render('store/withdrawal-received', [
            'store' => $this->storefront->shared(),
            'statement' => $withdrawal->statement(),
            'mailedTo' => $withdrawal->acknowledged_at ? $withdrawal->email : null,
        ]);
    }

    public function receipt(Request $request): HttpResponse
    {
        $withdrawal = $this->current($request);
        abort_unless($withdrawal !== null, 404);
        $lines = [
            'JUSTIFICANTE DE DESISTIMIENTO', (string) config('store.name'), '',
            ...array_map(fn (array $row) => $row['label'].': '.$row['value'], $withdrawal->statement()),
            '', 'Número de registro: '.$withdrawal->id,
        ];

        return response(implode("\r\n", $lines)."\r\n", 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="desistimiento-'.$withdrawal->id.'.txt"',
        ]);
    }

    /** Solo el navegador que la presentó puede ver la declaración. */
    private function current(Request $request): ?StoreWithdrawal
    {
        $id = $request->session()->get(self::SESSION);

        return $id ? StoreWithdrawal::find($id) : null;
    }
}
