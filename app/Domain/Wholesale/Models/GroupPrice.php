<?php

namespace App\Domain\Wholesale\Models;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $customer_group_id
 * @property int $product_id
 * @property int|null $product_variant_id
 * @property int $min_quantity
 * @property int $price poisha
 */
class GroupPrice extends Model
{
    protected $fillable = ['product_id', 'product_variant_id', 'min_quantity', 'price'];

    protected function casts(): array
    {
        return ['min_quantity' => 'integer', 'price' => 'integer'];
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
