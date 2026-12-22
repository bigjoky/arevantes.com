<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductBrand;
use App\Services\Store\StoreProductPricing;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Lunar\Models\Brand;
use Lunar\Models\Product as LunarProduct;
use RuntimeException;

/** Lista única de marcas de Arevantes; cada cambio se refleja en la marca equivalente de la tienda. */
class ProductBrands
{
    public function create(string $name): ProductBrand
    {
        $name = $this->clean($name);
        $this->ensureFree($name);

        return ProductBrand::create(['name' => $name]);
    }

    public function rename(ProductBrand $brand, string $name): void
    {
        $name = $this->clean($name);
        $this->ensureFree($name, $brand);
        DB::transaction(function () use ($brand, $name) {
            $brand->update(['name' => $name]);
            if ($brand->lunar_brand_id) {
                Brand::find($brand->lunar_brand_id)?->forceFill(['name' => $name])->save();
            }
        });
    }

    /** Pasa todos los artículos de una marca a otra y borra la primera. El logotipo se conserva si la otra no tiene. */
    public function merge(ProductBrand $source, ProductBrand $target): void
    {
        if ($source->is($target)) {
            throw ValidationException::withMessages(['into' => __('Choose a different brand.')]);
        }
        DB::transaction(function () use ($source, $target) {
            Product::where('brand_id', $source->id)->update(['brand_id' => $target->id]);
            $logo = $source->only(['logo_disk', 'logo_path']);
            $lunarId = $source->lunar_brand_id;
            $adopts = $lunarId && ! $target->lunar_brand_id;
            $source->forceFill(['lunar_brand_id' => null])->save();
            if ($adopts) {
                $target->forceFill(['lunar_brand_id' => $lunarId])->save();
                Brand::find($lunarId)?->forceFill(['name' => $target->name])->save();
            } elseif ($lunarId) {
                LunarProduct::withTrashed()->where('brand_id', $lunarId)->update(['brand_id' => $target->lunar_brand_id]);
                $this->deleteLunarBrand($lunarId);
            }
            if ($logo['logo_path'] && ! $target->logo_path) {
                $target->forceFill($logo)->save();
            } elseif ($logo['logo_path']) {
                $this->discard($logo['logo_disk'], $logo['logo_path']);
            }
            $source->delete();
            // Los artículos que siguen un margen pasan al de la marca que se queda.
            app(StoreProductPricing::class)->recalculateAll($target->id);
        });
    }

    /** Solo se borran marcas sin artículos: así ninguno pierde su marca sin verlo. */
    public function delete(ProductBrand $brand): void
    {
        DB::transaction(function () use ($brand) {
            ProductBrand::whereKey($brand->id)->lockForUpdate()->first();
            if ($brand->products()->exists()) {
                throw ValidationException::withMessages(['brand' => __('This brand still has products. Merge it into another one or remove it from them first.')]);
            }
            if ($brand->lunar_brand_id) {
                $this->deleteLunarBrand($brand->lunar_brand_id);
            }
            if ($brand->logo_path) {
                $this->discard($brand->logo_disk, $brand->logo_path);
            }
            $brand->delete();
        });
    }

    public function setLogo(ProductBrand $brand, UploadedFile $file): void
    {
        $disk = (string) config('filesystems.private', 'local');
        // Nombre aleatorio nuevo cada vez: la imagen se sirve con caché permanente.
        $path = $file->storeAs('product-brands/'.$brand->id, Str::random(24).'.'.$file->guessExtension(), $disk);
        if (! $path) {
            throw new RuntimeException('No se pudo guardar el logotipo de la marca.');
        }
        $this->replaceLogo($brand, $disk, $path);
    }

    public function removeLogo(ProductBrand $brand): void
    {
        $this->replaceLogo($brand, null, null);
    }

    private function replaceLogo(ProductBrand $brand, ?string $disk, ?string $path): void
    {
        [$oldDisk, $oldPath] = [$brand->logo_disk, $brand->logo_path];
        $brand->forceFill(['logo_disk' => $disk, 'logo_path' => $path])->save();
        if ($oldPath) {
            $this->discard($oldDisk, $oldPath);
        }
    }

    /** El archivo se borra cuando el cambio ya está confirmado en la base de datos. */
    private function discard(string $disk, string $path): void
    {
        DB::afterCommit(fn () => Storage::disk($disk)->delete($path));
    }

    /** En la tienda la marca se conserva si aún la usa un artículo o un descuento. */
    private function deleteLunarBrand(int $id): void
    {
        $brand = Brand::find($id);
        if ($brand && ! LunarProduct::withTrashed()->where('brand_id', $id)->exists() && ! $brand->discounts()->exists()) {
            $brand->delete();
        }
    }

    private function clean(string $name): string
    {
        return (string) preg_replace('/\s+/u', ' ', trim($name));
    }

    private function ensureFree(string $name, ?ProductBrand $except = null): void
    {
        $taken = ProductBrand::whereRaw('lower(name) = ?', [mb_strtolower($name)])
            ->when($except, fn ($query) => $query->whereKeyNot($except->id))->exists();
        if ($taken) {
            throw ValidationException::withMessages(['name' => __('That brand already exists.')]);
        }
    }
}
