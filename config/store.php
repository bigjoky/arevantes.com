<?php

/*
| Tienda online «Suministros Arevantes» (Lunar). Ver docs/ecommerce-lunar-plan.md.
| El escaparate público queda apagado mientras `enabled` sea false; el panel de
| catálogo para el personal autorizado está disponible para preparar la apertura.
*/

return [
    'enabled' => (bool) env('STORE_ENABLED', false),

    'domain' => env('STORE_DOMAIN', 'ecommerce.arevantes.com'),

    'name' => 'Suministros Arevantes',

    // Códigos de almacén cuyo stock se vende en la web (separados por comas).
    // Vacío: el almacén por defecto de Arevantes.
    'warehouses' => env('STORE_WAREHOUSES', ''),

    'panel' => [
        'enabled' => (bool) env('STORE_PANEL_ENABLED', true),
        'path' => 'lunar',
    ],
];
