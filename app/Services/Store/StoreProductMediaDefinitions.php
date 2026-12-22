<?php

namespace App\Services\Store;

use Lunar\Base\StandardMediaDefinitions;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\MediaCollections\MediaCollection;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/** Fotos de artículo: una sola miniatura, creada al momento, para catálogo, carrito y listas. */
class StoreProductMediaDefinitions extends StandardMediaDefinitions
{
    public function registerMediaConversions(HasMedia $model, ?Media $media = null): void
    {
        $model->addMediaConversion('small')
            ->fit(Fit::Fill, 600, 600)
            ->background('#FFF')
            ->quality(80)
            ->keepOriginalImageFormat()
            ->nonQueued();
    }

    /** Lunar añade tres tamaños más que esta tienda no usa. */
    protected function registerCollectionConversions(MediaCollection $collection, HasMedia $model): void {}
}
