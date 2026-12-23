<?php

namespace App\Domain\Returns\Models;

use App\Domain\Orders\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Goods of a sent order that came back (ReturnedGoods).
 *
 * @property int $id
 * @property int $order_id
 * @property int|null $customer_request_id
 * @property int|null $user_id
 * @property int|null $refund_id
 * @property bool $is_exchange
 * @property int $amount poisha given back by hand
 * @property string|null $note
 * @property Carbon $created_at
 */
class OrderReturn extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['is_exchange' => 'boolean', 'amount' => 'integer'];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return HasMany<OrderReturnItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OrderReturnItem::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
