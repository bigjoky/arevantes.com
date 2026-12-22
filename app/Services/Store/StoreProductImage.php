<?php

namespace App\Services\Store;

use GdImage;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Imagick;
use Lunar\Models\Product;
use RuntimeException;
use Spatie\MediaLibrary\Conversions\FileManipulator;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

/**
 * Deja todas las fotos de artículo iguales: cuadradas, del mismo tamaño, con el
 * artículo entero y centrado sobre blanco, y comprimidas en WebP sin metadatos.
 */
class StoreProductImage
{
    public const SIZE = 1200;

    /** Marca de las fotos ya preparadas, para no comprimirlas dos veces. */
    public const PROPERTY = 'store_format';

    public const FORMAT = 'square-1200';

    /** Con fondo blanco, el lado mayor del artículo ocupa siempre esta parte del cuadro. */
    private const FILL = 0.88;

    private const QUALITY = 82;

    private const MAX_PIXELS = 50_000_000;

    /** GD ocupa 4 bytes por píxel; por encima de esto, la reducción la hace Imagick con la memoria acotada. */
    private const GD_PIXELS = 8_000_000;

    private const IMAGICK_MEMORY = 32 * 1024 * 1024;

    private const WORKING_SIZE = 2400;

    private const WHITE = 244;

    /** @return string la foto preparada, en WebP */
    public function encode(string $contents): string
    {
        $info = @getimagesizefromstring($contents);
        if (! $info || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw new RuntimeException('The image could not be read.');
        }
        if ($info[0] * $info[1] > self::MAX_PIXELS) {
            throw new RuntimeException('The image has too many pixels.');
        }

        $type = $info[2];
        $orientation = $this->orientation($contents, $type);
        if ($info[0] * $info[1] > self::GD_PIXELS && extension_loaded('imagick')) {
            $contents = $this->shrink($contents);
            $info = getimagesizefromstring($contents);
        }

        $source = @imagecreatefromstring($contents);
        if (! $source) {
            throw new RuntimeException('The image could not be decoded.');
        }

        // Se reduce sobre blanco antes de girar: así las transparencias no salen negras y cuesta menos memoria.
        $scale = min(1, self::WORKING_SIZE / max($info[0], $info[1]));
        $image = $this->canvas(max(1, (int) round($info[0] * $scale)), max(1, (int) round($info[1] * $scale)));
        imagecopyresampled($image, $source, 0, 0, 0, 0, imagesx($image), imagesy($image), $info[0], $info[1]);
        unset($source, $contents);
        $image = $this->orient($image, $orientation);

        // La segunda medida, ya sobre la zona encontrada, afina el borde de los artículos que salen pequeños.
        $box = $this->articleBox($image, [0, 0, imagesx($image), imagesy($image)]);
        $box = $box ? ($this->articleBox($image, $box) ?? $box) : null;
        if ($box) {
            $this->whiten($image);
        }
        $side = $box ? self::SIZE * self::FILL : self::SIZE;
        $box ??= [0, 0, imagesx($image), imagesy($image)];
        [$left, $top, $width, $height] = $box;
        $ratio = $side / max($width, $height);
        $targetWidth = max(1, (int) round($width * $ratio));
        $targetHeight = max(1, (int) round($height * $ratio));

        $target = $this->canvas(self::SIZE, self::SIZE);
        imagecopyresampled(
            $target, $image,
            intdiv(self::SIZE - $targetWidth, 2), intdiv(self::SIZE - $targetHeight, 2), $left, $top,
            $targetWidth, $targetHeight, $width, $height,
        );

        ob_start();
        $encoded = imagewebp($target, null, self::QUALITY);
        $result = (string) ob_get_clean();
        if (! $encoded || $result === '') {
            throw new RuntimeException('The image could not be encoded.');
        }

        return $result;
    }

    public function isPrepared(Media $media): bool
    {
        return $media->getCustomProperty(self::PROPERTY) === self::FORMAT;
    }

    /** Foto recién adjuntada desde el panel de la tienda: se prepara antes de crear su miniatura. */
    public function prepareAdded(Media $media): void
    {
        if ($media->collection_name !== config('lunar.media.collection') || $this->isPrepared($media) || ! $media->model instanceof Product) {
            return;
        }
        try {
            $this->replaceFile($media);
        } catch (Throwable $exception) {
            // La foto original sigue siendo válida: se queda como está.
            report($exception);
        }
    }

    /** Prepara una foto que ya estaba en la tienda. El archivo original se conserva junto al nuevo. */
    public function prepareExisting(Media $media): void
    {
        $old = collect($media->getMediaConversionNames())
            ->map(fn (string $name) => $media->getPathRelativeToRoot($name))->all();
        $this->replaceFile($media);
        Storage::disk($media->conversions_disk ?: $media->disk)->delete($old);
        app(FileManipulator::class)->createDerivedFiles($media);
    }

    private function replaceFile(Media $media): void
    {
        $disk = Storage::disk($media->disk);
        $path = $media->getPathRelativeToRoot();
        $contents = $this->encode((string) $disk->get($path));
        $name = Str::random(24).'.webp';
        if (! $disk->put(ltrim(dirname($path).'/'.$name, './'), $contents)) {
            throw new RuntimeException('The prepared image could not be saved.');
        }
        $media->setCustomProperty('original_file', $media->file_name);
        $media->setCustomProperty(self::PROPERTY, self::FORMAT);
        // En silencio: al cambiar el nombre, la biblioteca movería el archivo original.
        $media->forceFill([
            'file_name' => $name, 'mime_type' => 'image/webp', 'size' => strlen($contents), 'generated_conversions' => [],
        ])->saveQuietly();
    }

    /**
     * Zona que ocupa el artículo cuando el fondo es blanco o transparente; null si
     * la foto tiene otro fondo (entonces se muestra entera, sin quitarle nada).
     *
     * @param  array{int, int, int, int}  $area  zona donde buscar
     * @return array{int, int, int, int}|null izquierda, arriba, ancho y alto
     */
    private function articleBox(GdImage $image, array $area): ?array
    {
        [$areaLeft, $areaTop, $areaWidth, $areaHeight] = $area;
        $scale = min(1, 400 / max($areaWidth, $areaHeight));
        $width = max(1, (int) round($areaWidth * $scale));
        $height = max(1, (int) round($areaHeight * $scale));
        $small = $this->canvas($width, $height);
        imagecopyresampled($small, $image, 0, 0, $areaLeft, $areaTop, $width, $height, $areaWidth, $areaHeight);

        foreach ([[0, 0], [$width - 1, 0], [0, $height - 1], [$width - 1, $height - 1]] as [$x, $y]) {
            if (! $this->isWhite($small, $x, $y)) {
                return null;
            }
        }

        [$left, $top, $right, $bottom] = [$width, $height, -1, -1];
        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                if (! $this->isWhite($small, $x, $y)) {
                    $left = min($left, $x);
                    $right = max($right, $x);
                    $top = min($top, $y);
                    $bottom = $y;
                }
            }
        }
        if ($right < 0) {
            return null;
        }

        // Un punto de margen por cada lado, para no comerse el borde al volver al tamaño real.
        $left = (int) floor(max(0, $left - 1) / $scale);
        $top = (int) floor(max(0, $top - 1) / $scale);
        $right = min($areaWidth, (int) ceil(($right + 2) / $scale));
        $bottom = min($areaHeight, (int) ceil(($bottom + 2) / $scale));

        return [$areaLeft + $left, $areaTop + $top, max(1, $right - $left), max(1, $bottom - $top)];
    }

    /** Un fondo blanco roto dejaría un recuadro tenue sobre el blanco: se aclara lo que le falte. */
    private function whiten(GdImage $image): void
    {
        $right = imagesx($image) - 1;
        $bottom = imagesy($image) - 1;
        $missing = [0, 0, 0];
        foreach ([[0, 0], [$right, 0], [0, $bottom], [$right, $bottom]] as [$x, $y]) {
            $color = imagecolorat($image, $x, $y);
            foreach ([16, 8, 0] as $channel => $shift) {
                $missing[$channel] = max($missing[$channel], min(255 - self::WHITE, 255 - (($color >> $shift) & 0xFF)));
            }
        }
        if (array_sum($missing) > 0) {
            imagefilter($image, IMG_FILTER_COLORIZE, ...$missing);
        }
    }

    private function isWhite(GdImage $image, int $x, int $y): bool
    {
        $color = imagecolorat($image, $x, $y);

        return min(($color >> 16) & 0xFF, ($color >> 8) & 0xFF, $color & 0xFF) >= self::WHITE;
    }

    private function canvas(int $width, int $height): GdImage
    {
        $canvas = imagecreatetruecolor($width, $height);
        // Un rectángulo y no `imagefill`, que reserva casi 20 MB más.
        imagefilledrectangle($canvas, 0, 0, $width - 1, $height - 1, (int) imagecolorallocate($canvas, 255, 255, 255));

        return $canvas;
    }

    /**
     * Reduce una foto grande sin tenerla entera en memoria: los JPG se leen ya
     * reducidos y, en el resto, lo que pasa del tope se trabaja en disco.
     */
    private function shrink(string $contents): string
    {
        $limits = [Imagick::RESOURCETYPE_MEMORY, Imagick::RESOURCETYPE_MAP];
        $previous = array_map(fn (int $type) => Imagick::getResourceLimit($type), $limits);
        foreach ($limits as $type) {
            Imagick::setResourceLimit($type, self::IMAGICK_MEMORY);
        }
        try {
            $image = new Imagick;
            $image->setOption('jpeg:size', self::WORKING_SIZE.'x'.self::WORKING_SIZE);
            $image->readImageBlob($contents);
            // `scaleImage` recorre la foto fila a fila: con parte en disco es mucho más rápido que otros métodos.
            $image->scaleImage(self::WORKING_SIZE, self::WORKING_SIZE, true);
            $image->setImageDepth(8);
            $image->setImageFormat('png');
            $image->setOption('png:compression-level', '1');
            $result = $image->getImageBlob();
            $image->clear();

            return $result;
        } finally {
            foreach ($limits as $index => $type) {
                Imagick::setResourceLimit($type, (int) $previous[$index]);
            }
        }
    }

    /** Las fotos de móvil guardan el giro en los metadatos, que aquí se pierden. */
    private function orientation(string $contents, int $type): int
    {
        if ($type !== IMAGETYPE_JPEG || ! function_exists('exif_read_data')) {
            return 1;
        }
        $stream = fopen('php://temp', 'r+b');
        fwrite($stream, $contents);
        rewind($stream);
        $orientation = (int) (@exif_read_data($stream)['Orientation'] ?? 1);
        fclose($stream);

        return $orientation;
    }

    private function orient(GdImage $image, int $orientation): GdImage
    {
        if (in_array($orientation, [2, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        } elseif ($orientation === 4) {
            imageflip($image, IMG_FLIP_VERTICAL);
        }
        $angle = match ($orientation) {
            3 => 180, 6, 7 => -90, 5, 8 => 90, default => 0,
        };

        return $angle === 0 ? $image : (imagerotate($image, $angle, 0) ?: $image);
    }
}
