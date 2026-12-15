<?php

namespace App\Domain\Catalog\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An old link that still leads to a product: kept automatically when the owner changes a
 * product's slug or short link, so links already shared on Facebook or in ads keep working.
 *
 * @property int $id
 * @property string $path without the leading slash: "products/old-slug" or "old-short-link"
 * @property int $product_id
 */
class ProductRedirect extends Model
{
    protected $fillable = ['path', 'product_id'];

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
