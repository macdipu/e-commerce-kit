<?php

namespace App\Domain\Shipping\Models;

use App\Domain\Shipping\Enums\ShipmentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $shipment_id
 * @property ShipmentStatus $status
 * @property string|null $raw_status
 * @property string|null $message
 * @property string $source
 * @property Carbon $occurred_at
 */
class ShipmentEvent extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['status' => ShipmentStatus::class, 'occurred_at' => 'datetime'];
    }
}
