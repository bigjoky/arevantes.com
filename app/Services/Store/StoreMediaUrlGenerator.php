<?php

namespace App\Services\Store;

use Spatie\MediaLibrary\Support\UrlGenerator\DefaultUrlGenerator;

/** Las imágenes de la tienda se guardan en un disco privado: su URL pasa por la aplicación. */
class StoreMediaUrlGenerator extends DefaultUrlGenerator
{
    public function getUrl(): string
    {
        return $this->versionUrl(route('store-media.show', [
            'media' => $this->media->getKey(),
            'file' => basename($this->getPathRelativeToRoot()),
        ]));
    }
}
