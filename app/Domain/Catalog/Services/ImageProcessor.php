<?php

namespace App\Domain\Catalog\Services;

use App\Domain\Catalog\Models\ProductImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Encoders\PngEncoder;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\ImageManager;

/**
 * Converts an uploaded image into WebP files in several widths.
 *
 * Re-encoding through GD also strips EXIF data and any payload hidden in the
 * original file. Processing happens once at upload time so page views never
 * resize images (predictable memory on a 1 GB server). Uploads are limited
 * to 4000×4000 px elsewhere so GD memory stays below ~64 MB.
 */
class ImageProcessor
{
    public const MAX_DIMENSION = 4000;

    /**
     * @param  array<string, int>  $sizes  name => max width
     * @return array{path: string, sizes: array<string, string>, width: int, height: int}
     */
    public function store(UploadedFile|string $source, string $directory, array $sizes = ProductImage::SIZES, int $quality = 80, ?string $disk = null): array
    {
        $manager = ImageManager::usingDriver(Driver::class);
        $path = $source instanceof UploadedFile ? $source->getRealPath() : $source;
        $image = $manager->decodePath($path)->orient();

        $disk = Storage::disk($disk ?? config('hellosquare.media_disk'));
        $base = trim($directory, '/').'/'.now()->format('Y/m').'/'.bin2hex(random_bytes(10));
        $stored = [];
        $width = $image->width();
        $height = $image->height();

        // Largest first so each step scales down from an already reduced copy.
        arsort($sizes);
        foreach ($sizes as $name => $maxWidth) {
            $image = $image->scaleDown(width: $maxWidth);
            $encoded = $image->encode(new WebpEncoder(quality: $quality, strip: true));
            $file = $base.'-'.$name.'.webp';
            $disk->put($file, $encoded->toString(), ['visibility' => 'public']);
            $stored[$name] = $file;
            if ($name === array_key_first($sizes)) {
                $width = $image->width();
                $height = $image->height();
            }
        }

        return [
            'path' => $stored[array_key_first($sizes)],
            'sizes' => $stored,
            'width' => $width,
            'height' => $height,
        ];
    }

    /**
     * A small square-ish PNG (favicons and app icons need PNG): re-encoded, so nothing hidden in the
     * original file survives, and scaled down to $max pixels.
     */
    public function storePng(UploadedFile $source, string $directory, int $max = 512, string $disk = 'public'): string
    {
        $image = ImageManager::usingDriver(Driver::class)->decodePath((string) $source->getRealPath())->orient()->scaleDown($max, $max);
        $file = trim($directory, '/').'/'.bin2hex(random_bytes(10)).'.png';
        Storage::disk($disk)->put($file, $image->encode(new PngEncoder)->toString(), ['visibility' => 'public']);

        return $file;
    }

    /** Delete every stored size of an image. */
    public function delete(ProductImage $image): void
    {
        // Files can be shared (e.g. generated demo/load-test products): keep them while another image uses them.
        if (ProductImage::query()->where('path', $image->path)->whereKeyNot($image->getKey())->exists()) {
            return;
        }
        $disk = Storage::disk(config('hellosquare.media_disk'));
        $files = array_values($image->sizes ?? []);
        $files[] = $image->path;
        $disk->delete(array_unique($files));
    }
}
