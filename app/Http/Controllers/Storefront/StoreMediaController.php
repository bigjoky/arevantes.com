<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Imagen pública de la tienda (original o miniatura). Hay que conocer el nombre del
 * archivo, que es aleatorio: el número de la imagen no basta.
 */
class StoreMediaController extends Controller
{
    private const TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    public function __invoke(int $media, string $file): StreamedResponse
    {
        $image = Media::query()->where('collection_name', config('lunar.media.collection'))->findOrFail($media);
        abort_unless(in_array($image->mime_type, self::TYPES, true), 404);

        $original = $image->getPathRelativeToRoot();
        $path = null;
        if (hash_equals(basename($original), $file)) {
            $path = $original;
            $disk = $image->disk;
        } else {
            foreach ($image->getMediaConversionNames() as $conversion) {
                $candidate = $image->getPathRelativeToRoot($conversion);
                if (hash_equals(basename($candidate), $file)) {
                    // Las miniaturas se crean en segundo plano: mientras tanto, la original.
                    $ready = $image->hasGeneratedConversion($conversion);
                    $path = $ready ? $candidate : $original;
                    $disk = $ready ? ($image->conversions_disk ?: $image->disk) : $image->disk;
                    break;
                }
            }
        }
        abort_if($path === null || ! Storage::disk($disk)->exists($path), 404);
        $final = basename($path) === $file;

        return Storage::disk($disk)->response($path, $file, [
            'Content-Type' => $image->mime_type,
            'Cache-Control' => $final ? 'public, max-age=31536000, immutable' : 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
