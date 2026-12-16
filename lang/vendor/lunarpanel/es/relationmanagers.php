<?php

// Rótulos de Lunar en castellano normal y traducciones que faltan en el paquete (solo las claves que cambian).
return [
    'customer_groups' => [
        'title' => 'Grupos de clientes',
        'actions' => [
            'attach' => [
                'label' => 'Adjuntar grupo de clientes',
            ],
        ],
        'form' => [
            'starts_at' => [
                'label' => 'Fecha de inicio',
            ],
            'ends_at' => [
                'label' => 'Fecha de finalización',
            ],
        ],
        'table' => [
            'starts_at' => [
                'label' => 'Fecha de inicio',
            ],
            'ends_at' => [
                'label' => 'Fecha de finalización',
            ],
        ],
    ],
    'channels' => [
        'actions' => [
            'attach' => [
                'label' => 'Programar otro canal',
            ],
        ],
        'form' => [
            'starts_at' => [
                'label' => 'Fecha de inicio',
            ],
            'ends_at' => [
                'label' => 'Fecha de finalización',
            ],
        ],
        'table' => [
            'starts_at' => [
                'label' => 'Fecha de inicio',
            ],
            'ends_at' => [
                'label' => 'Fecha de finalización',
            ],
        ],
    ],
    'medias' => [
        'actions' => [
            'create' => [
                'label' => 'Crear medio',
            ],
            'attach' => [
                'label' => 'Añadir imagen',
            ],
            'detach' => [
                'label' => 'Quitar',
            ],
        ],
        'all_media_attached' => 'No quedan imágenes del producto por añadir',
        'variant_description' => 'Añade imágenes del producto a esta variante',
    ],
    'customer_group_pricing' => [
        'title' => 'Precios de grupo de clientes',
        'table' => [
            'heading' => 'Precios de grupo de clientes',
            'actions' => [
                'create' => [
                    'label' => 'Agregar precio de grupo de clientes',
                    'modal' => [
                        'heading' => 'Crear precio de grupo de clientes',
                    ],
                ],
            ],
        ],
    ],
    'pricing' => [
        'table' => [
            'heading' => 'Descuentos por cantidad',
            'actions' => [
                'create' => [
                    'label' => 'Agregar descuento por cantidad',
                ],
            ],
            'customer_group' => [
                'label' => 'Grupo de clientes',
            ],
            'min_quantity' => [
                'label' => 'Cantidad mínima',
            ],
        ],
        'form' => [
            'customer_group_id' => [
                'label' => 'Grupo de clientes',
            ],
            'min_quantity' => [
                'label' => 'Cantidad mínima',
            ],
            'compare_price' => [
                'label' => 'Precio comparativo',
            ],
            'basePrices' => [
                'form' => [
                    'compare_price' => [
                        'label' => 'Precio comparativo',
                    ],
                    'price' => [
                        'sync_price' => 'El precio se sincroniza con la moneda predeterminada.',
                    ],
                ],
            ],
        ],
    ],
    'tax_rate_amounts' => [
        'table' => [
            'tax_class' => [
                'label' => 'Clase impositiva',
            ],
        ],
    ],
];
