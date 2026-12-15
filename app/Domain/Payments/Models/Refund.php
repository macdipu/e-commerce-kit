<?php

namespace App\Domain\Payments\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $payment_id
 * @property string $refund_ref
 * @property int $amount
 * @property string $status
 * @property string|null $gateway_refund_id
 * @property string $reason
 */
class Refund extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'raw' => 'array'];
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
