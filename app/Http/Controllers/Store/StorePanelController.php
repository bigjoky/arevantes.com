<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Gestión de la tienda dentro de Arevantes. Las pantallas de Lunar se muestran en
 * el marco de Arevantes (menú lateral y barra superior propios): el panel se
 * incrusta y pierde su menú y su barra. Ver ECOM-01-UI en el roadmap.
 */
class StorePanelController extends Controller
{
    /** Secciones técnicas de Lunar que pasan a «Configuración de la tienda». */
    public const SETTINGS = [
        ['Apertura', [
            ['/store/opening', 'Preparar la apertura', 'Qué está listo y qué falta para abrir la tienda al público.'],
            ['/store/opening/shipping', 'Envíos y recogida', 'Tarifas a península y Baleares y precio de la recogida.'],
            ['/store/opening/legal', 'Textos legales de la tienda', 'Condiciones de venta y desistimiento que acepta el comprador.'],
        ]],
        ['Ventas', [
            ['customer-groups', 'Grupos de clientes', 'Particulares, empresas y los grupos que reciben precios propios.'],
            ['channels', 'Canales', 'Dónde se vende el catálogo.'],
            ['currencies', 'Monedas', 'Moneda y formato de los precios.'],
            ['languages', 'Idiomas', 'Idiomas de los textos de la tienda.'],
        ]],
        ['Catálogo', [
            ['product-types', 'Tipos de producto', 'Qué atributos tiene cada tipo de artículo.'],
            ['attribute-groups', 'Grupos de atributos', 'Atributos que se rellenan en las fichas.'],
            ['product-options', 'Opciones de producto', 'Tallas, colores y otras opciones de las variantes.'],
            ['collection-groups', 'Grupos de colecciones', 'Agrupaciones del catálogo para navegar.'],
            ['tags', 'Etiquetas', 'Etiquetas para clasificar artículos y pedidos.'],
        ]],
        ['Impuestos', [
            ['taxes', 'Impuestos', 'Zonas, clases y tipos de impuesto que aplica la tienda.'],
        ]],
        ['Panel completo de la tienda', [
            ['orders', 'Pedidos en Lunar', 'Lista técnica de pedidos con todos sus datos.'],
            ['products', 'Artículos en Lunar', 'Variantes, opciones, atributos y precios por cantidad.'],
            ['customers', 'Clientes en Lunar', 'Direcciones y datos completos de los compradores.'],
            ['collection-groups', 'Grupos y árbol de colecciones', 'Subcolecciones y grupos de navegación.'],
            ['brands', 'Marcas', 'Marcas de los artículos.'],
            ['discounts', 'Descuentos avanzados', 'Cupones y condiciones por artículo, marca o cliente.'],
        ]],
        ['Acceso y registro', [
            ['staff', 'Personal', 'Quién entra en el panel de la tienda y con qué permisos.'],
            ['activities', 'Actividad', 'Registro de cambios hechos en la tienda.'],
        ]],
    ];

    /** Entrada histórica «Tienda online»: lleva a la pantalla diaria que corresponda a sus permisos. */
    public function __invoke(): RedirectResponse
    {
        abort_unless(config('store.panel.enabled'), 404);

        return match (true) {
            Gate::allows('manage-store-orders') => redirect()->route('store.web-orders.index'),
            Gate::allows('manage-store-catalog') => redirect()->route('store.products.index'),
            Gate::allows('access-store-panel') => redirect()->route('store.admin.settings'),
            default => abort(403),
        };
    }

    public function show(Request $request, string $path = ''): Response|RedirectResponse
    {
        abort_unless(config('store.panel.enabled'), 404);
        $path = trim($path, '/');
        // El escritorio de Lunar se sustituye por el resumen del mes de Arevantes.
        if ($path === '') {
            return redirect()->route('store.web-orders.summary');
        }
        abort_if(str_contains($path, '..') || preg_match('#[^A-Za-z0-9/_\-.]#', $path), 404);
        $query = $request->getQueryString();

        return Inertia::render('store-admin/show', [
            'src' => '/'.trim((string) config('store.panel.path'), '/').($path === '' ? '' : '/'.$path).($query ? '?'.$query : ''),
            'base' => '/'.trim((string) config('store.panel.path'), '/'),
        ]);
    }

    public function settings(): Response
    {
        abort_unless(config('store.panel.enabled'), 404);

        return Inertia::render('store-admin/settings', [
            'groups' => collect(self::SETTINGS)->map(fn (array $group) => [
                'title' => $group[0],
                'items' => collect($group[1])->map(fn (array $item) => ['href' => str_starts_with($item[0], '/') ? $item[0] : '/store/admin/'.$item[0], 'title' => $item[1], 'description' => $item[2]])->all(),
            ])->all(),
        ]);
    }
}
