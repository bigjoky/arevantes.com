<?php

/*
| Tienda online «Suministros Arevantes» (Lunar). Ver docs/ecommerce-lunar-plan.md.
| El escaparate público queda apagado mientras `enabled` sea false; el panel de
| catálogo para el personal autorizado está disponible para preparar la apertura.
*/

return [
    'enabled' => (bool) env('STORE_ENABLED', false),

    // Producción: ecommerce.arevantes.com. Sin dominio, el escaparate se sirve
    // bajo `path` en la misma instancia (desarrollo en localhost:8000).
    'domain' => env('STORE_DOMAIN') ?: null,

    'path' => env('STORE_PATH', 'tienda'),

    'name' => 'Suministros Arevantes',

    // Códigos de almacén cuyo stock se vende en la web (separados por comas).
    // Vacío: el almacén por defecto de Arevantes.
    'warehouses' => env('STORE_WAREHOUSES', ''),

    // Tarifas de envío en euros con IVA incluido. Sin valor, la opción no se ofrece.
    'shipping' => [
        'peninsula' => env('STORE_SHIPPING_PENINSULA'),
        'baleares' => env('STORE_SHIPPING_BALEARES'),
        'pickup' => env('STORE_PICKUP_PRICE'),
    ],

    'panel' => [
        'enabled' => (bool) env('STORE_PANEL_ENABLED', true),
        'path' => 'lunar',
    ],
];
