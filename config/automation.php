<?php

return [
    // Explicit operator approval is required; this file never activates production.
    'approved' => [
        'push' => (bool) env('OPS_PUSH_APPROVED', false),
        'arevia' => (bool) env('OPS_AREVIA_APPROVED', false),
        // Conciliación nocturna del stock web de la tienda (sin servicios externos).
        'store_stock' => (bool) env('STORE_STOCK_SYNC_APPROVED', false),
        // Correo al comprador cuando se le concede la cuenta de empresa.
        'store_customer_mail' => (bool) env('STORE_CUSTOMER_MAIL_APPROVED', false),
        // Listas diarias de recuento de existencias.
        'stock_counts' => (bool) env('OPS_STOCK_COUNTS_APPROVED', false),
        // Búsqueda diaria de los festivos publicados en el BOE y en festivos.io.
        'holidays' => (bool) env('OPS_HOLIDAYS_APPROVED', false),
        'geocode' => (bool) env('OPS_GEOCODE_APPROVED', false),
    ],
    'max_age_seconds' => ['push' => 600, 'arevia' => 900, 'geocode' => 3600],
    'scheduler_profile' => env('OPS_SCHEDULER_PROFILE', 'disabled'),
];
