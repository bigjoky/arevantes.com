<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        ['Acceso y registro', [
            ['staff', 'Personal', 'Quién entra en el panel de la tienda y con qué permisos.'],
            ['activities', 'Actividad', 'Registro de cambios hechos en la tienda.'],
        ]],
    ];

    /** Entrada histórica «Tienda online»: lleva a los pedidos dentro de Arevantes. */
    public function __invoke(): RedirectResponse
    {
        abort_unless(config('store.panel.enabled'), 404);

        return redirect()->route('store.admin', ['path' => 'orders']);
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
                'items' => collect($group[1])->map(fn (array $item) => ['href' => '/store/admin/'.$item[0], 'title' => $item[1], 'description' => $item[2]])->all(),
            ])->all(),
        ]);
    }
}
