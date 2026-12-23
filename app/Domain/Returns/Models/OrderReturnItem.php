<?php

namespace App\Domain\Returns\Models;

use App\Domain\Orders\Models\OrderItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $order_return_id
 * @property int $order_item_id
 * @property int $quantity all units that came back
 * @property int $damaged of those, not put back into stock
 */
class OrderReturnItem extends Model
{
    public $timestamps = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'damaged' => 'integer'];
    }

    /** @return BelongsTo<OrderItem, $this> */
    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }
}
