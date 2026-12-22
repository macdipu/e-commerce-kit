<?php

namespace App\Domain\Shipping\Models;

use App\Domain\Payments\Models\Payment;
use App\Domain\Shipping\Enums\PayoutLineState;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One parcel in a courier's payout.
 *
 * @property int $id
 * @property int $courier_payout_id
 * @property string $parcel_ref
 * @property int|null $shipment_id
 * @property int $collected
 * @property int $fee
 * @property int $expected
 * @property PayoutLineState $state
 * @property bool $posted
 * @property Carbon|null $accepted_at
 * @property int|null $payment_id
 */
class CourierPayoutLine extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'collected' => 'integer', 'fee' => 'integer', 'expected' => 'integer',
            'state' => PayoutLineState::class, 'posted' => 'boolean', 'accepted_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<CourierPayout, $this> */
    public function payout(): BelongsTo
    {
        return $this->belongsTo(CourierPayout::class, 'courier_payout_id');
    }

    /** @return BelongsTo<Shipment, $this> */
    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
