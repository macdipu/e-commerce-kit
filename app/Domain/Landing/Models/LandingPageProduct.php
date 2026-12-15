<?php

namespace App\Domain\Landing\Models;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A product offered on a landing page, optionally at a landing-only price.
 *
 * @property int $id
 * @property int $landing_page_id
 * @property int $product_id
 * @property int|null $product_variant_id
 * @property string|null $label
 * @property int|null $offer_price
 * @property int $default_quantity
 * @property bool $is_preselected
 * @property int $position
 */
class LandingPageProduct extends Model
{
    protected $fillable = ['landing_page_id', 'product_id', 'product_variant_id', 'label', 'offer_price', 'default_quantity', 'is_preselected', 'position'];

    protected function casts(): array
    {
        return ['offer_price' => 'integer', 'default_quantity' => 'integer', 'is_preselected' => 'boolean', 'position' => 'integer'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<ProductVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }
}
