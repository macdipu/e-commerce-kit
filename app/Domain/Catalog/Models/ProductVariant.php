<?php

namespace App\Domain\Catalog\Models;

use App\Domain\Catalog\SkuGenerator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * One purchasable combination of a variable product, e.g. "5 Ltr".
 * `stock` is changed only through InventoryService (not mass assignable).
 *
 * @property int $id
 * @property int $product_id
 * @property string $title
 * @property string|null $sku
 * @property int $price
 * @property int|null $compare_at_price
 * @property int|null $cost_price
 * @property int $stock
 * @property int|null $low_stock_threshold null = the product's own alert level
 * @property int|null $image_id
 * @property int|null $weight_grams
 * @property bool $is_active
 * @property int $position
 */
class ProductVariant extends Model
{
    protected $fillable = [
        'product_id', 'title', 'sku', 'price', 'compare_at_price', 'cost_price',
        'image_id', 'weight_grams', 'low_stock_threshold', 'is_active', 'position',
    ];

    /** Every variation gets its own SKU (order management systems match by SKU, D-049). */
    protected static function booted(): void
    {
        static::saving(function (ProductVariant $variant): void {
            if (trim((string) $variant->sku) === '') {
                $variant->sku = SkuGenerator::make('V');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'price' => 'integer', 'compare_at_price' => 'integer', 'cost_price' => 'integer',
            'stock' => 'integer', 'low_stock_threshold' => 'integer', 'is_active' => 'boolean', 'position' => 'integer',
        ];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<ProductImage, $this> */
    public function image(): BelongsTo
    {
        return $this->belongsTo(ProductImage::class, 'image_id');
    }

    /** @return BelongsToMany<ProductOptionValue, $this> */
    public function optionValues(): BelongsToMany
    {
        return $this->belongsToMany(ProductOptionValue::class, 'product_variant_option_value');
    }
}
