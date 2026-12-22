<?php

use App\Services\Store\StoreProductMediaDefinitions;
use Lunar\Base\StandardMediaDefinitions;

// Igual que en Lunar, salvo la miniatura de las fotos de artículo.
return [
    'definitions' => [
        'asset' => StandardMediaDefinitions::class,
        'brand' => StandardMediaDefinitions::class,
        'collection' => StandardMediaDefinitions::class,
        'product' => StoreProductMediaDefinitions::class,
        'product-option' => StandardMediaDefinitions::class,
        'product-option-value' => StandardMediaDefinitions::class,
    ],
    'collection' => 'images',
    'fallback' => [
        'url' => env('FALLBACK_IMAGE_URL', null),
        'path' => env('FALLBACK_IMAGE_PATH', null),
    ],
];
