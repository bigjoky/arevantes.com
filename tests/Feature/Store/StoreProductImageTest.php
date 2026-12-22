<?php

namespace Tests\Feature\Store;

use App\Services\Store\StoreImageTooLarge;
use App\Services\Store\StoreProductImage;
use App\Services\Store\StoreSetup;
use GdImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Lunar\FieldTypes\Text;
use Lunar\FieldTypes\TranslatedText;
use Lunar\Models\Product;
use Lunar\Models\ProductType;
use RuntimeException;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Tests\TestCase;

class StoreProductImageTest extends TestCase
{
    use RefreshDatabase;

    public function test_photos_of_any_shape_end_up_with_the_same_size_and_proportion(): void
    {
        $images = app(StoreProductImage::class);
        // [ancho, alto, recuadro del artículo, formato]
        $cases = [
            [2400, 1000, [100, 100, 1000, 800], 'jpeg'],
            [600, 1800, [200, 1000, 300, 240], 'png'],
            [400, 400, [0, 40, 400, 320], 'webp'],
        ];
        foreach ($cases as [$width, $height, $box, $format]) {
            $result = imagecreatefromstring($images->encode($this->photo($width, $height, $box, $format)));
            $this->assertSame([1200, 1200], [imagesx($result), imagesy($result)]);
            [$left, $top, $right, $bottom] = $this->bounds($result);
            // El artículo ocupa siempre lo mismo, sigue centrado y no se deforma (5:4).
            $this->assertEqualsWithDelta(1056, $right - $left, 30);
            $this->assertEqualsWithDelta(845, $bottom - $top, 30);
            $this->assertEqualsWithDelta(600, ($left + $right) / 2, 12);
            $this->assertEqualsWithDelta(600, ($top + $bottom) / 2, 12);
        }
    }

    public function test_a_photo_with_its_own_background_is_shown_whole_and_transparency_turns_white(): void
    {
        $images = app(StoreProductImage::class);
        $scene = imagecreatetruecolor(800, 400);
        imagefill($scene, 0, 0, imagecolorallocate($scene, 60, 90, 120));
        $result = imagecreatefromstring($images->encode($this->bytes($scene, 'jpeg')));
        [$left, $top, $right, $bottom] = $this->bounds($result);
        $this->assertEqualsWithDelta(1200, $right - $left, 4);
        $this->assertEqualsWithDelta(600, $bottom - $top, 6);

        // Un fondo blanco roto pasa a blanco puro, sin recuadro alrededor.
        $grey = imagecreatetruecolor(500, 900);
        imagefill($grey, 0, 0, imagecolorallocate($grey, 249, 249, 247));
        imagefilledellipse($grey, 250, 400, 300, 300, imagecolorallocate($grey, 40, 60, 80));
        $result = imagecreatefromstring($images->encode($this->bytes($grey, 'png')));
        $this->assertGreaterThanOrEqual(0xFD, imagecolorat($result, 90, 90) & 0xFF);

        $clear = imagecreatetruecolor(500, 500);
        imagealphablending($clear, false);
        imagesavealpha($clear, true);
        imagefill($clear, 0, 0, imagecolorallocatealpha($clear, 0, 0, 0, 127));
        imagefilledrectangle($clear, 200, 200, 300, 300, imagecolorallocate($clear, 200, 30, 30));
        $result = imagecreatefromstring($images->encode($this->bytes($clear, 'png')));
        $this->assertGreaterThan(0xF0F0F0, imagecolorat($result, 5, 5));
        $this->assertLessThan(0xF00000, imagecolorat($result, 600, 600));
    }

    public function test_the_rotation_of_a_phone_photo_is_applied(): void
    {
        $photo = imagecreatetruecolor(400, 200);
        imagefill($photo, 0, 0, imagecolorallocate($photo, 20, 20, 200));
        imagefilledrectangle($photo, 0, 0, 199, 199, imagecolorallocate($photo, 200, 20, 20));
        $jpeg = $this->bytes($photo, 'jpeg');
        // Orientación 6: hay que girarla 90° a la derecha, así que lo de la izquierda queda arriba.
        $exif = "Exif\0\0MM\0*\0\0\0\x08\0\x01\x01\x12\0\x03\0\0\0\x01\0\x06\0\0\0\0\0\0";
        $jpeg = substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
        $result = imagecreatefromstring(app(StoreProductImage::class)->encode($jpeg));
        [$left, $top, $right, $bottom] = $this->bounds($result);
        $this->assertGreaterThan($right - $left, $bottom - $top);
        $this->assertGreaterThan(150, (imagecolorat($result, 600, 200) >> 16) & 0xFF);
        $this->assertGreaterThan(150, imagecolorat($result, 600, 1000) & 0xFF);
    }

    public function test_an_unreadable_file_is_rejected(): void
    {
        $this->expectException(RuntimeException::class);
        app(StoreProductImage::class)->encode('esto no es una foto');
    }

    public function test_photos_from_the_panel_and_existing_ones_are_prepared_keeping_the_original(): void
    {
        Storage::fake(config('media-library.disk_name'));
        app(StoreSetup::class)->ensure();
        $product = Product::create(['product_type_id' => ProductType::firstOrFail()->id, 'status' => 'published',
            'attribute_data' => collect(['name' => new TranslatedText(collect(['es' => new Text('Diferencial')]))])]);
        $photo = $this->photo(900, 500, [100, 100, 250, 200], 'jpeg');
        $disk = Storage::disk(config('media-library.disk_name'));

        // Adjuntada desde el panel de la tienda, sin pasar por Arevantes.
        $panel = $product->addMediaFromString($photo)->usingFileName('panel.jpg')->toMediaCollection('images')->fresh();
        $this->assertSame('image/webp', $panel->mime_type);
        $this->assertSame([1200, 1200], array_slice(getimagesizefromstring($disk->get($panel->getPathRelativeToRoot())), 0, 2));
        $this->assertSame([600, 600], array_slice(getimagesizefromstring($disk->get($panel->getPathRelativeToRoot('small'))), 0, 2));

        // Una anterior a esta función: el archivo original, sin marcar.
        $folder = dirname($panel->getPathRelativeToRoot());
        $disk->put($folder.'/antigua.jpg', $photo);
        $panel->forceFill(['file_name' => 'antigua.jpg', 'mime_type' => 'image/jpeg', 'custom_properties' => ['primary' => true]])->saveQuietly();
        $this->artisan('store:prepare-images', ['--dry-run' => true])->expectsOutputToContain('pendientes: 1')->assertSuccessful();
        $this->assertSame('antigua.jpg', $panel->fresh()->file_name);
        $this->artisan('store:prepare-images')->assertSuccessful();
        $old = $panel->fresh();
        $this->assertTrue($old->getCustomProperty('primary'));
        $this->assertSame('antigua.jpg', $old->getCustomProperty('original_file'));
        $this->assertSame($photo, $disk->get($folder.'/antigua.jpg'));
        $this->get($old->getUrl())->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->get($old->getUrl('small'))->assertOk()->assertHeader('Cache-Control', 'immutable, max-age=31536000, public');
        // El original no se publica y repetirlo no cambia nada.
        $this->get('/imagenes-tienda/'.$old->id.'/antigua.jpg')->assertNotFound();
        $this->artisan('store:prepare-images')->assertSuccessful();
        $this->assertSame($old->file_name, $panel->fresh()->file_name);
    }

    public function test_a_huge_photo_is_rejected_without_opening_it(): void
    {
        Storage::fake(config('media-library.disk_name'));
        app(StoreSetup::class)->ensure();
        $product = Product::create(['product_type_id' => ProductType::firstOrFail()->id, 'status' => 'published',
            'attribute_data' => collect(['name' => new TranslatedText(collect(['es' => new Text('Diferencial')]))])]);
        // Solo la cabecera de un PNG de 3633 × 5000: si se intentara abrir, daría otro error.
        $header = 'IHDR'.pack('NN', 3633, 5000)."\x08\x02\0\0\0";
        $huge = "\x89PNG\r\n\x1a\n".pack('N', 13).$header.pack('N', crc32($header));
        try {
            app(StoreProductImage::class)->encode($huge);
            $this->fail('Se ha intentado abrir una foto enorme.');
        } catch (StoreImageTooLarge) {
            $this->assertSame(0, Media::count());
        }

        // Desde el panel tampoco se guarda ni se le crea miniatura.
        try {
            $product->addMediaFromString($huge)->usingFileName('enorme.png')->toMediaCollection('images');
            $this->fail('El panel ha aceptado una foto enorme.');
        } catch (ValidationException) {
            $this->assertSame(0, Media::count());
            $this->assertSame([], Storage::disk(config('media-library.disk_name'))->allFiles());
        }
    }

    private function photo(int $width, int $height, array $box, string $format): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        [$x, $y, $w, $h] = $box;
        imagefilledrectangle($image, $x, $y, $x + $w - 1, $y + $h - 1, imagecolorallocate($image, 40, 60, 80));

        return $this->bytes($image, $format);
    }

    private function bytes(GdImage $image, string $format): string
    {
        ob_start();
        match ($format) {
            'jpeg' => imagejpeg($image, null, 90), 'png' => imagepng($image), 'webp' => imagewebp($image, null, 90),
        };

        return (string) ob_get_clean();
    }

    /** @return array{int, int, int, int} límites de lo que no es blanco */
    private function bounds(GdImage $image): array
    {
        [$left, $top, $right, $bottom] = [imagesx($image), imagesy($image), 0, 0];
        for ($y = 0; $y < imagesy($image); $y += 2) {
            for ($x = 0; $x < imagesx($image); $x += 2) {
                if ((imagecolorat($image, $x, $y) & 0xFF) < 215) {
                    [$left, $top, $right, $bottom] = [min($left, $x), min($top, $y), max($right, $x), max($bottom, $y)];
                }
            }
        }

        return [$left, $top, $right, $bottom];
    }
}
