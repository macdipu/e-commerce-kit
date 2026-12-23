<?php

namespace App\Domain\Counter\Models;

use App\Domain\Orders\Models\Order;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Items of a counter sale brought back, and the money given back (App\Domain\Counter\CounterReturns).
 *
 * @property int $id
 * @property int $order_id
 * @property int $counter_drawer_id
 * @property int|null $user_id
 * @property int|null $refund_id
 * @property string $method
 * @property int $amount poisha
 * @property string $reason
 * @property Carbon $created_at
 */
class CounterReturn extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['amount' => 'integer'];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return HasMany<CounterReturnItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(CounterReturnItem::class);
    }
}
