<?php

namespace App\Http\Controllers;

use App\Models\ProductBrand;
use App\Services\ProductBrands;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Marcas del catálogo: nombre, logotipo, unir y borrar. */
class ProductBrandController extends Controller
{
    private const NAME = ['required', 'string', 'max:120'];

    private const LOGO_TYPES = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];

    public function __construct(private ProductBrands $brands) {}

    public function index(Request $request): Response
    {
        $search = trim((string) ($request->validate(['search' => ['nullable', 'string', 'max:100']])['search'] ?? ''));

        return Inertia::render('supply/brands', [
            'brands' => ProductBrand::withCount('products')->when($search !== '', fn ($query) => $query->whereSearch('name', $search))
                ->orderBy('name')->get()->map(fn (ProductBrand $brand) => [
                    'id' => $brand->id, 'name' => $brand->name, 'logo' => $brand->logoUrl(), 'products' => $brand->products_count,
                ]),
            'options' => ProductBrand::orderBy('name')->get(['id', 'name']),
            'filters' => ['search' => $search],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->brands->create($request->validate(['name' => self::NAME])['name']);

        return $this->done(__('Brand created.'));
    }

    public function update(Request $request, ProductBrand $brand): RedirectResponse
    {
        $this->brands->rename($brand, $request->validate(['name' => self::NAME])['name']);

        return $this->done(__('Brand renamed.'));
    }

    public function merge(Request $request, ProductBrand $brand): RedirectResponse
    {
        $data = $request->validate(['into' => ['required', 'integer', Rule::exists('product_brands', 'id')]]);
        $this->brands->merge($brand, ProductBrand::findOrFail($data['into']));

        return $this->done(__('Brands merged.'));
    }

    public function destroy(ProductBrand $brand): RedirectResponse
    {
        $this->brands->delete($brand);

        return $this->done(__('Brand deleted.'));
    }

    public function storeLogo(Request $request, ProductBrand $brand): RedirectResponse
    {
        $data = $request->validate(['logo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048']]);
        $this->brands->setLogo($brand, $data['logo']);

        return $this->done(__('Logo saved.'));
    }

    public function destroyLogo(ProductBrand $brand): RedirectResponse
    {
        $this->brands->removeLogo($brand);

        return $this->done(__('Logo removed.'));
    }

    /** Público: lo muestra la tienda. Hay que conocer el nombre aleatorio del archivo. */
    public function logo(ProductBrand $brand, string $file): StreamedResponse
    {
        $type = self::LOGO_TYPES[pathinfo((string) $brand->logo_path, PATHINFO_EXTENSION)] ?? null;
        abort_unless($type && hash_equals(basename($brand->logo_path), $file) && Storage::disk($brand->logo_disk)->exists($brand->logo_path), 404);

        return Storage::disk($brand->logo_disk)->response($brand->logo_path, $file, [
            'Content-Type' => $type,
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function done(string $message): RedirectResponse
    {
        return back()->with('toast', ['type' => 'success', 'message' => $message]);
    }
}
