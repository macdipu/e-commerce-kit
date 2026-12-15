<?php

namespace App\Domain\Catalog\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property int $product_id
 * @property string $path
 * @property array<string, string>|null $sizes
 * @property string|null $alt
 * @property int|null $width
 * @property int|null $height
 * @property int $position
 */
class ProductImage extends Model
{
    /** Generated widths (px). Images are converted to WebP at upload time. */
    public const SIZES = ['thumb' => 200, 'card' => 480, 'large' => 1200];

    protected $fillable = ['product_id', 'path', 'sizes', 'alt', 'width', 'height', 'position'];

    protected function casts(): array
    {
        return ['sizes' => 'array', 'position' => 'integer', 'width' => 'integer', 'height' => 'integer'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** Public URL of a size: thumb, card or large. */
    public function url(string $size = 'large'): string
    {
        return Storage::disk(config('hellosquare.media_disk'))->url($this->sizes[$size] ?? $this->path);
    }

    /** srcset value for responsive <img> tags. */
    public function srcset(): string
    {
        $parts = [];
        foreach (self::SIZES as $size => $width) {
            if (isset($this->sizes[$size])) {
                $parts[] = $this->url($size).' '.$width.'w';
            }
        }

        return implode(', ', $parts);
    }
}
