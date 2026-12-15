<?php

namespace App\Domain\Orders\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Internal note or call log on an order.
 *
 * @property int $id
 * @property int $order_id
 * @property int|null $user_id
 * @property string $body
 * @property string $type
 * @property bool $is_customer_visible
 */
class OrderNote extends Model
{
    protected $fillable = ['order_id', 'user_id', 'body', 'type', 'is_customer_visible'];

    protected function casts(): array
    {
        return ['is_customer_visible' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
