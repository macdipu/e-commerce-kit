<?php

namespace App\Domain\Shipping\Models;

use App\Domain\Orders\Models\Order;
use App\Domain\Shipping\Enums\ShipmentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A parcel booked with a courier for an order.
 *
 * @property int $id
 * @property int $order_id
 * @property string $courier
 * @property string|null $consignment_id
 * @property string|null $tracking_code
 * @property ShipmentStatus $status
 * @property string|null $raw_status
 * @property int $cod_amount
 * @property int|null $courier_fee
 * @property bool $is_active
 * @property array<string, mixed>|null $response
 * @property Carbon|null $booked_at
 * @property Carbon|null $delivered_at
 * @property Carbon|null $last_synced_at
 */
class Shipment extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'status' => ShipmentStatus::class,
            'cod_amount' => 'integer',
            'courier_fee' => 'integer',
            'is_active' => 'boolean',
            'response' => 'array',
            'booked_at' => 'datetime',
            'delivered_at' => 'datetime',
            'last_synced_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return HasMany<ShipmentEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(ShipmentEvent::class)->orderBy('occurred_at')->orderBy('id');
    }
}
