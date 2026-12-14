<?php

namespace App\Services\Inventory;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Fotos del almacén en el disco privado. */
class PrivatePhotos
{
    /** @return array{path: string, name: string, mime_type: string} */
    public function store(UploadedFile $photo, string $directory): array
    {
        $path = $photo->store($directory, config('filesystems.private'));
        if (! is_string($path) || $path === '') {
            throw ValidationException::withMessages(['photo' => __('The photo could not be stored. Please try again.')]);
        }

        return ['path' => $path, 'name' => Str::limit($photo->getClientOriginalName(), 250, ''), 'mime_type' => (string) $photo->getMimeType()];
    }

    /** @param  list<string>  $paths */
    public function delete(array $paths): void
    {
        Storage::disk(config('filesystems.private'))->delete($paths);
    }

    public function response(string $path, string $name, string $mimeType): StreamedResponse
    {
        $disk = Storage::disk(config('filesystems.private'));
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, $name, ['Content-Type' => $mimeType, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
