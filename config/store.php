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

    // TPV virtual Redsys (fase 3). Sin código de comercio y clave, el pago no se
    // ofrece. Las claves reales se configuran en el servidor, nunca en el repositorio.
    // Factura simplificada para particulares hasta este importe con IVA (RD 1619/2012,
    // art. 4: 3.000 € en ventas al por menor). Por encima se exige el NIF.
    'simplified_invoice_limit' => (float) env('STORE_SIMPLIFIED_INVOICE_LIMIT', 3000),

    'redsys' => [
        'environment' => env('STORE_REDSYS_ENV', 'test') === 'live' ? 'live' : 'test',
        'merchant_code' => env('STORE_REDSYS_MERCHANT_CODE'),
        'terminal' => env('STORE_REDSYS_TERMINAL', '1'),
        'secret' => env('STORE_REDSYS_SECRET'),
        'merchant_name' => env('STORE_REDSYS_MERCHANT_NAME', 'Suministros Arevantes'),
        // Bizum solo si el comercio lo tiene contratado con su banco.
        'bizum' => (bool) env('STORE_REDSYS_BIZUM', false),
    ],

    // Stripe Checkout (página de pago alojada en Stripe: tarjeta, Apple Pay y Google
    // Pay). Convive con Redsys: el comprador elige. Sin clave secreta no se ofrece.
    // El entorno lo marca la clave (sk_test_… o sk_live_…). Las claves, solo en el servidor.
    'stripe' => [
        'secret' => env('STORE_STRIPE_SECRET'),
        'webhook_secret' => env('STORE_STRIPE_WEBHOOK_SECRET'),
    ],

    'panel' => [
        'enabled' => (bool) env('STORE_PANEL_ENABLED', true),
        'path' => 'lunar',
    ],
];
