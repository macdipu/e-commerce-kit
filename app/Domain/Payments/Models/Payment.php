<?php

namespace App\Domain\Payments\Models;

use App\Domain\Orders\Models\Order;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One attempt to collect money online. A customer retry creates a NEW
 * attempt (gateways require a fresh transaction id each time).
 *
 * @property int $id
 * @property int $order_id
 * @property string $gateway
 * @property string $purpose
 * @property string $attempt_id
 * @property string|null $gateway_payment_id
 * @property string|null $gateway_trx_id
 * @property int $amount
 * @property string $currency
 * @property string $status
 * @property bool $risk_flag
 * @property string|null $payer_account
 * @property string|null $note
 * @property array<string, mixed>|null $raw
 * @property Carbon|null $verified_at
 * @property Carbon|null $expires_at
 */
class Payment extends Model
{
    /** `gateway` of cash on delivery that a courier paid out (Shipping\Cash\CourierCash). */
    public const COURIER = 'courier';

    /** `gateway` of money taken at the shop's counter (App\Domain\Counter); `purpose` says how: counter_cash, counter_bkash… */
    public const COUNTER = 'counter';

    /** `gateway` of money staff took by hand for an order that no courier delivers. */
    public const CASH = 'cash';

    public const OPEN = ['initiated', 'pending'];

    public const TERMINAL = ['paid', 'failed', 'cancelled', 'expired', 'needs_review', 'refunded'];

    /**
     * Closed as "not paid", yet the gateway may still report the money later (a customer who
     * paid after an early "failed" answer). A gateway's own confirmation may re-open these.
     */
    public const REVIVABLE = ['failed', 'cancelled', 'expired'];

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'risk_flag' => 'boolean',
            'raw' => 'array',
            'verified_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return HasMany<Refund, $this> */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    /** A closed attempt the gateway may still confirm as paid: online gateways only, for two days. */
    public function mayStillSucceed(): bool
    {
        return in_array($this->status, self::REVIVABLE, true)
            && ! in_array($this->gateway, ['manual', self::COURIER, self::COUNTER, self::CASH], true)
            && $this->created_at !== null && $this->created_at->gt(now()->subDays(2));
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    public function purposeLabel(): string
    {
        return match ($this->purpose) {
            'advance_delivery' => __('Advance delivery charge'),
            'partial' => __('Advance payment'),
            'preorder' => __('Pre-order advance'),
            'cod' => __('Cash on delivery'),
            'cash' => __('Cash'),
            'account' => __('Paid on account'),
            'counter_cash' => __('Cash at the counter'),
            'counter_bkash' => __('bKash at the counter'),
            'counter_nagad' => __('Nagad at the counter'),
            'counter_card' => __('Card at the counter'),
            default => __('Full payment'),
        };
    }
}
