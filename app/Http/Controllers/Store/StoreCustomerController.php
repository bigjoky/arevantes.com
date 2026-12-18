<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\Store\StoreBuyer;
use App\Services\Store\StoreBusinessAccess;
use App\Services\Store\StorePanelAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Lunar\Models\Order;

/** Compradores de la tienda online y su cuenta de empresa, desde Arevantes. */
class StoreCustomerController extends Controller
{
    public const FILTERS = ['pending', 'business', 'retail', 'all'];

    public function index(Request $request): Response
    {
        $data = $request->validate(['filter' => ['nullable', Rule::in(self::FILTERS)], 'search' => ['nullable', 'string', 'max:100']]);
        $search = trim((string) ($data['search'] ?? ''));
        // Sin distinguir mayúsculas también en PostgreSQL.
        $like = '%'.mb_strtolower($search).'%';
        $buyers = StoreBuyer::query()->with('customer.customerGroups')->latest('id')
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->whereRaw('lower(name) like ?', [$like])->orWhereRaw('lower(company_name) like ?', [$like])
                ->orWhereRaw('lower(email) like ?', [$like])->orWhereRaw('lower(tax_identifier) like ?', [$like])))
            ->limit(500)->get();
        $orders = Order::query()->whereNotNull('placed_at')->whereIn('customer_id', $buyers->pluck('lunar_customer_id')->filter())
            ->selectRaw('customer_id, count(*) as orders, sum(total) as total')->groupBy('customer_id')->get()->keyBy('customer_id');
        $rows = $buyers->map(fn (StoreBuyer $buyer) => [
            'id' => $buyer->id,
            'name' => $buyer->name,
            'company_name' => $buyer->company_name,
            'tax_identifier' => $buyer->tax_identifier,
            'email' => $buyer->email,
            'phone' => $buyer->phone,
            'requested' => $buyer->customer_type === 'business',
            'business' => $buyer->isBusiness(),
            'notified_at' => $buyer->business_notified_at?->toIso8601String(),
            'has_customer' => $buyer->lunar_customer_id !== null,
            'orders' => (int) ($orders->get($buyer->lunar_customer_id)?->orders ?? 0),
            'spent' => (int) ($orders->get($buyer->lunar_customer_id)?->total ?? 0) / 100,
            'created_at' => $buyer->created_at?->toIso8601String(),
            'panel_url' => $buyer->lunar_customer_id ? StorePanelAccess::link('customers/'.$buyer->lunar_customer_id.'/edit') : null,
        ]);
        $groups = [
            'pending' => $rows->filter(fn ($row) => $row['requested'] && ! $row['business']),
            'business' => $rows->where('business', true),
            'retail' => $rows->filter(fn ($row) => ! $row['requested'] && ! $row['business']),
            'all' => $rows,
        ];
        $filter = $data['filter'] ?? ($groups['pending']->isNotEmpty() ? 'pending' : 'all');

        return Inertia::render('store-customers/index', [
            'customers' => $groups[$filter]->values()->take(200)->all(),
            'counts' => collect($groups)->map->count()->all(),
            'filter' => $filter,
            'search' => $search,
            'mailEnabled' => (bool) config('automation.approved.store_customer_mail'),
        ]);
    }

    public function grant(int $buyer, StoreBusinessAccess $access): RedirectResponse
    {
        $notified = $access->grant(StoreBuyer::findOrFail($buyer));

        Inertia::flash('toast', ['type' => 'success', 'message' => $notified
            ? 'Cuenta de empresa concedida. Se le ha enviado el aviso por correo.'
            : 'Cuenta de empresa concedida. El aviso por correo no sale mientras los correos a clientes estén desactivados.']);

        return back();
    }

    public function revoke(int $buyer, StoreBusinessAccess $access): RedirectResponse
    {
        $access->revoke(StoreBuyer::findOrFail($buyer));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Cuenta de empresa retirada: vuelve a ver precios con IVA.']);

        return back();
    }
}
