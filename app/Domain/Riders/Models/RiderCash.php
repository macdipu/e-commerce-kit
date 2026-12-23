<?php

namespace App\Domain\Riders\Models;

use App\Domain\Orders\Models\Order;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cash a delivery person took from a customer, or handed in at the shop. Written by Deliveries only.
 *
 * @property int $id
 * @property int $rider_id
 * @property string $kind
 * @property int $amount poisha
 * @property int|null $order_id
 * @property int|null $user_id
 * @property Carbon $created_at
 */
class RiderCash extends Model
{
    public const TAKEN = 'taken';

    public const HANDED_IN = 'handed_in';

    protected $table = 'rider_cash';

    protected $fillable = ['rider_id', 'kind', 'amount', 'order_id', 'user_id'];

    protected function casts(): array
    {
        return ['amount' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function rider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rider_id');
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
