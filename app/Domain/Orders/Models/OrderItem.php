<?php

namespace App\Domain\Orders\Models;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductImage;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Warranty\Models\SerialNumber;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Snapshot of a purchased product (name/price are copied so later catalog
 * edits never change past orders).
 *
 * @property int $id
 * @property int $order_id
 * @property int|null $product_id
 * @property int|null $product_variant_id
 * @property string $name
 * @property string|null $variant_title
 * @property string|null $sku
 * @property int $unit_price
 * @property int|null $cost_price what one unit cost the shop when sold (null = not known)
 * @property int $quantity
 * @property int $discount_amount
 * @property int $line_total
 * @property list<array{product_id: int, variant_id: int|null, name: string, quantity: int}>|null $bundle_components
 * @property int|null $warranty_months as it was when sold
 * @property int|null $vat_rate as it was when sold
 * @property int|null $booking_time_id
 * @property Carbon|null $booked_from the time of a booking (Bookings)
 * @property Carbon|null $booked_until
 * @property list<array{id: int, question: string, answer: string, value?: string|list<string>, extra?: int}>|null $answers the owner's own questions, copied
 */
class OrderItem extends Model
{
    protected $guarded = ['*'];

    /** The shop's own cost never leaves the server by accident. */
    protected $hidden = ['cost_price'];

    protected function casts(): array
    {
        return [
            'unit_price' => 'integer', 'cost_price' => 'integer', 'quantity' => 'integer', 'discount_amount' => 'integer',
            'line_total' => 'integer', 'bundle_components' => 'array', 'answers' => 'array', 'warranty_months' => 'integer', 'vat_rate' => 'integer', 'booked_from' => 'datetime', 'booked_until' => 'datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return HasMany<SerialNumber, $this> */
    public function serials(): HasMany
    {
        return $this->hasMany(SerialNumber::class)->orderBy('id');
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

    /** The photo of the ordered variation, else the product's first photo (null when neither is loaded). */
    public function photo(): ?ProductImage
    {
        $variant = $this->relationLoaded('variant') ? $this->variant : null;

        return ($variant?->relationLoaded('image') ? $variant->image : null)
            ?? ($this->relationLoaded('product') && $this->product?->relationLoaded('primaryImage') ? $this->product->primaryImage : null);
    }
}
