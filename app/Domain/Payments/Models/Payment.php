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
    public const OPEN = ['initiated', 'pending'];

    public const TERMINAL = ['paid', 'failed', 'cancelled', 'expired', 'needs_review', 'refunded'];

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
            default => __('Full payment'),
        };
    }
}
