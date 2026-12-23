<?php

namespace App\Domain\Credit\Models;

use App\Domain\Customers\Models\Customer;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Money a customer paid for what they bought on account. Each order it paid also has a Payment row.
 *
 * @property int $id
 * @property int $customer_id
 * @property int $amount poisha
 * @property string $method
 * @property string|null $reference
 * @property int|null $user_id
 * @property Carbon|null $undone_at
 * @property Carbon $created_at
 */
class CustomerPayment extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'undone_at' => 'datetime'];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** What ties the Payment rows of its orders to it. */
    public function key(int $orderId): string
    {
        return 'AC'.$this->id.'-'.$orderId;
    }
}
