<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Services\Store\StoreCatalog;
use App\Services\Store\Storefront;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CatalogController extends Controller
{
    public function __construct(private StoreCatalog $catalog, private Storefront $storefront) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'integer'],
            'in_stock' => ['nullable', 'boolean'],
            'sort' => ['nullable', Rule::in(['relevance', 'price_asc', 'price_desc'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $products = $this->catalog->search($filters, $this->storefront->customerType());

        return Inertia::render('store/home', [
            'store' => $this->storefront->shared(),
            'products' => [
                'data' => $products->items(),
                'current_page' => $products->currentPage(),
                'last_page' => $products->lastPage(),
                'total' => $products->total(),
            ],
            'categories' => $this->catalog->categories(),
            'filters' => [
                'q' => $filters['q'] ?? '',
                'category' => isset($filters['category']) ? (int) $filters['category'] : null,
                'in_stock' => (bool) ($filters['in_stock'] ?? false),
                'sort' => $filters['sort'] ?? 'relevance',
            ],
        ]);
    }

    public function show(int $lunarProduct): Response
    {
        $link = $this->catalog->find($lunarProduct);
        abort_unless($link, 404);

        return Inertia::render('store/product', [
            'store' => $this->storefront->shared(),
            'product' => $this->catalog->present($link, $this->storefront->customerType(), detail: true),
        ]);
    }

    public function customerType(Request $request): RedirectResponse
    {
        $data = $request->validate(['customer_type' => ['required', Rule::in(['retail', 'business'])]]);
        $this->storefront->setCustomerType($data['customer_type']);

        return back();
    }
}
