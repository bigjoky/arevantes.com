<?php

namespace App\Console\Commands;

use App\Services\Store\StoreProductImage;
use Illuminate\Console\Command;
use Lunar\Models\Product;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

class StorePrepareImages extends Command
{
    protected $signature = 'store:prepare-images {--dry-run : Solo cuenta las fotos pendientes}';

    protected $description = 'Deja las fotos de artículo que ya estaban en la tienda con el mismo formato que las nuevas (conserva el original)';

    public function handle(StoreProductImage $images): int
    {
        $pending = Media::query()->where('collection_name', config('lunar.media.collection'))
            ->where('model_type', (new Product)->getMorphClass())->orderBy('id')->get()
            ->reject(fn (Media $media) => $images->isPrepared($media));
        if ($this->option('dry-run')) {
            $this->components->info("Fotos pendientes: {$pending->count()}.");

            return self::SUCCESS;
        }

        $failed = 0;
        foreach ($pending as $media) {
            try {
                $images->prepareExisting($media);
            } catch (Throwable $exception) {
                $failed++;
                $this->components->warn("Foto {$media->id}: {$exception->getMessage()}");
            }
        }
        $this->components->info('Fotos preparadas: '.($pending->count() - $failed).". Con error: {$failed}.");

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
