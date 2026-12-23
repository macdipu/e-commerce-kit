<?php

namespace App\Domain\Digital\Models;

use App\Domain\Catalog\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A file customers get after they paid. Kept on the private disk; only DigitalGoods hands it out.
 *
 * @property int $id
 * @property int $product_id
 * @property string $name
 * @property string $path
 * @property int $size bytes
 */
class ProductFile extends Model
{
    public const DISK = 'local';

    /** What a shop may sell as a file. They are only ever sent as a download, never opened by the server. */
    public const TYPES = ['pdf', 'epub', 'mobi', 'zip', 'rar', '7z', 'mp3', 'm4a', 'wav', 'mp4', 'mov', 'webm', 'jpg', 'jpeg', 'png', 'webp', 'gif', 'psd', 'ai', 'eps',
        'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'csv', 'txt', 'ttf', 'otf'];

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['size' => 'integer'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
