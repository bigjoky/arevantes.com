<?php

use App\Services\Store\StoreMediaUrlGenerator;

/*
| Imágenes de la tienda (Lunar usa medialibrary). El resto de opciones son las del
| paquete. En producción el disco local se borra en cada despliegue: van al almacén
| privado permanente y se sirven por la aplicación (StoreMediaController).
*/

return [
    'disk_name' => env('MEDIA_DISK', env('PRIVATE_FILESYSTEM_DISK', 'local')),
    'url_generator' => StoreMediaUrlGenerator::class,
];
