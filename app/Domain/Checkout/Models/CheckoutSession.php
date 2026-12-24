<?php

namespace App\Domain\Checkout\Models;

use App\Domain\Orders\Models\Order;
use App\Domain\Shipping\Models\District;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An incomplete checkout ("lead"): created when a customer types a valid
 * phone number at checkout. It is NOT an order and must never be reported
 * to advertising platforms as a Purchase.
 *
 * Where the customer stopped is worked out from what they typed:
 *  - cart: only the phone number
 *  - address: name typed, address or district missing
 *  - payment: name, address and district filled; the order was never placed
 * "Recovered" means the order came after they had left (see PlaceOrder).
 *
 * @property int $id
 * @property string $uuid
 * @property string|null $cart_token
 * @property string $phone
 * @property string|null $name
 * @property string|null $address
 * @property int|null $district_id
 * @property int|null $thana_id
 * @property list<array<string, mixed>>|null $items
 * @property int $subtotal
 * @property string $status
 * @property int|null $risk_score
 * @property string|null $risk_decision
 * @property int|null $order_id
 * @property int|null $contacted_by
 * @property Carbon|null $contacted_at
 * @property Carbon|null $recovered_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class CheckoutSession extends Model
{
    /** Not ordered yet. */
    public const OPEN_STATUSES = ['started', 'abandoned', 'contacted'];

    /** Staff called and the customer did not want the order. Leaves the to-call list; still becomes the order if they order later. */
    public const DECLINED = 'declined';

    /** Not ordered yet, including declined ones (an order from that number still closes them). */
    public const UNORDERED_STATUSES = [...self::OPEN_STATUSES, self::DECLINED];

    /** Idle this long, a checkout counts as left (same as the prune command). */
    public const ABANDON_AFTER_HOURS = 2;

    public const STEPS = ['cart' => 'Cart only', 'address' => 'Address step', 'payment' => 'Payment step', 'recovered' => 'Recovered'];

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'items' => 'array',
            'utm' => 'array',
            'subtotal' => 'integer',
            'verified_at' => 'datetime',
            'contacted_at' => 'datetime',
            'recovered_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function contactedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'contacted_by');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    /** cart | address | payment | recovered | ordered (finished in one go) */
    public function stoppedAt(): string
    {
        if ($this->status === 'converted') {
            return $this->recovered_at ? 'recovered' : 'ordered';
        }
        if (trim((string) $this->address) !== '' && ($this->district_id || ! District::inUse())) {
            return 'payment';
        }

        return trim((string) $this->name) !== '' ? 'address' : 'cart';
    }

    public function stoppedAtLabel(): string
    {
        return self::STEPS[$this->stoppedAt()] ?? 'Ordered';
    }

    /**
     * What staff still need to ask before this can become an order (the order form will not save without them).
     *
     * @return list<string>
     */
    public function missing(): array
    {
        return array_keys(array_filter([
            'name' => trim((string) $this->name) === '',
            'address' => trim((string) $this->address) === '',
            'district' => ! $this->district_id && District::inUse(),
            'products' => $this->itemCount() < 1,
        ]));
    }

    public function itemCount(): int
    {
        return (int) collect((array) $this->items)->sum(fn ($i) => (int) ($i['quantity'] ?? 0));
    }

    /**
     * Customers who left the checkout: abandoned, contacted, or idle for hours.
     *
     * @param  Builder<CheckoutSession>  $query
     */
    public function scopeLeft(Builder $query): void
    {
        $query->where(fn ($q) => $q->whereIn('status', ['abandoned', 'contacted', self::DECLINED])
            ->orWhere('updated_at', '<', now()->subHours(self::ABANDON_AFTER_HOURS)));
    }

    /**
     * @param  Builder<CheckoutSession>  $query
     */
    public function scopeStoppedAt(Builder $query, string $step): void
    {
        $filled = fn ($q) => $q->whereNotNull('address')->where('address', '!=', '')->when(District::inUse(), fn ($q) => $q->whereNotNull('district_id'));

        match ($step) {
            'recovered' => $query->whereNotNull('recovered_at'),
            'payment' => $query->whereIn('status', self::OPEN_STATUSES)->where($filled),
            'address' => $query->whereIn('status', self::OPEN_STATUSES)->whereNot($filled)
                ->whereNotNull('name')->where('name', '!=', ''),
            'cart' => $query->whereIn('status', self::OPEN_STATUSES)->whereNot($filled)
                ->where(fn ($q) => $q->whereNull('name')->orWhere('name', '')),
            default => null,
        };
    }
}
