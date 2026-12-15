<?php

namespace App\Domain\OrderSync\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One order (or incomplete checkout) sent to the order management system, and the
 * latest state that system reported back. Money is in poisha.
 *
 * @property int $id
 * @property string $provider
 * @property string $subject_type order | checkout
 * @property int $subject_id
 * @property string $status queued | sent | failed | skipped
 * @property int $attempts
 * @property string|null $remote_id
 * @property string|null $remote_invoice
 * @property string|null $approved_id
 * @property string|null $approved_invoice
 * @property string|null $remote_status
 * @property string|null $remote_status_label
 * @property string|null $courier
 * @property string|null $tracking_id
 * @property string|null $consignment_id
 * @property int|null $cod_amount
 * @property int|null $last_sequence
 * @property string|null $last_error
 * @property Carbon|null $sent_at
 * @property Carbon|null $remote_updated_at
 * @property Carbon|null $updated_at
 */
class OrderSyncRecord extends Model
{
    public const ORDER = 'order';

    public const CHECKOUT = 'checkout';

    protected $table = 'order_syncs';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'cod_amount' => 'integer',
            'last_sequence' => 'integer',
            'sent_at' => 'datetime',
            'remote_updated_at' => 'datetime',
        ];
    }

    /** Not sent, or stuck waiting for over an hour (queue cleared, worker stopped): may be sent again. */
    public function canRetry(): bool
    {
        return in_array($this->status, ['failed', 'skipped'], true)
            || ($this->status === 'queued' && $this->updated_at?->lt(now()->subHour()));
    }

    /** The record for this order / checkout, or a new unsaved one. */
    public static function for(string $type, int $id): self
    {
        return self::query()->where('subject_type', $type)->where('subject_id', $id)->first()
            ?? (new self)->forceFill(['subject_type' => $type, 'subject_id' => $id]);
    }

    public static function forOrder(int $orderId): ?self
    {
        return self::query()->where('subject_type', self::ORDER)->where('subject_id', $orderId)->first();
    }
}
