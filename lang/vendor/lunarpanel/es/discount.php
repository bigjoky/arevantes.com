<?php

// Rótulos de Lunar en castellano normal y traducciones que faltan en el paquete (solo las claves que cambian).
return [
    'form' => [
        'buy_x_get_y' => [
            'heading' => 'Compra X obtén Y',
        ],
        'amount_off' => [
            'heading' => 'Cantidad descontada',
        ],
        'starts_at' => [
            'label' => 'Fecha de inicio',
        ],
        'ends_at' => [
            'label' => 'Fecha de fin',
        ],
        'minimum_cart_amount' => [
            'label' => 'Monto mínimo del carrito',
        ],
        'min_qty' => [
            'label' => 'Cantidad de producto',
        ],
        'stop' => [
            'helper_text' => 'Cuando se aplica este descuento, se omiten los de menor prioridad. Da prioridades distintas a los descuentos para controlar el orden en que se aplican.',
        ],
    ],
    'table' => [
        'starts_at' => [
            'label' => 'Fecha de inicio',
        ],
        'ends_at' => [
            'label' => 'Fecha de fin',
        ],
        'created_at' => [
            'label' => 'Fecha de creación',
        ],
        'coupon' => [
            'label' => 'Cupón',
        ],
    ],
    'relationmanagers' => [
        'collections' => [
            'actions' => [
                'attach' => [
                    'label' => 'Adjuntar colección',
                ],
            ],
        ],
        'brands' => [
            'actions' => [
                'attach' => [
                    'label' => 'Adjuntar marca',
                ],
            ],
        ],
        'products' => [
            'actions' => [
                'attach' => [
                    'label' => 'Agregar producto',
                ],
            ],
        ],
        'rewards' => [
            'title' => 'Recompensas de productos',
            'actions' => [
                'attach' => [
                    'label' => 'Agregar producto',
                ],
            ],
        ],
        'conditions' => [
            'title' => 'Condiciones de producto',
            'actions' => [
                'attach' => [
                    'label' => 'Agregar producto',
                ],
            ],
        ],
        'productvariants' => [
            'title' => 'Variantes de productos',
            'actions' => [
                'attach' => [
                    'label' => 'Agregar variante de producto',
                ],
            ],
        ],
        'customers' => [
            'title' => 'Clientes',
            'description' => 'Elige a qué clientes se limita este descuento.',
            'actions' => [
                'attach' => [
                    'label' => 'Añadir cliente',
                ],
            ],
            'table' => [
                'name' => [
                    'label' => 'Nombre',
                ],
            ],
        ],
        'collection_conditions' => [
            'title' => 'Condiciones de colección',
            'description' => 'Elige las colecciones que debe cumplir el pedido para que se aplique el descuento.',
            'actions' => [
                'attach' => [
                    'label' => 'Añadir condición',
                ],
            ],
            'table' => [
                'name' => [
                    'label' => 'Nombre',
                ],
            ],
        ],
    ],
];
