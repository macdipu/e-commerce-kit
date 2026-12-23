<?php

namespace App\Domain\Purchasing\Models;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One product (or variation) on a purchase.
 *
 * @property int $id
 * @property int $purchase_id
 * @property int|null $product_id
 * @property int|null $product_variant_id
 * @property string $name
 * @property string|null $variant_title
 * @property string|null $sku
 * @property int $quantity
 * @property int $received_quantity
 * @property int $unit_cost poisha
 */
class PurchaseItem extends Model
{
    protected $fillable = ['purchase_id', 'product_id', 'product_variant_id', 'name', 'variant_title', 'sku', 'quantity', 'received_quantity', 'unit_cost'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'received_quantity' => 'integer', 'unit_cost' => 'integer'];
    }

    /** @return BelongsTo<Purchase, $this> */
    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /** @return BelongsTo<ProductVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function remaining(): int
    {
        return max(0, $this->quantity - $this->received_quantity);
    }

    public function label(): string
    {
        return $this->name.($this->variant_title ? ' — '.$this->variant_title : '');
    }
}
