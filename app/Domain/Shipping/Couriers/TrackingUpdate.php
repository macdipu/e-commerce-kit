<?php

namespace App\Domain\Shipping\Couriers;

use App\Domain\Shipping\Enums\ShipmentStatus;
use Illuminate\Support\Carbon;

final class TrackingUpdate
{
    public function __construct(
        public readonly ?string $consignmentId,
        public readonly ShipmentStatus $status,
        public readonly ?string $rawStatus,
        public readonly ?Carbon $occurredAt = null,
        public readonly ?string $message = null,
        public readonly ?string $invoice = null,   // our order number, if the courier echoes it
    ) {}
}
