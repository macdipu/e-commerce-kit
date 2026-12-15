<?php

namespace App\Domain\OrderSync\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A webhook delivery already handled. The unique (provider, delivery_id) pair makes
 * a retried delivery a no-op. Holds no personal data.
 *
 * @property int $id
 * @property string $provider
 * @property string $delivery_id
 * @property string|null $event
 * @property int|null $order_id
 * @property string $result
 */
class OrderSyncDelivery extends Model
{
    protected $table = 'order_sync_deliveries';

    protected $guarded = ['*'];
}
