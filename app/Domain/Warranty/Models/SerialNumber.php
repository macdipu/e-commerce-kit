<?php

namespace App\Domain\Warranty\Models;

use App\Domain\Orders\Models\OrderItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The serial number (or IMEI) of one unit that was sold. Changed only by SerialNumbers.
 *
 * @property int $id
 * @property int $order_item_id
 * @property int|null $product_id
 * @property string $serial
 * @property Carbon|null $returned_at
 */
class SerialNumber extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['returned_at' => 'datetime'];
    }

    /** @return BelongsTo<OrderItem, $this> */
    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }
}
